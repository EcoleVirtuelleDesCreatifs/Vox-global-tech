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

/** Guichet de paiement Chariow : produits numériques seulement. Le prix payé est toujours celui du produit Chariow. */
class Chariow
{
    private const URL = 'https://api.chariow.com/v1';

    /** Pays proposés à l'acheteur : nom et indicatif. */
    public const COUNTRIES = [
        'CI' => ['Côte d’Ivoire', '225'], 'SN' => ['Sénégal', '221'], 'BJ' => ['Bénin', '229'], 'TG' => ['Togo', '228'], 'BF' => ['Burkina Faso', '226'], 'ML' => ['Mali', '223'], 'NE' => ['Niger', '227'], 'GN' => ['Guinée', '224'], 'GW' => ['Guinée-Bissau', '245'],
        'CM' => ['Cameroun', '237'], 'GA' => ['Gabon', '241'], 'CG' => ['Congo', '242'], 'CD' => ['RD Congo', '243'], 'TD' => ['Tchad', '235'], 'CF' => ['Centrafrique', '236'], 'GQ' => ['Guinée équatoriale', '240'],
        'MA' => ['Maroc', '212'], 'DZ' => ['Algérie', '213'], 'TN' => ['Tunisie', '216'], 'EG' => ['Égypte', '20'], 'MR' => ['Mauritanie', '222'], 'GH' => ['Ghana', '233'], 'NG' => ['Nigéria', '234'], 'KE' => ['Kenya', '254'], 'RW' => ['Rwanda', '250'], 'BI' => ['Burundi', '257'],
        'UG' => ['Ouganda', '256'], 'TZ' => ['Tanzanie', '255'], 'ZM' => ['Zambie', '260'], 'ZA' => ['Afrique du Sud', '27'], 'ET' => ['Éthiopie', '251'], 'DJ' => ['Djibouti', '253'], 'MG' => ['Madagascar', '261'], 'KM' => ['Comores', '269'], 'MU' => ['Maurice', '230'], 'CV' => ['Cap-Vert', '238'], 'SL' => ['Sierra Leone', '232'], 'LR' => ['Libéria', '231'], 'GM' => ['Gambie', '220'],
        'FR' => ['France', '33'], 'BE' => ['Belgique', '32'], 'CH' => ['Suisse', '41'], 'LU' => ['Luxembourg', '352'], 'DE' => ['Allemagne', '49'], 'ES' => ['Espagne', '34'], 'IT' => ['Italie', '39'], 'PT' => ['Portugal', '351'], 'GB' => ['Royaume-Uni', '44'], 'NL' => ['Pays-Bas', '31'],
        'CA' => ['Canada', '1'], 'US' => ['États-Unis', '1'], 'HT' => ['Haïti', '509'], 'BR' => ['Brésil', '55'], 'AE' => ['Émirats arabes unis', '971'], 'TR' => ['Turquie', '90'], 'CN' => ['Chine', '86'],
    ];

    public static function key(): ?string { return self::secret('chariow_key'); }

    public static function webhookSecret(): ?string { return self::secret('chariow_secret'); }

    private static function secret(string $k): ?string
    {
        try {
            return filled($v = setting($k)) ? Crypt::decryptString($v) : null;
        } catch (Throwable) {
            return null; // clé d'application changée : à saisir de nouveau
        }
    }

    public static function ready(): bool { return setting('chariow_on') && self::key(); }

    /** Le guichet remplace le formulaire de commande pour cette publication. */
    public static function sells(Publication $p): bool { return $p->price > 0 && filled($p->chariow_product) && self::ready(); }

    private function call(string $method, string $path, array $data = []): Response
    {
        try {
            return Http::withToken((string) self::key())->acceptJson()->asJson()->timeout(25)->connectTimeout(8)->{$method}(self::URL.$path, $data);
        } catch (Throwable $e) {
            Log::warning('Chariow injoignable : '.$e->getMessage());
            throw new RuntimeException('Le guichet de paiement ne répond pas pour le moment.');
        }
    }

