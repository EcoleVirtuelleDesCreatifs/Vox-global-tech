<?php

namespace App\Services\Desk;

use App\Models\NewsItem;
use App\Models\NewsTopic;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Recherche documentaire maison, sans service payant : relit les sources du sujet, retrouve les articles proches
 * dans la veille du site, interroge l'index public GDELT, puis extrait le texte utile de chaque page.
 * Les textes servent le temps de la rédaction et du contrôle ; ils ne sont pas conservés.
 */
class Researcher
{
    private const MAX_PAGES = 6;
    private const PAGE_CHARS = 6000;

    public function __construct(private FeedReader $http) {}

    /** @return array{own:bool, text:string, pages:array<int,array{url:string,title:string,text:string}>} */
    public function gather(NewsTopic $t): array
    {
        $start = collect($t->sources)->map(fn ($s) => ['url' => $s['url'], 'title' => $s['title'], 'name' => $s['name']]);
        $words = $this->keywords($t->title.' '.$start->pluck('title')->implode(' '));
        $found = $start->concat($this->fromWatch($words))->concat($this->fromIndex($t, $start))->unique('url');
        // Un seul document par site au-delà des sources d'origine : la diversité prime
        $seen = [];
        $urls = $found->filter(function ($p, $i) use (&$seen, $start) {
            $h = $this->host($p['url']);
            $keep = $i < $start->count() || ! isset($seen[$h]);
            $seen[$h] = true;

            return $keep;
        })->take(self::MAX_PAGES + 4)->values();

        $pages = [];
        foreach ($urls as $u) {
            if (count($pages) >= self::MAX_PAGES) {
                break;
            }
            $text = $this->read($u['url']);
            if (mb_strlen($text) >= 300) {
                $pages[] = ['url' => $u['url'], 'title' => $u['title'], 'text' => $text];
            }
        }
        if (! $pages) {
            throw new RuntimeException('Les pages des sources n’ont pas pu être lues. Ajoutez une autre source ou écrivez cet article vous-même.');
        }

        return ['own' => true, 'pages' => $pages,
            'text' => collect($pages)->map(fn ($p, $i) => 'Document '.($i + 1).' · '.$this->host($p['url'])."\nAdresse : {$p['url']}\nTitre : {$p['title']}\n{$p['text']}")->implode("\n\n---\n\n")];
    }

    /** Articles proches déjà repérés par la veille. */
    private function fromWatch(array $words): Collection
    {
        return NewsItem::with('source')->where('published_at', '>=', now()->subDays(20))->latest('published_at')->limit(800)->get()
            ->map(fn ($i) => ['url' => $i->url, 'title' => $i->title, 'name' => $i->source?->name, 'n' => count(array_intersect($words, $this->keywords($i->title)))])
            ->filter(fn ($i) => $i['n'] >= 3)->sortByDesc('n')->take(4)->values();
    }

    /** Index public et gratuit de la presse mondiale (GDELT). Une panne ne bloque pas la rédaction. */
    private function fromIndex(NewsTopic $t, Collection $start): Collection
    {
        $names = $this->names($t->title.' . '.$start->pluck('title')->implode(' . '));
        if (! $names) {
            return collect();
        }
        $out = collect();
        foreach ([implode(' ', array_slice($names, 0, 3)), $names[0].' (Africa OR Afrique)'] as $k => $q) {
            if ($k && ! app()->runningUnitTests()) {
                sleep(6); // rythme demandé par le service
            }
            try {
                $res = Http::timeout(15)->connectTimeout(5)->get('https://api.gdeltproject.org/api/v2/doc/doc', ['query' => $q.' (sourcelang:french OR sourcelang:english)', 'mode' => 'artlist', 'format' => 'json', 'maxrecords' => 12, 'timespan' => '30d', 'sort' => 'hybridrel']);
                $out = $out->concat(collect($res->successful() ? $res->json('articles') : [])->filter(fn ($a) => ! empty($a['url']) && ! empty($a['title']))->take(4)->map(fn ($a) => ['url' => $a['url'], 'title' => Str::limit(trim($a['title']), 200), 'name' => $a['domain'] ?? '']));
            } catch (Throwable) {
                // on continue avec les sources déjà trouvées
            }
        }

        return $out;
    }

    /** Texte principal d'une page, ou chaîne vide si elle est illisible ou refusée. */
    public function read(string $url): string
    {
        if (! $this->http->isPublic($url) || ! $this->allowed($url)) {
            return '';
        }
        try {
            $res = $this->http->prepare(Http::timeout(12))->get($url);
        } catch (Throwable) {
            return '';
        }
        if (! $res instanceof Response || ! $res->successful() || ! str_contains(strtolower($res->header('Content-Type') ?: 'text/html'), 'html')) {
            return '';
        }

        return $this->extract(substr($res->body(), 0, 3 * 1024 * 1024));
    }

