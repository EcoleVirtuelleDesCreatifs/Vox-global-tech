<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Publication;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/** Guichet de paiement XPaye (Mobile Money et carte). Le prix vient du site, et c'est le site qui livre. */
class XPaye
{
    private const LIVE = 'https://api-v2.xpaye.africa/v1';
    private const SANDBOX = 'https://api-sandbox-v2.xpaye.africa/v1';
    public const EVENTS = ['payment.succeeded', 'payment.failed', 'payment.expired', 'payment.cancelled', 'refund.succeeded'];

    /** États de XPaye ; un remboursement partiel ne retire pas le livre. */
    private const STATUS = ['succeeded' => 'payée', 'partially_refunded' => 'payée', 'failed' => 'échouée', 'expired' => 'abandonnée', 'cancelled' => 'abandonnée', 'refunded' => 'remboursée'];

    /** Pays où le premier zéro fait partie du numéro international. */
    private const KEEP_ZERO = ['CI', 'BJ', 'CG', 'IT'];

    public static function key(): ?string { return self::secret('xpaye_key'); }

    public static function webhookSecret(): ?string { return self::secret('xpaye_secret'); }

    private static function secret(string $k): ?string
    {
        try {
            return filled($v = setting($k)) ? Crypt::decryptString($v) : null;
        } catch (Throwable) {
            return null; // clé d'application changée : à saisir de nouveau
        }
    }

    /** Tout ce qui n'est pas une clé réelle est traité comme un essai. */
    public static function testMode(): bool { return ! str_starts_with((string) self::key(), 'xp_live_'); }

    public static function ready(): bool { return setting('xpaye_on') && self::key(); }

    private function call(string $method, string $path, array $data = [], array $headers = []): Response
    {
        try {
            return Http::withToken((string) self::key())->withHeaders($headers)->acceptJson()->asJson()->timeout(25)->connectTimeout(8)
                ->{$method}((self::testMode() ? self::SANDBOX : self::LIVE).$path, $data);
        } catch (Throwable $e) {
            Log::warning('XPaye injoignable : '.$e->getMessage());
            throw new RuntimeException('Le guichet de paiement ne répond pas pour le moment.');
        }
    }

    /** Message à destination de l'administrateur. */
    private function explain(Response $r): string
    {
        $code = (string) $r->json('error.code');
        Log::warning('XPaye '.$r->status().' '.$code.' : '.mb_substr((string) $r->json('error.message'), 0, 300).' '.$r->header('Xpaye-Request-Id'));

        return match (true) {
            $code === 'ip_not_allowed' => 'XPaye refuse l’adresse IP de votre serveur : ajoutez-la dans les restrictions de la clé, ou retirez cette restriction.',
            $r->status() === 401 => 'XPaye refuse la clé. Vérifiez qu’elle est complète et active.',
            $r->status() === 403 => 'Il manque un droit à la clé : cochez payments:write et payments:read dans XPaye.',
            $r->status() === 429 => 'Trop de demandes : réessayez dans une minute.',
            $r->status() >= 500 => 'XPaye est momentanément indisponible.',
            default => 'XPaye a refusé la demande (code '.$r->status().($code ? ', '.$code : '').').',
        };
    }

    public function test(): void
    {
        $r = $this->call('get', '/payments', ['limit' => 1]);
        if (! $r->successful()) {
            throw new RuntimeException($this->explain($r));
        }
    }

    /** Crée l'adresse de notification chez XPaye et rend son secret, donné une seule fois. */
    public function connectWebhook(): string
    {
        $r = $this->call('post', '/webhook-endpoints', ['url' => route('payment.webhook.xpaye'), 'events' => self::EVENTS, 'description' => 'Site '.setting('name')]);
        $secret = null;
        $json = (array) $r->json();
        array_walk_recursive($json, function ($v) use (&$secret) {
            if (is_string($v) && str_starts_with($v, 'whsec_')) $secret = $v;
        });
        if (! $r->successful() || ! $secret) {
            throw new RuntimeException($r->status() === 403 ? 'La clé n’a pas le droit webhooks:write. Ajoutez-le, ou créez la notification à la main dans XPaye.' : ($r->successful() ? 'XPaye n’a pas rendu de secret : créez la notification à la main dans leur tableau de bord.' : $this->explain($r)));
        }

        return $secret;
    }