    /** Message à destination de l'administrateur. */
    private function explain(Response $r): string
    {
        Log::warning('Chariow '.$r->status().' : '.mb_substr((string) $r->json('message'), 0, 300));

        return match (true) {
            $r->status() === 401 => 'Chariow refuse la clé API.',
            $r->status() === 403 => 'Il manque une autorisation à la clé API. Cochez products.read, checkout.write et sales.read dans Chariow.',
            $r->status() === 404 => 'Produit introuvable ou non publié dans Chariow.',
            $r->status() === 429 => 'Trop de demandes : réessayez dans une minute.',
            default => 'Chariow a refusé la demande (code '.$r->status().').',
        };
    }

    /** Vérifie la clé et les droits de lecture. L'autorisation checkout.write ne se vérifie qu'avec un vrai achat. */
    public function test(): void
    {
        foreach (['/products', '/sales'] as $path) {
            $r = $this->call('get', $path, ['per_page' => 1]);
            if (! $r->successful()) {
                throw new RuntimeException($this->explain($r));
            }
        }
    }

    /** Produits de la boutique, pour aider à la saisie. Une panne ne bloque pas l'admin. @return array<int,array{id:string,name:string}> */
    public function products(): array
    {
        if (! self::key()) {
            return [];
        }

        return Cache::remember('vox.chariow.products', 300, function () {
            try {
                $r = $this->call('get', '/products', ['per_page' => 100]);
            } catch (RuntimeException) {
                return [];
            }

            return collect($r->successful() ? $r->json('data') : [])->filter(fn ($p) => ! empty($p['id']))->map(fn ($p) => ['id' => (string) $p['id'], 'name' => (string) ($p['name'] ?? '')])->values()->all();
        });
    }

    /** Contrôle un produit avant de le relier. @return ?string avertissement éventuel */
    public function checkProduct(string $id, int $price): ?string
    {
        $r = $this->call('get', '/products/'.rawurlencode($id));
        if (! $r->successful()) {
            throw new RuntimeException($this->explain($r));
        }
        $p = $r->json('data') ?? [];
        if (($p['status'] ?? 'published') !== 'published') {
            throw new RuntimeException('Ce produit n’est pas publié dans Chariow.');
        }
        if (in_array($p['type'] ?? '', ['service', 'coaching'], true)) {
            throw new RuntimeException('Chariow ne permet pas de vendre un service ou un coaching depuis un autre site.');
        }
        $now = data_get($p, 'pricing.effective') ?? data_get($p, 'pricing.current_price') ?? data_get($p, 'pricing.price') ?? [];
        if (! is_numeric($now['value'] ?? null)) {
            return 'Le prix du produit Chariow n’a pas pu être lu : vérifiez qu’il est bien de '.fcfa($price).'.';
        }
        if (($now['currency'] ?? 'XOF') !== 'XOF') {
            return 'Dans Chariow, ce produit est vendu en '.$now['currency'].' ('.($now['formatted'] ?? $now['value']).') : vérifiez qu’il correspond à '.fcfa($price).'.';
        }
        if ((int) round($now['value']) !== $price) {
            throw new RuntimeException('Les prix sont différents : '.fcfa($price).' sur le site, '.fcfa($now['value']).' dans Chariow. Le lecteur paierait le prix de Chariow : alignez les deux.');
        }

        return null;
    }

    /** Numéro national, en chiffres seulement. */
    public static function phone(string $raw, string $country): string
    {
        $intl = preg_match('/^\s*(\+|00)/', $raw);
        $n = preg_replace('/\D/', '', $raw);
        $n = $intl ? preg_replace('/^00/', '', $n) : $n;
        $dial = self::COUNTRIES[$country][1] ?? '';

        return $intl && $dial !== '' && str_starts_with($n, $dial) ? substr($n, strlen($dial)) : $n;
    }

