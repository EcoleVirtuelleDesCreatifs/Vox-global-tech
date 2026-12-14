<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class Campaign extends Model
{
    public const FORMATS = ['image' => 'Image (JPG, PNG, WebP)', 'gif' => 'GIF animé', 'texte' => 'Texte et bouton'];

    protected $fillable = ['advertiser', 'advertiser_email', 'slot', 'format', 'image_path', 'image_mobile_path', 'image_width', 'image_height', 'alt', 'weight',
        'title', 'cta', 'url', 'starts_on', 'ends_on', 'budget', 'max_impressions', 'impressions', 'clicks', 'active', 'expiry_notified_at'];
    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date', 'active' => 'boolean', 'expiry_notified_at' => 'datetime', 'weight' => 'integer', 'max_impressions' => 'integer'];

    public function adSlot(): BelongsTo { return $this->belongsTo(AdSlot::class, 'slot', 'code'); }

    /** Campagne active, dans sa période de diffusion et sous son plafond d’impressions. */
    public function scopeRunning($q)
    {
        $today = now()->toDateString();

        return $q->where('active', true)
            ->where(fn ($w) => $w->whereNull('starts_on')->orWhereDate('starts_on', '<=', $today))
            ->where(fn ($w) => $w->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today))
            ->where(fn ($w) => $w->whereNull('max_impressions')->orWhereColumn('impressions', '<', 'max_impressions'));
    }

    public function hasVisual(): bool
    {
        return $this->format !== 'texte' && $this->image_path;
    }

    public function imageUrl(bool $mobile = false): ?string
    {
        $path = $mobile ? $this->image_mobile_path : $this->image_path;

        return $path ? Storage::disk('public')->url($path) : null;
    }

    public function deleteFiles(array $only = ['image_path', 'image_mobile_path']): void
    {
        foreach ($only as $field) if ($this->{$field}) Storage::disk('public')->delete($this->{$field});
    }

    public function ctr(): float
    {
        return $this->impressions ? round($this->clicks / $this->impressions * 100, 2) : 0.0;
    }
}