    public static function phone(string $national, string $country): string
    {
        $n = in_array($country, self::KEEP_ZERO, true) ? $national : ltrim($national, '0');

        return '+'.(Chariow::COUNTRIES[$country][1] ?? '').$n;
    }

    /** Ouvre un paiement et enregistre l'adresse de la page XPaye. */
    public function checkout(Order $o, Publication $p): void
    {
        $r = $this->call('post', '/checkout/sessions', [
            'amount' => (int) $p->price, 'currency' => 'XOF', 'merchant_reference' => 'VTG-'.$o->id, 'description' => mb_substr('Achat : '.$p->title, 0, 250),
            'customer' => ['phone' => self::phone($o->phone, $o->country), 'email' => $o->email, 'first_name' => $o->first_name, 'last_name' => $o->last_name],
            'return_url' => route('payment.back', $o), 'cancel_url' => route('payment', $o), 'metadata' => ['commande' => (string) $o->id],
        ], ['Idempotency-Key' => (string) \Illuminate\Support\Str::uuid()]);
        if (! $r->successful()) {
            $why = $this->explain($r);
            if (str_starts_with((string) $r->json('error.param'), 'customer')) {
                throw new RuntimeException('Le guichet refuse ces informations. Vérifiez votre numéro de téléphone et le pays choisi.');
            }
            report(new RuntimeException('Paiement impossible pour « '.$p->title.' ». '.$why));
            throw new RuntimeException('Le paiement est momentanément indisponible. Réessayez dans quelques minutes ou écrivez-nous.');
        }
        $d = $r->json('checkout_url') ? $r->json() : (array) $r->json('data');
        $url = (string) ($d['checkout_url'] ?? '');
        $id = (string) data_get($d, 'payment.id');
        // La page de paiement doit être celle de XPaye, et rien d'autre
        if ($id === '' || ! preg_match('~^https://([a-z0-9-]+\.)*xpaye\.africa/~i', $url)) {
            Log::warning('XPaye, réponse inattendue à la création du paiement.');
            throw new RuntimeException('Le paiement est momentanément indisponible. Réessayez dans quelques minutes ou écrivez-nous.');
        }
        $o->update(['sale_id' => $id, 'checkout_url' => $url]);
    }

    /** Lit l'état réel du paiement chez XPaye. @return bool faux si XPaye n'a pas pu répondre */
    public function sync(Order $o, bool $force = false): bool
    {
        if (! $o->sale_id || $o->status === 'remboursée' || ($o->paid() && ! $force) || $o->test !== self::testMode()) {
            return true;
        }
        if (! Cache::add('vox.xpaye.sync.'.$o->id, 1, 8) && ! $force) {
            return true;
        }
        try {
            $r = $this->call('get', '/payments/'.rawurlencode($o->sale_id));
        } catch (RuntimeException) {
            return false;
        }
        if (! $r->successful()) {
            $this->explain($r);

            return $r->status() < 500 && $r->status() !== 429;
        }
        $pay = $r->json('id') ? $r->json() : (array) $r->json('data');
        $to = self::STATUS[$pay['status'] ?? ''] ?? null;
        if (($pay['id'] ?? null) !== $o->sale_id || ! $to) {
            return true;
        }
        if ($to === 'payée' && ((int) ($pay['amount'] ?? 0) < (int) $o->amount || ($pay['currency'] ?? '') !== $o->currency || (bool) ($pay['livemode'] ?? false) === $o->test)) {
            report(new RuntimeException('Paiement XPaye '.$o->sale_id.' non validé : le montant, la devise ou le mode ne correspond pas à la commande '.$o->id.'.'));

            return true;
        }
        $o->settle($to);

        return true;
    }

    /** En-tête « t=…,v1=… » : HMAC-SHA256 de l'heure, d'un point et du corps brut ; cinq minutes de tolérance. */
    public static function validSignature(string $raw, ?string $header): bool
    {
        $secret = self::webhookSecret();
        if (! $secret || ! preg_match('/(?:^|,)\s*t=(\d+)/', (string) $header, $t) || ! preg_match_all('/(?:^|,)\s*v1=([a-f0-9]{64})/i', (string) $header, $v) || abs(time() - (int) $t[1]) > 300) {
            return false;
        }
        $good = hash_hmac('sha256', $t[1].'.'.$raw, $secret);

        return collect($v[1])->contains(fn ($x) => hash_equals($good, strtolower($x)));
    }
}
