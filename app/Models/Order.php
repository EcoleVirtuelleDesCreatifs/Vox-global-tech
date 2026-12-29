<?php

namespace App\Models;

use App\Mail\VoxMail;
use App\Services\Notifier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Throwable;

/** Commande payée sur le guichet Chariow. */
class Order extends Model
{
    public const STATUSES = ['en attente', 'payée', 'échouée', 'abandonnée'];

    /** Statuts de Chariow : « settled » est une vente payée dont les gains ont été versés. */
    private const FROM_CHARIOW = ['completed' => 'payée', 'settled' => 'payée', 'failed' => 'échouée', 'abandoned' => 'abandonnée'];

    protected $fillable = ['token', 'publication_id', 'title', 'sale_id', 'status', 'first_name', 'last_name', 'email', 'phone', 'country', 'amount', 'currency', 'checkout_url', 'embedded', 'paid_at'];
    protected $casts = ['amount' => 'float', 'embedded' => 'boolean', 'paid_at' => 'datetime'];

    public function getRouteKeyName(): string { return 'token'; }

    public function publication(): BelongsTo { return $this->belongsTo(Publication::class); }

    public function paid(): bool { return $this->status === 'payée'; }

    public function pending(): bool { return $this->status === 'en attente'; }

    public function price(): string
    {
        return $this->amount === null ? '' : (in_array($this->currency, ['XOF', 'XAF', null], true) ? fcfa($this->amount) : nf($this->amount, 2).' '.$this->currency);
    }

    /** Applique l'état d'une vente reçu de Chariow. Une vente payée le reste, et n'est annoncée qu'une fois. */
    public function applySale(array $sale): void
    {
        $to = self::FROM_CHARIOW[$sale['status'] ?? ''] ?? null;
        if (! $to || $this->paid() || $to === $this->status) {
            return;
        }
        $set = ['status' => $to, 'updated_at' => now()] + ($to === 'payée' ? ['paid_at' => now()] : []);
        if (is_numeric($sale['amount']['value'] ?? null)) {
            $set += ['amount' => $sale['amount']['value'], 'currency' => $sale['amount']['currency'] ?? $this->currency];
        }
        // La notification et la vérification peuvent arriver ensemble : une seule l'emporte
        $won = static::whereKey($this->id)->where('status', '!=', 'payée')->update($set);
        $this->refresh();
        if ($won && $to === 'payée') {
            try {
                Notifier::send(Notifier::staff(), new VoxMail('Vente : '.$this->title, 'Nouvelle vente en bibliothèque', [], ['label' => 'Voir les ventes', 'url' => route('admin.sales')], [],
                    [['Publication', $this->title], ['Montant', $this->price()], ['Client', $this->first_name.' '.$this->last_name.' · '.$this->email]]));
            } catch (Throwable $e) {
                report($e);
            }
        }
    }
}
