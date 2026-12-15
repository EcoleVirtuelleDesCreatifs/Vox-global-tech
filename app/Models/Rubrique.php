<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Rubrique extends Model
{
    protected $fillable = ['slug', 'name', 'pillar', 'promise', 'description', 'subs', 'position'];
    protected $casts = ['subs' => 'array'];

    public function getRouteKeyName(): string { return 'slug'; }

    public function articles(): HasMany { return $this->hasMany(Article::class); }

    public function url(): string { return route('rubrique', $this); }

    public function subUrl(string $sub): string { return route('rubrique.sub', [$this, \Illuminate\Support\Str::slug($sub)]); }

    /** Nom d'une sous-rubrique à partir de son adresse (« femmes-dans-la-tech »). */
    public function subFromSlug(string $slug): ?string
    {
        return collect($this->subs ?? [])->merge(Article::published()->where('rubrique_id', $this->id)->whereNotNull('sub')->distinct()->pluck('sub'))
            ->first(fn ($s) => \Illuminate\Support\Str::slug($s) === $slug);
    }

    /** Sous-rubriques contenant au moins un article publié : les autres ne sont pas proposées aux lecteurs. */
    public function liveSubs(): array
    {
        $live = \Illuminate\Support\Facades\Cache::remember('vox.subs', 600, fn () => Article::published()->whereNotNull('sub')
            ->select(['rubrique_id', 'sub'])->distinct()->get()->groupBy('rubrique_id')->map(fn ($g) => $g->pluck('sub')->all())->all());

        return array_values(array_intersect($this->subs ?? [], $live[$this->id] ?? []));
    }
}
