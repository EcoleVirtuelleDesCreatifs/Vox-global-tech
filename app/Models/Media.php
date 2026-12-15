<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Media extends Model
{
    protected $table = 'media';
    protected $fillable = ['name', 'path', 'type', 'mime', 'size', 'width', 'height', 'alt', 'tone', 'user_id', 'credit', 'source_url', 'license', 'caption', 'variants'];
    protected $casts = ['variants' => 'array'];

    public function srcset(): string
    {
        $variants = $this->variants ?? [];
        if ($this->path && $this->width) $variants[$this->width] = $this->path;
        ksort($variants);

        return collect($variants)->map(fn ($path, $width) => Storage::disk('public')->url($path).' '.$width.'w')->implode(', ');
    }

    public function url(): ?string
    {
        return $this->path ? Storage::disk('public')->url($this->path) : null;
    }

    /** Plus petite version disponible, pour les vignettes. */
    public function thumb(): ?string
    {
        $variants = $this->variants ?? [];
        ksort($variants);
        $path = reset($variants) ?: $this->path;

        return $path ? Storage::disk('public')->url($path) : null;
    }

    public function isImage(): bool { return $this->type === 'Image'; }
}