    public function extract(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }
        $dom = new \DOMDocument;
        $before = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.mb_convert_encoding($html, 'UTF-8', preg_match('/charset=["\']?(iso-8859-1|windows-1252)/i', substr($html, 0, 3000)) ? 'Windows-1252' : 'UTF-8'), LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($before);
        $x = new \DOMXPath($dom);
        foreach (iterator_to_array($x->query('//script|//style|//nav|//footer|//aside|//form|//noscript|//figure|//header[not(ancestor::article)]')) as $n) {
            $n->parentNode?->removeChild($n);
        }
        // Le bloc qui contient le plus de texte en paragraphes est le corps de l'article
        $best = '';
        foreach (['//article', '//main', '//*[@itemprop="articleBody"]', '//*[contains(@class,"content")]', '//body'] as $q) {
            foreach ($x->query($q) ?: [] as $node) {
                $parts = [];
                foreach ($x->query('.//p|.//h2|.//h3|.//li', $node) as $p) {
                    $s = trim(preg_replace('/\s+/u', ' ', $p->textContent) ?? '');
                    if (mb_strlen($s) >= ($p->nodeName === 'p' ? 40 : ($p->nodeName === 'li' ? 60 : 15))) {
                        $parts[$s] = $s;
                    }
                }
                $s = implode("\n", $parts);
                if (mb_strlen($s) > mb_strlen($best)) {
                    $best = $s;
                }
            }
            if (mb_strlen($best) > 1200) {
                break;
            }
        }

        return mb_substr($best, 0, self::PAGE_CHARS);
    }

    /** Respecte le fichier robots.txt du site. */
    private function allowed(string $url): bool
    {
        $p = parse_url($url);
        $root = $p['scheme'].'://'.$p['host'];
        $rules = Cache::remember('vox.robots.'.sha1($root), 86400, function () use ($root) {
            try {
                $res = $this->http->prepare(Http::timeout(8))->get($root.'/robots.txt');
            } catch (Throwable) {
                return [];
            }
            if (! $res->successful()) {
                return [];
            }
            $out = [];
            $mine = false;
            $agents = true;
            foreach (preg_split('/\R/', substr($res->body(), 0, 200000)) as $line) {
                [$k, $v] = array_pad(array_map('trim', explode(':', preg_replace('/#.*/', '', $line), 2)), 2, '');
                $k = strtolower($k);
                if ($k === 'user-agent') {
                    $mine = ($agents ? $mine : false) || $v === '*' || stripos('voxtechglobal-veille', $v) === 0;
                    $agents = true;
                } elseif (in_array($k, ['allow', 'disallow'], true)) {
                    $agents = false;
                    if ($mine && $v !== '') {
                        $out[] = [$k === 'allow', $v];
                    }
                }
            }

            return $out;
        });
        $path = ($p['path'] ?? '/').(isset($p['query']) ? '?'.$p['query'] : '');
        $best = [-1, true];
        foreach ($rules as [$ok, $rule]) {
            $re = '#^'.str_replace(['\*', '\$'], ['.*', '$'], preg_quote($rule, '#')).'#';
            if (preg_match($re, $path) && (strlen($rule) > $best[0] || (strlen($rule) === $best[0] && $ok))) {
                $best = [strlen($rule), $ok];
            }
        }

        return $best[1];
    }

    private function host(string $url): string
    {
        return preg_replace('/^www\./', '', strtolower((string) parse_url($url, PHP_URL_HOST)));
    }

    private function keywords(string $s): array
    {
        return array_values(array_unique(array_filter(preg_split('/[^a-z0-9]+/', strtolower(Str::ascii($s))), fn ($w) => strlen($w) > 3 && ! in_array($w, ['with', 'from', 'that', 'this', 'will', 'after', 'into', 'dans', 'pour', 'avec', 'plus', 'africa', 'african', 'afrique', 'says', 'about', 'their', 'leur', 'entre', 'tech', 'startup', 'startups', 'elle', 'sont', 'cette'], true))));
    }

    /** Noms propres du sujet, les plus fréquents d'abord. @return string[] */
    private function names(string $s): array
    {
        preg_match_all('/(?<![.!?:]\s)(?<!^)\b(\p{Lu}[\p{L}0-9]{2,})/u', $s, $m);
        $n = array_count_values(array_filter($m[1], fn ($w) => ! in_array(strtolower(Str::ascii($w)), ['afrique', 'africa', 'african', 'les', 'des', 'une', 'the', 'and', 'why', 'how'], true)));
        if (! $n) {
            $n = array_count_values(array_filter(preg_split('/[^\p{L}0-9]+/u', $s), fn ($w) => mb_strlen($w) > 6));
        }
        arsort($n);

        return array_slice(array_map('strval', array_keys($n)), 0, 4);
    }
}
