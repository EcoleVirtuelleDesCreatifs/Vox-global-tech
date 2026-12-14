<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class AdSlot extends Model
{
    public const ORDERS = ['aleatoire' => 'Aléatoire pondéré (selon le poids)', 'priorite' => 'Par priorité (poids le plus élevé d’abord)'];

    protected $primaryKey = 'code';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = false;
    protected $fillable = ['code', 'name', 'size', 'location', 'position', 'rotation_seconds', 'rotation_order', 'max_ads'];
    protected $casts = ['rotation_seconds' => 'integer', 'max_ads' => 'integer'];

    /** Dimensions de référence en pixels (« 728 × 90 »), null pour les formats sans visuel fixe. */
    public function pixels(): ?array
    {
        return preg_match('/(\d+)\s*[×x]\s*(\d+)/u', $this->size, $m) ? [(int) $m[1], (int) $m[2]] : null;
    }

    /** Ordre de passage des annonces du carrousel, limité au nombre maximal d’annonces. */
    public function arrange(Collection $ads): Collection
    {
        if ($this->rotation_order === 'priorite') {
            $ads = $ads->sortByDesc('weight')->values();
        } else {
            // Tirage pondéré sans remise : une annonce de poids 6 passe plus souvent en premier qu’une de poids 2.
            $ads = $ads->sortByDesc(fn ($c) => (mt_rand(1, 1000000) / 1000000) ** (1 / max(1, $c->weight)))->values();
        }

        return $ads->take(max(1, $this->max_ads ?: 6));
    }
}
