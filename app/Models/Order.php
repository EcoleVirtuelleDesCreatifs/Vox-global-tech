<?php

namespace App\Models;

use App\Mail\VoxMail;
use App\Services\Chariow;
use App\Services\Notifier;
use App\Services\XPaye;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** Commande payée en ligne, sur le guichet XPaye ou Chariow. */
class Order extends Model
{
    public const STATUSES = ['en attente', 'payée', 'échouée', 'abandonnée', 'remboursée'];

    /** Statuts de Chariow : « settled » est une vente payée dont les gains ont été versés. */
    private const FROM_CHARIOW = ['completed' => 'payée', 'settled' => 'payée', 'failed' => 'échouée', 'abandoned' => 'abandonnée'];

    protected $fillable = ['token', 'publication_id', 'title', 'sale_id', 'status', 'first_name', 'last_name', 'email', 'phone', 'country', 'amount', 'currency', 'checkout_url', 'embedded', 'paid_at', 'provider', 'test', 'format', 'address', 'downloads', 'sent_at'];
    protected $attributes = ['status' => 'en attente', 'provider' => 'chariow', 'test' => false, 'downloads' => 0];
    protected $casts = ['amount' => 'float', 'embedded' => 'boolean', 'paid_at' => 'datetime', 'test' => 'boolean', 'downloads' => 'integer', 'sent_at' => 'datetime'];

    /** Un lien de téléchargement sert au client, pas à une diffusion publique. */
    public const MAX_DOWNLOADS = 10;

    public function getRouteKeyName(): string { return 'token'; }

    public function publication(): BelongsTo { return $this->belongsTo(Publication::class); }

    public function paid(): bool { return $this->status === 'payée'; }

    public function pending(): bool { return $this->status === 'en attente'; }

    public function price(): string
    {
        return $this->amount === null ? '' : (in_array($this->currency, ['XOF', 'XAF', null], true) ? fcfa($this->amount) : nf($this->amount, 2).' '.$this->currency);
    }

    /** Le site livre lui-même ce fichier (XPaye). Chariow envoie les siens. */
    public function hasFile(): bool { return $this->provider === 'xpaye' && $this->format === 'fichier'; }

    public function filePath(): ?string
    {
        $path = $this->publication?->file_path;

        return $path && Storage::disk('local')->exists($path) ? $path : null;
    }

    /** Vérifie l'état du paiement auprès du guichet utilisé. */
    public function sync(bool $force = false): bool
    {
        if ($this->provider === 'xpaye') {
            return app(XPaye::class)->sync($this, $force);
        }
        app(Chariow::class)->sync($this);

        return true;
    }

    /** Applique l'état d'une vente reçu de Chariow. */
    public function applySale(array $sale): void
    {
        $to = self::FROM_CHARIOW[$sale['status'] ?? ''] ?? null;
        if ($to) {
            $this->settle($to, is_numeric($sale['amount']['value'] ?? null) ? ['amount' => $sale['amount']['value'], 'currency' => $sale['amount']['currency'] ?? $this->currency] : []);
        }
    }

    /** Une vente payée ne change plus, sauf remboursement, et n'est annoncée qu'une fois. */
    public function settle(string $to, array $set = []): void
    {
        if ($to === $this->status || $this->status === 'remboursée' || ($this->paid() && $to !== 'remboursée')) {
            return;
        }
        // La notification et la vérification peuvent arriver ensemble : une seule l'emporte
        $q = static::whereKey($this->id)->where('status', '!=', 'remboursée');
        $won = ($to === 'remboursée' ? $q : $q->where('status', '!=', 'payée'))->update($set + ['status' => $to, 'updated_at' => now()] + ($to === 'payée' ? ['paid_at' => now()] : []));
        $this->refresh();
        if ($won && $to === 'payée') {
            $this->announce();
        }
    }

    private function announce(): void
    {
        $tag = $this->test ? '[TEST] ' : '';
        $rows = [['Publication', $this->title], ['Montant', $this->price()], ['Client', $this->first_name.' '.$this->last_name.' · '.$this->email], ['Téléphone', $this->phone]];
        if ($this->format === 'imprime') {
            $rows[] = ['À livrer', (string) $this->address];
        }
        try {
            Notifier::send(Notifier::staff(), new VoxMail($tag.'Vente : '.$this->title, $this->format === 'imprime' ? 'Livre imprimé à envoyer' : 'Nouvelle vente en bibliothèque', [], ['label' => 'Voir les ventes', 'url' => route('admin.sales')], [], $rows, $this->email, $this->first_name.' '.$this->last_name));
            if ($this->provider === 'xpaye') { // Chariow écrit lui-même à ses acheteurs
                $file = $this->format === 'fichier';
                Notifier::send($this->email, new VoxMail($tag.'Votre achat : '.$this->title, 'Merci pour votre achat', [
                    'Bonjour '.e($this->first_name).',', 'Votre paiement de '.$this->price().' pour « **'.e($this->title).'** » est confirmé.',
                    $file ? 'Téléchargez votre fichier avec le bouton ci-dessous. Ce lien est personnel : gardez cet e-mail.' : 'Nous préparons votre livre et vous contactons au '.e($this->phone).' pour la livraison.'],
                    ['label' => $file ? 'Télécharger mon fichier' : 'Voir ma commande', 'url' => route('payment', $this)], ['Commande VTG-'.$this->id.'.'], [], setting('email_redaction'), setting('name')));
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
