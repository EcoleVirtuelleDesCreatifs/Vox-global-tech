<?php

namespace App\Services\Desk;

use App\Models\NewsItem;
use App\Models\NewsSource;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** Lecture des flux RSS et Atom des sources. Seuls le titre, le lien et un court résumé sont conservés. */
class FeedReader
{
    private const MAX_BYTES = 4 * 1024 * 1024;
    private const WINDOW_DAYS = 3;

    /** Lit toutes les sources actives. @return int nombre de nouveaux titres */
    public function collect(): int
    {
        $sources = NewsSource::where('active', true)->where('url', '!=', HotNews::INDEX)->get();
        $new = app(HotNews::class)->collect();
        foreach ($sources->chunk(5) as $group) {
            $group = $group->filter(fn ($s) => $this->isPublic($s->url) ?: tap(false, fn () => $this->fail($s, 'Adresse non autorisée.')));
            $answers = Http::pool(fn ($pool) => $group->map(fn ($s) => $this->prepare($pool->as((string) $s->id))->get($s->url))->all());
            foreach ($group as $s) {
                try {
                    $new += $this->read($s, $answers[(string) $s->id] ?? null);
                } catch (Throwable $e) {
                    $this->fail($s, $e::class === RuntimeException::class ? $e->getMessage() : 'Lecture impossible.');
                }
            }
        }

        return $new;
    }

    /** Vérifie une adresse avant de l'ajouter. @return array{url:string,count:int} */
    public function test(string $url): array
    {
        if (! $this->isPublic($url)) {
            throw new RuntimeException('Cette adresse n’est pas autorisée.');
        }
        try {
            $res = $this->prepare(Http::timeout(10))->get($url);
        } catch (Throwable) {
            throw new RuntimeException('Le site ne répond pas.');
        }
        [$items, $final] = $this->resolve($res, $url, true);

        return ['url' => $final, 'count' => count($items)];
    }

    private function read(NewsSource $s, mixed $res): int
    {
        if (! $res instanceof Response) {
            throw new RuntimeException('Le site ne répond pas.');
        }
        [$items, $url, $html] = $this->resolve($res, $s->url);
        // Page sans flux : au premier passage, on mémorise l'existant sans le présenter comme une nouveauté
        $first = $html && ! $s->items()->exists() && ! $s->html;
        $new = 0;
        $min = now()->subDays(self::WINDOW_DAYS);
        foreach (array_slice($items, 0, 40) as $i) {
            if ($i['date']->lt($min)) {
                continue;
            }
            $i['date'] = $first ? now()->subDays(self::WINDOW_DAYS) : $i['date'];
            $row = NewsItem::firstOrCreate(['url_hash' => sha1($i['url'])], ['news_source_id' => $s->id, 'title' => $i['title'], 'url' => $i['url'], 'summary' => $i['summary'], 'published_at' => $i['date']]);
            $new += $row->wasRecentlyCreated && ! $first ? 1 : 0;
        }
        $s->update(['url' => $url, 'html' => $html, 'checked_at' => now(), 'last_ok_at' => now(), 'error' => null]);

        return $new;
    }

    private function fail(NewsSource $s, string $why): void
    {
        $s->update(['checked_at' => now(), 'error' => Str::limit($why, 190)]);
    }

    /** Analyse la réponse ; si c'est une page web, cherche son flux, sinon lit ses titres. @return array{0:array,1:string,2:bool} */
    private function resolve(Response $res, string $url): array
    {
        $body = $this->body($res);
        if ($items = $this->parse($body, $url)) {
            return [$items, $url, false];
        }
        $feed = $this->discover($body, $url);
        if ($feed && $feed !== $url && $this->isPublic($feed)) {
            try {
                $next = $this->prepare(Http::timeout(10))->get($feed);
                if ($items = $this->parse($this->body($next), $feed)) {
                    return [$items, $feed, false];
                }
            } catch (Throwable) {
                // flux annoncé mais illisible : on se rabat sur les titres de la page
            }
        }
        if (count($items = $this->headlines($body, $url)) >= 3) {
            return [$items, $url, true];
        }
        throw new RuntimeException('Aucun flux d’actualité lisible à cette adresse.');
    }

    private function body(Response $res): string
    {
        if (! $res->successful()) {
            throw new RuntimeException(in_array($res->status(), [401, 403, 429], true) ? 'Le site refuse la lecture automatique (code '.$res->status().').' : 'Le site répond avec une erreur (code '.$res->status().').');
        }

        return substr($res->body(), 0, self::MAX_BYTES);
    }

    /** @return array<int, array{title:string,url:string,summary:string,date:Carbon}> */
    public function parse(string $xml, string $base): array
    {
        $xml = ltrim($xml, "\xEF\xBB\xBF \t\r\n");
        if (! preg_match('/<(rss|feed|rdf:RDF)[\s>]/i', substr($xml, 0, 4000)) || stripos(substr($xml, 0, 4000), '<!ENTITY') !== false) {
            return [];
        }
        $before = libxml_use_internal_errors(true);
        $doc = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($before);
        if (! $doc) {
            return [];
        }
        $out = [];
        foreach ($doc->xpath('//*[local-name()="item" or local-name()="entry"]') ?: [] as $n) {
            $get = fn (string ...$names) => trim((string) collect($names)->map(fn ($x) => (string) (($n->xpath('./*[local-name()="'.$x.'"]') ?: [''])[0]))->first(fn ($v) => trim($v) !== ''));
            $link = $get('link');
            if ($link === '') {
                foreach ($n->xpath('./*[local-name()="link"]') ?: [] as $l) {
                    if (in_array((string) ($l['rel'] ?? 'alternate'), ['', 'alternate'], true)) {
                        $link = (string) $l['href'];
                        break;
                    }
                }
            }
            $link = $this->cleanUrl($this->absolute($link, $base));
            $title = $this->text($get('title'), 290);
            if ($title === '' || ! $link || mb_strlen($link) > 700) {
                continue;
            }
            try {
                $date = Carbon::parse($get('pubDate', 'published', 'date', 'updated') ?: 'now')->setTimezone(config('app.timezone'));
            } catch (Throwable) {
                $date = now();
            }
            $out[] = ['title' => $title, 'url' => $link, 'summary' => $this->text($get('description', 'summary', 'encoded', 'content'), 500), 'date' => $date->isFuture() ? now() : $date];
        }

        return $out;
    }

