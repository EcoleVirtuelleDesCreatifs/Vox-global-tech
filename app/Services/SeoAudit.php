<?php

namespace App\Services;

use App\Models\Article;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Points à améliorer pour le référencement, article par article. */
class SeoAudit
{
    public const SHORT = 300;

    /** @return array<int, array{0:int,1:string}> gravité (3 important, 1 conseil) et explication */
    public function issues(Article $a): array
    {
        $out = [];
        $words = $a->wordCount();
        if ($words < self::SHORT) {
            $out[] = [3, "Contenu court ($words mots) : ajoutez du contexte, des chiffres, une citation ou une explication utile au lecteur."];
        }
        if (! $a->sourceList()) {
            $out[] = [2, 'Aucune source citée.'];
        } elseif (! collect($a->sourceList())->contains(fn ($s) => $s['url'])) {
            $out[] = [1, 'Sources sans lien : ajoutez leur adresse.'];
        }
        $t = mb_strlen($a->seoTitle());
        if ($t > 65) {
            $out[] = [2, "Titre pour Google trop long ($t caractères) : écrivez une version de 60 caractères au plus, le sujet au début."];
        } elseif ($t < 30) {
            $out[] = [1, 'Titre pour Google très court : précisez le pays, l’acteur ou le fait.'];
        }
        if (mb_strlen($a->seoDescription()) < 70) {
            $out[] = [2, 'Description pour Google trop courte.'];
        }
        if ($words >= self::SHORT && ! $a->toc()) {
            $out[] = [2, 'Aucun intertitre : un tous les deux ou trois paragraphes.'];
        }
        if (! $a->cover_id) {
            $out[] = [2, 'Pas de photo : indispensable pour Google Discover et Actualités.'];
        } elseif (($a->cover?->width ?: 1200) < 1200) {
            $out[] = [1, 'Photo de moins de 1 200 px de large : trop petite pour Google Discover.'];
        }
        if (! str_contains($a->bodyToText(), '](/') && ! str_contains($a->bodyToText(), (string) parse_url(config('app.url'), PHP_URL_HOST))) {
            $out[] = [1, 'Aucun lien choisi vers un autre article du site.'];
        }
        if (count($a->tags ?? []) < 2) {
            $out[] = [1, 'Moins de deux mots-clés : ils servent à relier les articles entre eux.'];
        }
        usort($out, fn ($x, $y) => $y[0] <=> $x[0]);

        return $out;
    }

    /** Articles en ligne qui se font concurrence dans Google. @return array<int, array{0:Article,1:Article}> le plus ancien d'abord */
    public function duplicates(Collection $articles): array
    {
        $rows = $articles->sortBy('published_at')->values()->map(fn ($a) => [$a, InternalLinks::titleWords($a->title), Str::slug($a->title)]);
        $out = [];
        foreach ($rows as $i => [$a, $wa, $sa]) {
            foreach ($rows->slice($i + 1) as [$b, $wb, $sb]) {
                $all = count(array_unique([...$wa, ...$wb]));
                if ($sa === $sb || ($all >= 4 && count(array_intersect($wa, $wb)) / $all >= .8)) {
                    $out[] = [$a, $b];
                }
            }
        }

        return $out;
    }
}
