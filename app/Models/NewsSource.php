<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Source suivie par le Desk VOX (flux RSS ou Atom). */
class NewsSource extends Model
{
    public const ZONES = ['Afrique', 'Innovation', 'Officielle'];

    protected $fillable = ['name', 'url', 'zone', 'active', 'html', 'checked_at', 'last_ok_at', 'error'];
    protected $casts = ['active' => 'boolean', 'html' => 'boolean', 'checked_at' => 'datetime', 'last_ok_at' => 'datetime'];

    public function items(): HasMany { return $this->hasMany(NewsItem::class); }
}
