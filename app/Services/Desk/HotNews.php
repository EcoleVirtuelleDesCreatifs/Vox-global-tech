<?php

namespace App\Services\Desk;

use App\Models\NewsItem;
use App\Models\NewsSource;
use App\Support\Language;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Actualité du moment : cherche dans la presse mondiale (index public GDELT) au-delà des sources suivies,
 * puis mesure la chaleur d'un sujet selon sa fraîcheur et le nombre de médias qui en parlent.
 */
class HotNews
{
    public const INDEX = 'https://api.gdeltproject.org/api/v2/doc/doc';
    public const HOT = 7;

    /** L'index traduit chaque article : les mots-clés restent en anglais, même pour la presse francophone. */
    private const TECH = '(startup OR fintech OR digital OR technology OR cybersecurity OR "artificial intelligence" OR telecom)';
    private const QUERIES = [
        self::TECH.' (Africa OR "Ivory Coast" OR Senegal OR Cameroon OR Morocco OR Benin OR Togo) sourcelang:french',
        self::TECH.' (Africa OR Nigeria OR Kenya OR Ghana OR Rwanda OR Egypt) sourcelang:english',
    ];

    /** Recherche des dernières 24 heures. Une panne ne bloque jamais la veille. @return int nombre de nouveaux titres */
    public function collect(): int
    {
        $source = NewsSource::where('url', self::INDEX)->where('active', true)->first();
        if (! $source) {
            return 0;
        }
        $new = 0;
        $ok = false;
        $why = 'La recherche ne répond pas.';
        foreach (self::QUERIES as $k => $q) {
            if ($k) {
                $this->pause();
            }
            try {
                $ask = fn () => Http::timeout(15)->connectTimeout(5)->get(self::INDEX, ['query' => $q, 'mode' => 'artlist', 'format' => 'json', 'maxrecords' => 100, 'timespan' => '24h', 'sort' => 'datedesc']);
                $res = $ask();
                if ($res->status() === 429) {
                    $this->pause();
                    $res = $ask();
                }
                if (! $res->successful() || ! is_array($res->json())) {
                    $why = $res->status() === 429 ? 'La recherche est saturée : nouvel essai à la prochaine veille.' : 'La recherche a répondu une erreur (code '.$res->status().').';
                    continue;
                }
                $ok = true;
                foreach ($res->json('articles') ?? [] as $a) {
                    $new += $this->keep($source, (array) $a) ? 1 : 0;
                }
            } catch (Throwable) {
                // la requête suivante est tentée quand même
            }
        }
        $source->update(['checked_at' => now(), 'error' => $ok ? null : $why] + ($ok ? ['last_ok_at' => now()] : []));

        return $new;
    }

    /** Rythme demandé par le service : une demande toutes les cinq secondes. */
    private function pause(): void
    {
        if (! app()->runningUnitTests()) {
            sleep(6);
        }
    }

    private function keep(NewsSource $source, array $a): bool
    {
        $url = (string) ($a['url'] ?? '');
        $title = self::cleanTitle((string) ($a['title'] ?? ''));
        // L'index cherche dans tout le texte des pages : le titre doit parler lui-même de tech et du continent
        if ($title === '' || mb_strlen($url) > 700 || ! filter_var($url, FILTER_VALIDATE_URL) || ! preg_match('#^https?://#i', $url)
            || ! NewsDesk::isTech($title) || ! Language::mentionsAfrica($title.' . '.($a['sourcecountry'] ?? ''))) {
            return false;
        }
        try {
            $at = Carbon::createFromFormat('Ymd\THis\Z', (string) ($a['seendate'] ?? ''), 'UTC')->setTimezone(config('app.timezone'));
        } catch (Throwable) {
            return false;
        }

        return NewsItem::firstOrCreate(['url_hash' => sha1($url)], ['news_source_id' => $source->id, 'title' => $title, 'url' => $url, 'summary' => '', 'published_at' => $at->isFuture() ? now() : $at])->wasRecentlyCreated;
    }

    /** Retire les espaces parasites et le nom du site ajouté en fin de titre. */
    private static function cleanTitle(string $s): string
    {
        $s = trim(preg_replace(['/\s+/u', '/\s+([,.])/u'], [' ', '$1'], html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
        if (preg_match('/^(.+)\s[|–-]\s([^|]+)$/u', $s, $m) && count(explode(' ', $m[1])) >= 6 && count(explode(' ', $m[2])) <= 5) {
            $s = $m[1];
        }

        return Str::limit(trim($s), 290);
    }

    /** Nom du média : le site lui-même quand le titre vient de la recherche. */
    public static function media(NewsItem $i): string
    {
        return $i->source->url === self::INDEX ? self::host($i->url) : $i->source->name;
    }

    public static function host(string $url): string
    {
        return preg_replace('/^www\./', '', strtolower((string) parse_url($url, PHP_URL_HOST)));
    }

    /** Chaleur de 1 à 10 : six points pour la fraîcheur, quatre pour le nombre de médias. */
    public static function heat(?Carbon $latest, int $media): int
    {
        $h = $latest ? max(0, $latest->diffInHours(now(), false)) : 99;
        $fresh = match (true) { $h < 6 => 6, $h < 12 => 5, $h < 24 => 4, $h < 36 => 2, default => 0 };

        return max(1, $fresh + min(4, max(0, $media - 1) + ($media > 2 ? 1 : 0)));
    }

    /** Les titres les plus chauds d'abord. @param Collection<int, Collection<int, NewsItem>> $groups @return Collection<int, Collection<int, NewsItem>> */
    public static function rank(Collection $groups): Collection
    {
        return $groups->sortByDesc(fn ($g) => [self::heat($g->max('published_at'), self::mediaCount($g)), $g->max('published_at')->timestamp])->values();
    }

    public static function mediaCount(Collection $items): int
    {
        return $items->map(fn ($i) => self::host($i->url))->unique()->count();
    }
}
