<?php

namespace App\Models;

use App\Services\Desk\HotNews;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** Sujet proposé à la rédaction par le Desk VOX, puis brouillon préparé par l'IA. */
class NewsTopic extends Model
{
    public const STATUSES = ['proposé', 'retenu', 'écarté'];

    /** Étapes de rédaction : recherche, écriture, contrôle des faits. */
    public const STEPS = ['recherche' => 'Recherche des sources', 'redaction' => 'Rédaction', 'controle' => 'Contrôle des faits'];

    protected $fillable = ['day', 'edition', 'title', 'angle', 'why', 'rubrique_id', 'score', 'sources', 'edited', 'status', 'chosen_by', 'article_id',
        'draft_state', 'draft_tries', 'draft_error', 'notes', 'checks', 'draft_text', 'final_text', 'reviewed_by', 'reviewed_at'];
    protected $casts = ['day' => 'date', 'edition' => 'integer', 'sources' => 'array', 'score' => 'integer', 'edited' => 'boolean', 'notes' => 'array', 'checks' => 'array', 'reviewed_at' => 'datetime'];

    public function rubrique(): BelongsTo { return $this->belongsTo(Rubrique::class); }
    public function article(): BelongsTo { return $this->belongsTo(Article::class); }

    /** Nombre de médias distincts qui parlent du sujet. */
    public function mediaCount(): int { return count(array_unique(array_column($this->sources ?? [], 'name'))); }

    /** Dernière parution repérée parmi les sources. */
    public function latestAt(): ?Carbon
    {
        $at = collect($this->sources)->pluck('at')->filter()->max();

        return $at ? Carbon::parse($at) : null;
    }

    /** Chaleur actuelle : elle baisse d'elle-même avec les heures. */
    public function heat(): int { return $this->latestAt() ? HotNews::heat($this->latestAt(), collect($this->sources)->map(fn ($s) => HotNews::host($s['url']))->unique()->count()) : 1; }

    public function isHot(): bool { return $this->heat() >= HotNews::HOT; }

    public function inProgress(): bool { return isset(self::STEPS[$this->draft_state]); }

    /** L'article est écrit par le Desk et consultable, même si le contrôle des faits continue ou a échoué. */
    public function written(): bool { return in_array($this->draft_state, ['pret', 'controle'], true) || ($this->draft_state === 'echec' && $this->article_id && $this->checks !== null); }

    /** Un brouillon de l'IA ne peut pas paraître tant qu'une personne ne l'a pas relu. */
    public function needsReview(): bool { return $this->written() && ! $this->reviewed_at; }

    /** Sujets à écrire d'abord, contrôles ensuite. */
    public function scopeToDraft(Builder $q): Builder
    {
        return $q->whereIn('draft_state', array_keys(self::STEPS))->orderByRaw("case draft_state when 'redaction' then 0 when 'recherche' then 1 else 2 end")->orderBy('updated_at');
    }

    /** Moins de deux sites différents et pas de source officielle. */
    public function weakSources(): bool { return (bool) ($this->checks['weak'] ?? false); }
}
