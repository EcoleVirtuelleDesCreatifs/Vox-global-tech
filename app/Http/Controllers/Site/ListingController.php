<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\Author;
use App\Models\Dossier;
use App\Models\Opportunity;
use App\Models\Publication;
use App\Models\Rubrique;
use App\Models\Theme;
use App\Services\Analytics;
use App\Support\Countries;
use App\Support\Seo;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ListingController extends Controller
{
    /** Titres de rubrique pour Google : le sujet et le continent, au-delà du seul nom de la rubrique. */
    private const TITLES = [
        'talents' => 'Talents Tech africains : portraits et parcours', 'innovations' => 'Innovations technologiques en Afrique',
        'actualites' => 'Actualités Tech en Afrique : IA, télécoms, cybersécurité', 'startups' => 'Startups en Afrique : financements et fintech',
        'decryptages' => 'Décryptages Tech : analyses et fact-checks', 'campus' => 'Formations et emplois Tech en Afrique',
    ];

    public function countries(Seo $seo)
    {
        $seo->title('La tech africaine, pays par pays')->description('Startups, talents, innovations et politiques numériques : l’actualité tech de chaque pays d’Afrique couvert par '.setting('name').'.');
        $seo->canonical = route('pays.index');
        $seo->crumbs([['Accueil', route('home')], ['La tech par pays', route('pays.index')]]);

        return view('site.countries', ['countries' => Countries::covered()]);
    }

    public function country(string $pays, Seo $seo)
    {
        abort_unless(isset(Countries::covered()[$pays]), 404);
        $articles = Countries::articles($pays)->with(['rubrique', 'author', 'theme', 'cover'])->bestFirst()->paginate(12);
        abort_if($articles->currentPage() > max(1, $articles->lastPage()), 404);
        $in = Countries::in($pays);
        $subjects = Countries::articles($pays)->whereNotNull('theme_id')->with('theme')->get(['id', 'theme_id'])->countBy(fn ($a) => mb_strtolower((string) $a->theme?->name))->sortDesc()->keys()->filter()->take(3)->all();
        $intro = 'Startups, talents, innovations et politiques numériques '.$in.' : les articles de la rédaction, sourcés et classés par date.'.($subjects ? ' Sujets les plus traités : '.implode(', ', $subjects).'.' : '');
        $page = $articles->currentPage() > 1 ? 'Page '.$articles->currentPage().' · ' : '';
        $seo->title($page.'Tech '.$in.' : startups, innovations, actualités')->description($page.$intro);
        $seo->canonical = Countries::url($pays).($articles->currentPage() > 1 ? '?page='.$articles->currentPage() : '');
        if (! isset(Countries::indexable()[$pays])) {
            $seo->noindex();
        }
        $seo->crumbs([['Accueil', route('home')], ['La tech par pays', route('pays.index')], [Countries::name($pays), Countries::url($pays)]]);
        $seo->add($this->itemList($articles->getCollection(), 'La tech '.$in));

        return view('site.country', ['name' => Countries::name($pays), 'in' => $in, 'intro' => $intro, 'articles' => $articles,
            'others' => array_slice(array_diff(array_keys(Countries::indexable()), [$pays]), 0, 8)]);
    }

    public function rubrique(Request $r, Rubrique $rubrique, Seo $seo, ?string $sousRubrique = null)
    {
        // Ancienne adresse ?sous=Femmes dans la Tech → /rubrique/talents/femmes-dans-la-tech
        if ($old = trim((string) $r->query('sous', ''))) {
            $known = $rubrique->subFromSlug(Str::slug($old));
            $rest = http_build_query($r->except('sous'));

            return redirect()->to(($known ? $rubrique->subUrl($known) : $rubrique->url()).($rest ? '?'.$rest : ''), 301);
        }
        $sub = $sousRubrique ? $rubrique->subFromSlug($sousRubrique) : '';
        abort_if($sub === null, 404);
        $themeSlug = (string) $r->query('theme', '');
        $sort = $r->query('tri') === 'populaires' ? 'populaires' : 'recents';

        $q = Article::published()->with(['rubrique', 'author', 'theme', 'cover'])->where('rubrique_id', $rubrique->id)
            ->when($sub, fn ($q) => $q->where('sub', $sub))
            ->when($themeSlug, fn ($q) => $q->whereHas('theme', fn ($t) => $t->where('slug', $themeSlug)));
        $q = $sort === 'populaires' ? $q->orderByDesc('views') : $q->latestFirst();
        $articles = $q->paginate((int) setting('per_page', 6) + 1)->withQueryString();
        abort_if($articles->currentPage() > max(1, $articles->lastPage()), 404);

        $subCounts = Article::published()->where('rubrique_id', $rubrique->id)->selectRaw('sub, COUNT(*) as n')->groupBy('sub')->pluck('n', 'sub');
        $opps = $rubrique->slug === 'campus'
            ? Opportunity::when($r->query('opportunite'), fn ($q, $t) => $q->where('type', $t))->orderBy('deadline')->get()
            : collect();

        $title = $sub ? $rubrique->name.' · '.$sub : (self::TITLES[$rubrique->slug] ?? $rubrique->name);
        $page = $articles->currentPage() > 1 ? 'Page '.$articles->currentPage().' · ' : '';
        $seo->title($page.$title)->description($page.($sub ? $sub.' : ' : '').($rubrique->description ?: $rubrique->promise));
        $seo->canonical = ($sub ? $rubrique->subUrl($sub) : $rubrique->url()).($articles->currentPage() > 1 ? '?page='.$articles->currentPage() : '');
        if ($themeSlug || $sort !== 'recents' || ($sub && ! Article::indexable()->where('rubrique_id', $rubrique->id)->where('sub', $sub)->exists())) {
            $seo->robots = 'noindex, follow';
        }
        $seo->rss = route('feed.rubrique', $rubrique);
        $seo->crumbs([['Accueil', route('home')], [$rubrique->name, route('rubrique', $rubrique)], ...($sub ? [[$sub, $rubrique->subUrl($sub)]] : [])]);
        $seo->add($this->itemList($articles->getCollection(), $rubrique->name));

        return view('site.listing', [
            'mode' => 'rubrique', 'rub' => $rubrique, 'theme' => null, 'articles' => $articles, 'sub' => $sub,
            'filter' => $themeSlug, 'sort' => $sort, 'subCounts' => $subCounts, 'opps' => $opps, 'themes' => Theme::whereHas('articles', fn ($q) => $q->published()->where('rubrique_id', $rubrique->id))->orderBy('name')->get(),
            'rubriques' => collect(), 'oppType' => (string) $r->query('opportunite', ''),
        ]);
    }

    public function theme(Request $r, Theme $theme, Seo $seo)
    {
        $rubSlug = (string) $r->query('rubrique', '');
        $sort = $r->query('tri') === 'populaires' ? 'populaires' : 'recents';
        $q = Article::published()->with(['rubrique', 'author', 'theme', 'cover'])->where('theme_id', $theme->id)
            ->when($rubSlug, fn ($q) => $q->whereHas('rubrique', fn ($t) => $t->where('slug', $rubSlug)));
        $q = $sort === 'populaires' ? $q->orderByDesc('views') : $q->latestFirst();
        $articles = $q->paginate((int) setting('per_page', 6) + 1)->withQueryString();
        abort_if($articles->currentPage() > max(1, $articles->lastPage()), 404);

        $page = $articles->currentPage() > 1 ? 'Page '.$articles->currentPage().' · ' : '';
        $seo->title($page.$theme->name.' : talents, innovations et actualités')->description($page.'Tous les contenus de '.setting('name').' sur la thématique '.$theme->name.' : portraits, innovations documentées, startups et décryptages.');
        $seo->canonical = route('theme', [$theme, 'page' => $articles->currentPage() > 1 ? $articles->currentPage() : null]);
        if ($rubSlug || $sort !== 'recents' || ! Article::indexable()->where('theme_id', $theme->id)->exists()) {
            $seo->robots = 'noindex, follow';
        }
        $seo->crumbs([['Accueil', route('home')], ['Thématiques', null], [$theme->name, route('theme', $theme)]]);
        $seo->add($this->itemList($articles->getCollection(), $theme->name));

        return view('site.listing', [
            'mode' => 'theme', 'rub' => null, 'theme' => $theme, 'articles' => $articles, 'sub' => '', 'filter' => $rubSlug, 'sort' => $sort,
            'subCounts' => collect(), 'opps' => collect(), 'themes' => collect(), 'rubriques' => Rubrique::whereHas('articles', fn ($q) => $q->published()->where('theme_id', $theme->id))->orderBy('position')->get(), 'oppType' => '',
        ]);
    }

    public function author(Author $author, Seo $seo)
    {
        $articles = $author->articles()->published()->with(['rubrique', 'author', 'theme', 'cover'])->latestFirst()->paginate(12);
        abort_if($articles->currentPage() > max(1, $articles->lastPage()), 404);
        $page = $articles->currentPage() > 1 ? 'Page '.$articles->currentPage().' · ' : '';
        $seo->title($page.$author->name.', '.mb_strtolower((string) $author->role))->description($page.$author->bio);
        $seo->canonical = route('auteur', [$author, 'page' => $articles->currentPage() > 1 ? $articles->currentPage() : null]);
        if ($articles->total() === 0) {
            $seo->noindex();
        }
        $seo->crumbs([['Accueil', route('home')], ['À propos', route('apropos')], [$author->name, route('auteur', $author)]]);
        $seo->add(['@type' => 'ProfilePage', '@id' => route('auteur', $author).'#profile', 'url' => route('auteur', $author), 'mainEntity' => $seo->person($author)]);

        return view('site.author', compact('author', 'articles'));
    }

    public function dossiers(Seo $seo)
    {
        $live = fn ($q) => $q->published();
        $dossiers = Dossier::whereHas('articles', $live)->with(['articles' => fn ($q) => $q->published()->with('cover')])->orderBy('position')->get();
        $themes = Theme::whereHas('articles', $live)->withCount(['articles' => $live])->orderByDesc('articles_count')->get();
        $seo->title('Dossiers spéciaux : enquêtes et grandes thématiques')->description('Pour comprendre en profondeur les sujets qui transforment la technologie et la société : IA, startups, innovation frugale, femmes dans la Tech…');
        $seo->canonical = route('dossiers');
        $seo->crumbs([['Accueil', route('home')], ['Dossiers spéciaux', route('dossiers')]]);

        $seo->add(['@type' => 'ItemList', 'name' => 'Dossiers spéciaux', 'itemListElement' => $dossiers->values()->map(fn ($d, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'url' => $d->url(), 'name' => $d->title])->all()]);

        return view('site.dossiers', compact('dossiers', 'themes'));
    }

    public function dossier(Dossier $dossier, Seo $seo)
    {
        $articles = $dossier->articles()->published()->with(['rubrique', 'author', 'theme', 'cover'])->get();
        $seo->title('Dossier : '.$dossier->title)->description($dossier->chapo);
        $seo->canonical = route('dossier', $dossier);
        $seo->crumbs([['Accueil', route('home')], ['Dossiers spéciaux', route('dossiers')], [$dossier->title, route('dossier', $dossier)]]);
        $seo->add($this->itemList($articles, $dossier->title));

        return view('site.dossier', compact('dossier', 'articles'));
    }

    public function search(Request $r, Seo $seo, Analytics $analytics)
    {
        $q = trim((string) $r->query('q', ''));
        $type = (string) $r->query('type', '');
        $articles = collect();
        $pubs = collect();
        if (mb_strlen($q) >= 2) {
            $articles = $this->searchQuery($q)->when(array_key_exists($type, Article::TYPES), fn ($x) => $x->where('type', $type))->limit(40)->get();
            $like = '%'.$q.'%';
            $pubs = ! self::terms($q) ? $pubs : Publication::with('cover')->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('subtitle', 'like', $like)->orWhere('description', 'like', $like))->get();
            if (! $r->user() && ! $r->attributes->get('vox.bot')) {
                $analytics->logSearch($q, $articles->count() + $pubs->count());
            }
        }
        $seo->title($q ? 'Recherche : '.$q : 'Recherche')->description('Rechercher un talent, une startup, une innovation ou un pays dans '.setting('name').'.')->noindex();
        $seo->canonical = route('recherche');

        return view('site.search', compact('q', 'type', 'articles', 'pubs'));
    }

    public function quickSearch(Request $r)
    {
        $q = trim((string) $r->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['results' => []]);
        }
        $items = $this->searchQuery($q)->limit(6)->get()->map(fn (Article $a) => [
            'title' => $a->title, 'url' => $a->url(), 'type' => $a->label().' · '.($a->rubrique?->name ?? ''),
            'meta' => trim(($a->country ? $a->country.' · ' : '').fr_date($a->published_at)),
        ]);

        return response()->json(['results' => $items, 'all' => route('recherche', ['q' => $q])]);
    }

    /** Mots utiles d'une recherche, sans les jokers de la base de données. @return string[] */
    private static function terms(string $q): array
    {
        return array_values(array_filter(preg_split('/[\s%_\\\\]+/u', Str::lower($q)) ?: [], fn ($t) => mb_strlen($t) >= 2));
    }

    /** Recherche plein texte insensible aux accents (titre, chapo, mots-clés, pays, auteur, rubrique, thématique). */
    protected function searchQuery(string $q)
    {
        $terms = self::terms($q);

        return Article::published()->with(['rubrique', 'author', 'theme', 'cover'])
            ->when(! $terms, fn ($w) => $w->whereRaw('1 = 0')) // rien à chercher : aucun résultat, et non tout le site
            ->where(function ($w) use ($terms) {
                foreach ($terms as $t) {
                    $like = '%'.$t.'%';
                    $ascii = '%'.Str::ascii($t).'%';
                    $w->where(fn ($x) => $x->where('title', 'like', $like)->orWhere('chapo', 'like', $like)->orWhere('tags', 'like', $like)
                        ->orWhere('country', 'like', $like)->orWhere('title', 'like', $ascii)->orWhere('chapo', 'like', $ascii)->orWhere('body', 'like', $like)
                        ->orWhereHas('author', fn ($a) => $a->where('name', 'like', $like))
                        ->orWhereHas('rubrique', fn ($a) => $a->where('name', 'like', $like))
                        ->orWhereHas('theme', fn ($a) => $a->where('name', 'like', $like)->orWhere('slug', 'like', $ascii)));
                }
            })
            ->orderByRaw('CASE WHEN title LIKE ? THEN 0 ELSE 1 END', ['%'.$q.'%'])->latestFirst();
    }

    protected function itemList($articles, string $name): array
    {
        return ['@type' => 'ItemList', 'name' => $name, 'itemListElement' => $articles->values()->map(fn ($a, $i) => [
            '@type' => 'ListItem', 'position' => $i + 1, 'url' => $a->url(), 'name' => $a->title,
        ])->all()];
    }
}