    /** Ouvre une vente. @return string « payment », « completed » ou « already_purchased » */
    public function checkout(Order $o, Publication $p): string
    {
        $origin = preg_replace('~^(https?://[^/]+).*$~', '$1', strtolower((string) config('app.url')));
        $body = ['product_id' => $p->chariow_product, 'email' => $o->email, 'first_name' => $o->first_name, 'last_name' => $o->last_name,
            'phone' => ['number' => $o->phone, 'country_code' => $o->country], 'redirect_url' => route('payment.back', $o), 'custom_metadata' => ['commande' => $o->token]];
        $embed = str_starts_with($origin, 'https://');
        $r = $this->call('post', '/checkout', $body + ($embed ? ['embed_origins' => [$origin]] : []));
        if ($embed && $r->status() === 422 && str_contains(json_encode($r->json('errors') ?? []), 'embed_origins')) {
            $embed = false; // affichage dans la page refusé : le lecteur ouvrira la page de paiement
            $r = $this->call('post', '/checkout', $body);
        }
        if (! $r->successful()) {
            $why = $this->explain($r);
            if (in_array($r->status(), [400, 422], true)) {
                throw new RuntimeException('Le guichet refuse ces informations. Vérifiez votre numéro de téléphone et le pays choisi.');
            }
            report(new RuntimeException('Paiement impossible pour « '.$p->title.' ». '.$why));
            throw new RuntimeException('Le paiement est momentanément indisponible. Réessayez dans quelques minutes ou écrivez-nous.');
        }
        $step = (string) $r->json('data.step');
        if ($step === 'already_purchased') {
            return $step;
        }
        $sale = $r->json('data.purchase') ?? [];
        $url = (string) $r->json('data.payment.checkout_url');
        if (empty($sale['id']) || ($step === 'payment' && ! preg_match('~^https://~i', $url))) {
            Log::warning('Chariow, réponse inattendue : étape « '.$step.' ».');
            throw new RuntimeException('Le paiement est momentanément indisponible. Réessayez dans quelques minutes ou écrivez-nous.');
        }
        $amount = $sale['amount'] ?? null;
        // Le prix a augmenté dans Chariow sans être changé sur le site : on ne fait pas payer plus que le prix affiché
        if (($amount['currency'] ?? '') === 'XOF' && is_numeric($amount['value'] ?? null) && round($amount['value']) > $p->price) {
            report(new RuntimeException('Vente bloquée : « '.$p->title.' » coûte '.fcfa($amount['value']).' dans Chariow et '.fcfa($p->price).' sur le site.'));
            throw new RuntimeException('Le prix de cette publication est en cours de mise à jour. Réessayez plus tard ou écrivez-nous.');
        }
        // Chariow peut rendre une vente déjà ouverte par le même lecteur : la commande précédente lui cède la place
        Order::where('sale_id', $sale['id'])->where('id', '!=', $o->id)->where('status', '!=', 'payée')->update(['sale_id' => null, 'status' => 'abandonnée']);
        $o->update(['sale_id' => $sale['id'], 'checkout_url' => $url ?: null, 'embedded' => $embed,
            'amount' => is_numeric($amount['value'] ?? null) ? $amount['value'] : $p->price, 'currency' => $amount['currency'] ?? 'XOF']);
        if ($step === 'completed') {
            $o->applySale(['status' => 'completed'] + $sale);
        }

        return $step;
    }

    /** Demande à Chariow l'état réel de la vente : jamais déduit du seul retour du lecteur. */
    public function sync(Order $o): void
    {
        if (! $o->sale_id || $o->paid() || ! Cache::add('vox.chariow.sync.'.$o->id, 1, 8)) {
            return;
        }
        try {
            $r = $this->call('get', '/sales/'.rawurlencode($o->sale_id));
            if ($r->successful() && $r->json('data.id') === $o->sale_id) {
                $o->applySale($r->json('data'));
            } elseif (! $r->successful()) {
                $this->explain($r);
            }
        } catch (RuntimeException) {
            // nouvel essai plus tard
        }
    }

    public static function validSignature(string $raw, ?string $header): bool
    {
        $secret = self::webhookSecret();

        return $secret && $header && hash_equals('sha256='.hash_hmac('sha256', $raw, $secret), $header);
    }
}