    /** Titres d'une page d'actualités sans flux : liens portés par un intertitre ou dont le texte est assez long. */
    private function headlines(string $html, string $base): array
    {
        $dom = new \DOMDocument;
        $before = libxml_use_internal_errors(true);
        $ok = $html !== '' && $dom->loadHTML('<?xml encoding="UTF-8">'.mb_convert_encoding($html, 'UTF-8', preg_match('/charset=["\']?(iso-8859-1|windows-1252)/i', substr($html, 0, 3000)) ? 'Windows-1252' : 'UTF-8'), LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($before);
        if (! $ok) {
            return [];
        }
        $host = fn (string $u) => preg_replace('/^www\./', '', strtolower((string) parse_url($u, PHP_URL_HOST)));
        $out = [];
        $x = new \DOMXPath($dom);
        foreach ($x->query('//a[@href][not(ancestor::nav)][not(ancestor::footer)][not(ancestor::header[not(ancestor::article)])]') as $a) {
            $title = $this->text($a->textContent, 290);
            $inHeading = $x->query('ancestor::h1|ancestor::h2|ancestor::h3|ancestor::h4|.//h1|.//h2|.//h3|.//h4', $a)->length > 0;
            $words = str_word_count(\Illuminate\Support\Str::ascii($title));
            $url = $this->cleanUrl($this->absolute($a->getAttribute('href'), $base));
            if (! $url || mb_strlen($url) > 700 || $host($url) !== $host($base) || rtrim($url, '/') === rtrim($base, '/') || $words < ($inHeading ? 4 : 7) || mb_strlen($title) > 220 || isset($out[$url])) {
                continue;
            }
            $out[$url] = ['title' => $title, 'url' => $url, 'summary' => '', 'date' => now()];
        }

        return array_slice(array_values($out), 0, 40);
    }

    private function discover(string $html, string $base): ?string
    {
        preg_match_all('/<link\b[^>]*>/i', substr($html, 0, 300000), $m);
        foreach ($m[0] as $tag) {
            if (preg_match('#application/(rss|atom)\+xml#i', $tag) && preg_match('/href\s*=\s*["\']([^"\']+)/i', $tag, $h)) {
                return $this->absolute(html_entity_decode($h[1], ENT_QUOTES | ENT_HTML5), $base);
            }
        }

        return null;
    }

    private function text(string $s, int $max): string
    {
        $s = html_entity_decode(strip_tags(html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8')), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return Str::limit(trim(preg_replace('/\s+/u', ' ', $s) ?? ''), $max);
    }

    private function absolute(string $u, string $base): string
    {
        $u = trim($u);
        if ($u === '' || preg_match('#^https?://#i', $u)) {
            return $u;
        }
        $p = parse_url($base);
        if (str_starts_with($u, '//')) {
            return $p['scheme'].':'.$u;
        }

        return preg_match('#^[a-z][a-z0-9+.-]*:#i', $u) ? '' : $p['scheme'].'://'.$p['host'].'/'.ltrim($u, '/');
    }

    private function cleanUrl(string $u): ?string
    {
        if (! filter_var($u, FILTER_VALIDATE_URL) || ! preg_match('#^https?://#i', $u)) {
            return null;
        }
        [$u] = explode('#', $u, 2);
        [$path, $query] = array_pad(explode('?', $u, 2), 2, '');
        $keep = array_filter(explode('&', $query), fn ($q) => $q !== '' && ! preg_match('/^(utm_|fbclid|gclid)/i', $q));

        return $path.($keep ? '?'.implode('&', $keep) : '');
    }

    /** Refuse les adresses internes au serveur ou au réseau privé. */
    public function isPublic(string $url): bool
    {
        $p = parse_url($url);
        if (! $p || ! in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true) || empty($p['host']) || isset($p['user']) || ! in_array($p['port'] ?? 443, [80, 443], true)) {
            return false;
        }
        $host = trim($p['host'], '[]');
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (@gethostbynamel($host) ?: []);
        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return false;
            }
        }

        return strtolower($host) !== 'localhost';
    }

    public function prepare($http)
    {
        return $http->timeout(10)->connectTimeout(5)->withHeaders([
            'User-Agent' => 'VoxTechGlobal-Veille/1.0 (+'.rtrim((string) config('app.url'), '/').')',
            'Accept' => 'application/rss+xml, application/atom+xml, application/xml;q=0.9, text/html;q=0.7',
        ])->withOptions([
            'allow_redirects' => ['max' => 4, 'protocols' => ['http', 'https'], 'on_redirect' => function ($req, $res, $uri) {
                if (! $this->isPublic((string) $uri)) {
                    throw new RuntimeException('Redirection non autorisée.');
                }
            }],
            'progress' => function ($total, $done) {
                if ($done > self::MAX_BYTES) {
                    throw new RuntimeException('Flux trop volumineux.');
                }
            },
        ]);
    }
}
