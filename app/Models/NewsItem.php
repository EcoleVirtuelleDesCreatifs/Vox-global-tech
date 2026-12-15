<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Titre et résumé repérés dans une source. Le texte intégral n'est jamais copié. */
class NewsItem extends Model
{
    protected $fillable = ['news_source_id', 'title', 'url', 'url_hash', 'summary', 'published_at'];
    protected $casts = ['published_at' => 'datetime'];

    public function source(): BelongsTo { return $this->belongsTo(NewsSource::class, 'news_source_id'); }
}
