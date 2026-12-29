<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Publication extends Model
{
    public const TYPES = ['Magazine', 'Livre', 'E-book', 'Rapport', 'Documentation'];

    protected $fillable = ['slug', 'type', 'title', 'subtitle', 'published_on', 'pages', 'format', 'price', 'color', 'description', 'toc', 'file_path', 'downloads', 'cover_id', 'chariow_product', 'delivery'];
    protected $casts = ['toc' => 'array', 'published_on' => 'date'];

    public function getRouteKeyName(): string { return 'slug'; }

    public function cover(): BelongsTo { return $this->belongsTo(Media::class, 'cover_id'); }

    /** Présentation sans mise en forme, pour Google et les réseaux. */
    public function plainDescription(): string { return Article::stripMarkup((string) $this->description); }

    public function url(): string { return route('publication', $this); }
}
