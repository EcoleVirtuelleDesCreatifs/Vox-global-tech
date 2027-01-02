<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\Author;
use App\Models\Dossier;
use App\Models\Publication;
use App\Models\Rubrique;
use App\Models\Theme;
use App\Services\Analytics;
use App\Services\IndexNow;
use App\Services\OgImage;
use App\Support\Countries;
use Illuminate\Support\Facades\Cache;

class SeoController extends Controller
{
    public function robots()
    {
        $ai = (bool) setting('ai_crawlers');
        // Un robot nommé ignore le groupe « * » : les zones privées sont donc répétées pour les IA
        $private = ['Disallow: /admin', 'Disallow: /recherche', 'Disallow: /api/', 'Disallow: /nl/', 'Disallow: /pub/', 'Disallow: /newsletter/', 'Disallow: /*?*tri=', 'Disallow: /*?*opportunite='];
        $lines = ['# '.setting('name').' — robots.txt du site officiel', 'User-agent: *', 'Allow: /', ...$private, ''];
        $lines[] = '# Moteurs de réponse et assistants IA (GEO) : '.($ai ? 'autorisés' : 'bloqués');
        $bots = array_keys(array_filter(Analytics::BOTS, fn ($k) => $k === 'ai'));
        if ($ai) {
            array_push($lines, ...array_map(fn ($b) => 'User-agent: '.$b, $bots), ...['Allow: /', ...$private, '']);
        } else {
            foreach ($bots as $bot) array_push($lines, 'User-agent: '.$bot, 'Disallow: /', '');
        }
        $lines[] = 'Sitemap: '.route('sitemap');
        $lines[] = '# Résumé du média pour les modèles de langage : '.route('llms');

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function sitemapIndex()
    {
        // Une section vide est signalée en erreur par Search Console : on ne la déclare pas
        $parts = array_filter(['pages', 'articles', 'news', 'taxonomies', 'publications'], fn ($p) => match ($p) {
            'articles' => Article::indexable()->exists(),
            'news' => Article::indexable()->where('published_at', '>=', now()->subHours(48))->exists(),
            'publications' => Publication::exists(),
            default => true,
        });
        // Date propre à chaque plan : une date fausse fait ignorer l'information par Google
        $changed = Article::indexable()->max('updated_at');
        $dates = ['pages' => $changed, 'articles' => $changed, 'taxonomies' => $changed, 'news' => Article::indexable()->max('published_at'), 'publications' => Publication::max('updated_at')];
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($parts as $p) {
            $xml .= '  <sitemap><loc>'.e(route('sitemap.part', $p)).'</loc>'.(($last = $dates[$p]) ? '<lastmod>'.\Illuminate\Support\Carbon::parse($last)->toAtomString().'</lastmod>' : '')."</sitemap>\n";
        }

        return response($xml.'</sitemapindex>', 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function sitemap(string $part)
    {
        $xml = Cache::remember('vox.sitemap.'.$part, 900, fn () => $this->buildSitemap($part));

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    protected function buildSitemap(string $part): string
    {
        $urls = [];
        $news = false;
        switch ($part) {
            case 'pages':
                $last = Article::published()->max('updated_at');
                $urls[] = [route('home'), $last, 'hourly', '1.0'];
                foreach (array_filter(['dossiers', Publication::exists() ? 'bibliotheque' : null, 'newsletter', 'proposer', 'apropos', 'charte', 'annoncer', 'contact', 'mentions', 'confidentialite', 'conditions', 'plan']) as $r) {
                    $urls[] = [route($r), null, 'monthly', in_array($r, ['dossiers', 'bibliotheque'], true) ? '0.7' : '0.4'];
                }
                break;
            case 'articles':
                Article::indexable()->with('cover')->latestFirst()->select(['id', 'slug', 'updated_at', 'published_at', 'title', 'cover_id'])->chunk(500, function ($chunk) use (&$urls) {
                    foreach ($chunk as $a) {
                        $urls[] = [$a->url(), max($a->updated_at, $a->published_at), 'weekly', '0.8', $a->cover?->url() ?: route('og.article', $a), $a->title];
                    }
                });
                break;
            case 'news': // Google News : articles des 48 dernières heures
                $news = true;
                foreach (Article::indexable()->where('published_at', '>=', now()->subHours(48))->latestFirst()->limit(1000)->get() as $a) {
                    $urls[] = [$a->url(), $a->published_at, null, null, null, $a->title, $a->published_at];
                }
                break;
            case 'taxonomies':
                $live = fn ($q) => $q->indexable();
                $subs = Article::indexable()->whereNotNull('sub')->selectRaw('rubrique_id, sub, MAX(updated_at) as m')->groupBy('rubrique_id', 'sub')->get()->groupBy('rubrique_id');
                foreach (Rubrique::orderBy('position')->get() as $r) {
                    $urls[] = [route('rubrique', $r), Article::published()->where('rubrique_id', $r->id)->max('updated_at'), 'daily', '0.8'];
                    foreach ($subs->get($r->id, collect()) as $s) {
                        if (in_array($s->sub, $r->subs ?? [], true)) $urls[] = [$r->subUrl($s->sub), $s->m, 'weekly', '0.6'];
                    }
                }
                if ($lands = Countries::indexable()) $urls[] = [route('pays.index'), null, 'weekly', '0.6'];
                foreach ($lands as $s => $c) $urls[] = [Countries::url($s), $c['last'], 'daily', '0.7'];
                foreach (Theme::whereHas('articles', $live)->get() as $t) $urls[] = [route('theme', $t), null, 'daily', '0.6'];
                foreach (Dossier::whereHas('articles', $live)->get() as $d) $urls[] = [route('dossier', $d), $d->updated_at, 'weekly', '0.7'];
                foreach (Author::whereHas('articles', $live)->get() as $au) $urls[] = [route('auteur', $au), null, 'weekly', '0.5'];
                break;
            case 'publications':
                foreach (Publication::all() as $p) $urls[] = [$p->url(), $p->updated_at, 'monthly', '0.6'];
                break;
        }
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"'
            .($news ? ' xmlns:news="http://www.google.com/schemas/sitemap-news/0.9"' : '').'>'."\n";
        foreach ($urls as $u) {
            $xml .= '  <url><loc>'.e($u[0]).'</loc>';
            if (! empty($u[1])) $xml .= '<lastmod>'.\Illuminate\Support\Carbon::parse($u[1])->toAtomString().'</lastmod>';
            if (! empty($u[2])) $xml .= '<changefreq>'.$u[2].'</changefreq>';
            if (! empty($u[3])) $xml .= '<priority>'.$u[3].'</priority>';
            if (! empty($u[4])) $xml .= '<image:image><image:loc>'.e($u[4]).'</image:loc><image:title>'.e($u[5]).'</image:title></image:image>';
            if ($news) {
                $xml .= '<news:news><news:publication><news:name>'.e(setting('name')).'</news:name><news:language>fr</news:language></news:publication>'
                    .'<news:publication_date>'.$u[6]->toAtomString().'</news:publication_date><news:title>'.e($u[5]).'</news:title></news:news>';
            }
            $xml .= "</url>\n";
        }

        return $xml.'</urlset>';
    }

    /** llms.txt : présentation structurée du média pour les moteurs de réponse IA (GEO). */
    public function llms()
    {
        $txt = Cache::remember('vox.llms', 900, function () {
            $live = fn ($q) => $q->published();
            $clean = fn (?string $t) => trim(preg_replace('/\s+/', ' ', strtr((string) $t, ['[' => '(', ']' => ')'])));
            $link = fn (string $label, string $url, ?string $note = null) => '- ['.$clean($label).']('.$url.')'.($note ? ': '.$clean($note) : '')."\n";
            $out = '# '.setting('name')."\n\n> ".$clean(setting('seo_description'))."\n\n";
            $out .= setting('name').' (VTG) est un média numérique francophone initié par l’École Virtuelle des Créatifs (EVC), basé à Abidjan (Côte d’Ivoire). '
                ."Il couvre les talents, les startups et les innovations technologiques, avec une attention particulière à l’Afrique.\n\n"
                .'- Site officiel : '.route('home')."\n"
                ."- Langue : français\n"
                .'- Articles publiés : '.Article::published()->count()."\n"
                .'- Dernière publication : '.(Article::published()->latestFirst()->first()?->published_at?->toDateString() ?? 'aucune')."\n"
                ."- Chaque article existe en Markdown : ajoutez « .md » à son adresse.\n"
                ."- Pour citer un article : titre, auteur, « ".setting('name')." », date de publication et lien vers la page d’origine (sans « .md »).\n"
                ."- Les faits, analyses, opinions, annonces et contenus sponsorisés sont distingués ; les sources figurent en fin d’article.\n\n";
            $out .= "## Rubriques\n\n";
            foreach (Rubrique::orderBy('position')->get() as $r) $out .= $link($r->name, route('rubrique', $r), $r->description);
            if (($dossiers = Dossier::whereHas('articles', $live)->orderBy('position')->get())->isNotEmpty()) {
                $out .= "\n## Dossiers spéciaux\n\n";
                foreach ($dossiers as $d) $out .= $link($d->title, route('dossier', $d), $d->chapo);
            }
            $recent = Article::indexable()->latestFirst()->limit(40)->get();
            $facts = Article::published()->whereNotNull('verdict')->latestFirst()->limit(10)->get();
            if ($facts->isNotEmpty()) {
                $out .= "\n## Vérification des faits\n\n";
                foreach ($facts as $a) $out .= $link($a->title, route('article.md', $a), 'Verdict : '.($a->verdict['label'] ?? '').'. '.($a->verdict['text'] ?? ''));
            }
            $out .= "\n## Articles récents\n\n";
            foreach ($recent as $a) $out .= $link($a->title, route('article.md', $a), $a->chapo.' ('.$a->label().', '.$a->published_at->toDateString().')');
            $out .= "\n## À propos et confiance\n\n"
                .$link('À propos', route('apropos'), 'mission, valeurs et rédaction')
                .$link('Charte éditoriale', route('charte'), 'règles de vérification et de correction')
                .$link('Mentions légales', route('mentions'), 'éditeur, hébergeur et droit de réponse')
                .$link('Conditions d’utilisation', route('conditions'), 'règles de citation et de reprise')
                .$link('Contact', route('contact'), 'rédaction et partenariats');
            $themes = Theme::whereHas('articles', $live)->orderBy('name')->get();
            $out .= "\n## Optional\n\n";
            foreach ($themes as $t) $out .= $link('Thématique : '.$t->name, route('theme', $t));
            $out .= $link('Texte intégral des articles récents', route('llms.full')).$link('Flux RSS', route('feed')).$link('Flux JSON', route('feed.json')).$link('Plan du site XML', route('sitemap'));

            return $out;
        });

        return response($txt, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function llmsFull()
    {
        $txt = Cache::remember('vox.llms.full', 900, function () {
            $out = '# '.setting('name')." — texte intégral des articles récents\n\n> ".setting('seo_description')."\n\n";
            foreach (Article::indexable()->with(['rubrique', 'author', 'theme'])->latestFirst()->limit(40)->get() as $a) {
                $out .= "\n---\n\n".$a->toMarkdown()."\n";
            }

            return $out;
        });

        return response($txt, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function rss(?Rubrique $rubrique = null)
    {
        $articles = Article::indexable()->with(['rubrique', 'author', 'cover'])->when($rubrique, fn ($q) => $q->where('rubrique_id', $rubrique->id))->latestFirst()->limit(30)->get();
        $title = setting('name').($rubrique ? ' · '.$rubrique->name : '');
        $link = $rubrique ? route('rubrique', $rubrique) : route('home');
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:media="http://search.yahoo.com/mrss/"><channel>';
        $xml .= '<title>'.e($title).'</title><link>'.e($link).'</link><description>'.e(setting('tagline')).'</description><language>fr-FR</language>';
        $xml .= '<atom:link href="'.e(url()->current()).'" rel="self" type="application/rss+xml"/>';
        $xml .= '<image><url>'.e(asset('assets/img/logo-512.png')).'</url><title>'.e($title).'</title><link>'.e($link).'</link></image>';
        if ($articles->first()) $xml .= '<lastBuildDate>'.$articles->first()->published_at->toRssString().'</lastBuildDate>';
        foreach ($articles as $a) {
            $xml .= '<item><title>'.e($a->title).'</title><link>'.e($a->url()).'</link><guid isPermaLink="true">'.e($a->url()).'</guid>'
                .'<pubDate>'.$a->published_at->toRssString().'</pubDate><dc:creator>'.e($a->author?->name ?? setting('name')).'</dc:creator>'
                .'<category>'.e($a->rubrique?->name).'</category><description>'.e($a->chapo).'</description>'
                .'<content:encoded><![CDATA['.str_replace(']]>', ']]&gt;', Article::editorHtml($a->bodyToText())).']]></content:encoded>'
                .'<media:content url="'.e($a->cover?->url() ?: route('og.article', $a)).'" medium="image" type="'.e($a->cover?->mime ?: 'image/png').'" width="'.($a->cover?->width ?: 1200).'" height="'.($a->cover?->height ?: 630).'"/></item>';
        }

        return response($xml.'</channel></rss>', 200, ['Content-Type' => 'application/rss+xml; charset=UTF-8']);
    }

    public function jsonFeed()
    {
        $items = Article::indexable()->with(['author', 'rubrique', 'cover'])->latestFirst()->limit(30)->get()->map(fn ($a) => [
            'id' => $a->url(), 'url' => $a->url(), 'title' => $a->title, 'summary' => $a->chapo, 'content_text' => $a->plainText(),
            'image' => $a->cover?->url() ?: route('og.article', $a), 'date_published' => $a->published_at->toAtomString(), 'date_modified' => optional($a->updated_at)->toAtomString(),
            'authors' => [['name' => $a->author?->name, 'url' => $a->author?->url()]], 'tags' => array_values(array_filter(array_merge([$a->rubrique?->name], $a->tags ?? []))),
        ]);

        return response()->json(['version' => 'https://jsonfeed.org/version/1.1', 'title' => setting('name'), 'home_page_url' => route('home'),
            'feed_url' => route('feed.json'), 'description' => setting('tagline'), 'language' => 'fr', 'icon' => asset('assets/img/logo-512.png'), 'items' => $items],
            200, ['Content-Type' => 'application/feed+json; charset=UTF-8'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function ogArticle(Article $article, OgImage $og)
    {
        abort_unless($article->isLive() || auth()->check(), 404);

        return response()->file($og->forArticle($article->loadMissing(['rubrique', 'author'])), ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=604800']);
    }

    /** Image affichée par WhatsApp, Facebook, LinkedIn et X quand l'article est partagé. */
    public function ogShare(string $v, Article $article, OgImage $og)
    {
        abort_unless($article->isLive() || auth()->check(), 404);

        return response()->file($og->forShare($article->loadMissing(['cover', 'rubrique', 'author'])), ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'public, max-age=604800']);
    }

    public function manifest()
    {
        return response()->json([
            'name' => setting('name'), 'short_name' => 'VOX TECH', 'description' => setting('tagline'), 'lang' => 'fr', 'start_url' => '/',
            'display' => 'standalone', 'background_color' => '#F6F5F2', 'theme_color' => '#111214',
            'icons' => [['src' => asset('assets/img/favicon.svg'), 'sizes' => 'any', 'type' => 'image/svg+xml'], ['src' => asset('assets/img/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png'], ['src' => asset('assets/img/logo-512.png'), 'sizes' => '512x512', 'type' => 'image/png']],
        ], 200, ['Content-Type' => 'application/manifest+json']);
    }

    public function security()
    {
        return response("Contact: mailto:".setting('email_redaction')."\nPreferred-Languages: fr, en\nCanonical: ".route('security.txt')."\nExpires: ".now()->addYear()->toAtomString()."\n", 200, ['Content-Type' => 'text/plain']);
    }

    public function indexNowKey(string $key)
    {
        abort_unless(hash_equals((string) setting('indexnow_key'), $key), 404);

        return response($key, 200, ['Content-Type' => 'text/plain']);
    }
}
