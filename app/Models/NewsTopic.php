<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sujet proposé à la rédaction par le Desk VOX. */
class NewsTopic extends Model
{
    public const STATUSES = ['proposé', 'retenu', 'écarté'];

    protected $fillable = ['day', 'title', 'angle', 'why', 'rubrique_id', 'score', 'sources', 'status', 'chosen_by', 'article_id'];
    protected $casts = ['day' => 'date', 'sources' => 'array', 'score' => 'integer'];

    public function rubrique(): BelongsTo { return $this->belongsTo(Rubrique::class); }
    public function article(): BelongsTo { return $this->belongsTo(Article::class); }

    /** Nombre de médias distincts qui parlent du sujet. */
    public function mediaCount(): int { return count(array_unique(array_column($this->sources ?? [], 'name'))); }
}
