<?php

namespace App\Services;

use App\Models\Article;
use App\Models\Theme;
use App\Support\Countries;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Maillage interne : relie chaque article aux pages pays, aux thématiques et aux articles réellement proches. */
class InternalLinks
{
    private const MAX = 3;

    /** Thématiques dont le nom n'a qu'un sens : « Énergie » ou « Éducation » seraient liés hors sujet. */
    private const THEMES = ['ia' => ['intelligence artificielle'], 'fintech' => ['fintech', 'fintechs'], 'agritech' => ['agritech']];

    /** @var array<string,string>|null motif => adresse */
    private ?array $targets = null;
    private array $used = [];

    /** Ajoute au plus trois liens par article, à la première mention, jamais dans un lien existant. */
    public function apply(string $html): string
    {
        $inLink = 0;

        return implode('', array_map(function ($part) use (&$inLink) {
            if (str_starts_with($part, '<')) {
                $inLink += preg_match('/^<a\b/i', $part) ? 1 : (preg_match('~^</a>~i', $part) ? -1 : 0);

                return $part;
            }

            return $inLink > 0 ? $part : $this->text($part);
        }, preg_split('/(<[^>]+>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY)));
    }

    private function text(string $s): string
    {
        $new = [];
        foreach ($this->targets() as $name => $url) {
            if (count($this->used) >= self::MAX) {
                break;
            }
            // Un nom propre voisin signale une marque : « Maroc Telecom », « Orange Sénégal »
            $re = '/(?<![\p{L}\p{N}-])'.str_replace('’', '(?:’|\'|&#0?39;)', preg_quote($name, '/')).'(?![\p{L}\p{N}-]'.(preg_match('/^\p{Lu}/u', $name) ? '|\s+(?:\p{Lu}|équatoriale|du Sud))/u' : ')/iu');
            if (isset($this->used[$url]) || ! preg_match($re, $s, $m, PREG_OFFSET_CAPTURE)) {
                continue;
            }
            [$found, $at] = $m[0];
            if (preg_match('/\p{Lu}\p{L}{3,}\s$/u', substr($s, 0, $at))) {
                continue;
            }
            $this->used[$url] = true;
            $key = "\x01".count($new)."\x02"; // le lien posé ne doit pas être relu par le mot suivant
            $new[$key] = '<a href="'.e($url).'">'.$found.'</a>';
            $s = substr($s, 0, $at).$key.substr($s, $at + strlen($found));
        }

        return strtr($s, $new);
    }

    private function targets(): array
    {
        if ($this->targets === null) {
            $this->targets = [];
            foreach (array_keys(Countries::indexable()) as $c) {
                $this->targets[Countries::name($c)] = Countries::url($c);
            }
            foreach (Theme::whereIn('slug', array_keys(self::THEMES))->whereHas('articles', fn ($q) => $q->indexable())->get() as $t) {
                foreach (self::THEMES[$t->slug] as $w) $this->targets[$w] = route('theme', $t);
            }
            uksort($this->targets, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        }

        return $this->targets;
    }

    /** Articles les plus proches : mots-clés, pays, thématique et mots du titre en commun. @return Collection<int,Article> chacun porte « near » */
    public function related(Article $a, int $n = 4, array $except = []): Collection
    {
        $tags = $this->words($a->tags ?? []);
        $title = $this->titleWords($a->title);
        $land = Countries::slugs($a->country);
        $best = Article::published()->whereNotIn('id', [$a->id, ...$except])->latestFirst()->limit(400)->get(['id', 'title', 'tags', 'country', 'theme_id', 'rubrique_id', 'noindex', 'published_at'])
            ->map(function ($x) use ($a, $tags, $title, $land) {
                $x->near = 3 * min(3, count(array_intersect($tags, $this->words($x->tags ?? [])))) + 2 * min(3, count(array_intersect($title, $this->titleWords($x->title))))
                    + (array_intersect($land, Countries::slugs($x->country)) ? 3 : 0) + ($a->theme_id && $x->theme_id === $a->theme_id ? 2 : 0) + ($x->rubrique_id === $a->rubrique_id ? 1 : 0) - ($x->noindex ? 2 : 0);

                return $x;
            })->filter(fn ($x) => $x->near > 0)->sortByDesc('near')->take($n)->pluck('near', 'id');
        $full = Article::with(['rubrique', 'author', 'theme', 'cover'])->whereIn('id', $best->keys())->get()->keyBy('id');

        return $best->keys()->map(fn ($id) => tap($full->get($id), fn ($x) => $x->near = $best[$id]))->filter()->values();
    }

    private function words(array $tags): array
    {
        return array_values(array_diff(array_unique(array_map(fn ($t) => Str::slug((string) $t), $tags)), ['', 'afrique', 'tech', 'technologie', 'innovation', 'numerique']));
    }

    public static function titleWords(?string $s): array
    {
        return array_values(array_unique(array_filter(explode('-', Str::slug(str_replace(['’', "'"], ' ', (string) $s))), fn ($w) => strlen($w) > 3 && ! in_array($w, ['dans', 'pour', 'avec', 'plus', 'afrique', 'africain', 'africaine', 'africains', 'africaines', 'tech', 'leur', 'entre', 'face', 'numerique', 'numeriques', 'sont', 'cette', 'quel', 'quelle', 'comment', 'pourquoi', 'vers', 'cote', 'ivoire', 'nouveau', 'nouvelle', 'nouvelles'], true))));
    }
}
