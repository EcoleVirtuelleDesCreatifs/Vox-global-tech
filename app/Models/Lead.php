<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Lead extends Model
{
    protected $fillable = ['kind', 'name', 'company', 'email', 'subject', 'format', 'budget', 'message', 'read_at'];
    protected $casts = ['read_at' => 'datetime'];

    /** Les demandes d'annonceurs sont réservées à l'administration et au service commercial. */
    public function scopeVisibleTo($q, ?User $user)
    {
        return $q->when(! $user?->canDo('ads'), fn ($w) => $w->where('kind', '!=', 'Annonceur'));
    }
}
