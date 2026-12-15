<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\Dossier;
use App\Models\Opportunity;
use App\Models\Rubrique;
use App\Support\Seo;
use Illuminate\Support\Facades\Cache;

class HomeController extends Controller
{
    public function index(Seo $seo)
    {
        $seo->title(setting('seo_title'), false)->description(setting('seo_description'));
        $seo->canonical = route('home');
        $seo->rss = route('feed');

        $data = Cache::remember('vox.home', 300, function () {
            $rubs = Rubrique::with(['articles' => fn ($q) => $q->published()->with(['rubrique', 'author', 'theme', 'cover'])->bestFirst()->limit(12)])->orderBy('position')->get()->keyBy('slug');
            $featured = Article::published()->with(['rubrique', 'author', 'theme', 'cover'])->where('is_featured', true)->latestFirst()->limit(5)->get();
            $factchecks = Article::published()->with(['rubrique', 'author', 'theme', 'cover'])->whereNotNull('verdict')->latestFirst()->limit(1)->get();
            $pub = $rubs->flatMap(fn ($r) => $r->articles)->concat($featured)->concat($factchecks)->unique('id')->sortBy([['noindex', 'asc'], ['published_at', 'desc'], ['id', 'desc']])->values();
            $hero = $pub->where('is_featured', true)->concat($pub->where('is_featured', false))->take(5)->values();
            $heroIds = $hero->pluck('id');
            $by = $pub->groupBy(fn ($a) => $a->rubrique?->slug);
            // Chaque article n'apparaît qu'une fois : on prend d'abord ceux qui ne sont pas encore affichés.
            $used = $heroIds->all();
            $take = function ($list, int $n) use (&$used) {
                [$seen, $new] = $list->partition(fn ($a) => in_array($a->id, $used, true));
                $out = $new->concat($seen)->take($n)->values();
                $used = array_merge($used, $out->pluck('id')->all());

                return $out;
            };
            // Dernières publications : au plus deux par rubrique, pour montrer la diversité du média.
            $fresh = $pub->reject(fn ($a) => $heroIds->contains($a->id));
            $mixed = $fresh->groupBy('rubrique_id')->flatMap(fn ($g) => $g->take(2))->sortBy([['noindex', 'asc'], ['published_at', 'desc'], ['id', 'desc']]);
            $latest = $take($mixed->concat($fresh)->unique('id')->values(), 6);
            $flash = $take($by->get('actualites', collect()), 8);
            $talents = $take($by->get('talents', collect()), 4);
            $spot = $by->get('talents', collect())->first(fn ($a) => ! in_array($a->id, $used, true) && $a->quote());
            $innovations = $take($by->get('innovations', collect()), 8);
            $startups = $take($by->get('startups', collect()), 4);
            $decr = $by->get('decryptages', collect());
            $fc = $decr->first(fn ($a) => $a->verdict && ! in_array($a->id, $used, true));
            $feature = $take($decr->reject(fn ($a) => $a->is($fc) || in_array($a->nature, ['Fact-check', 'Opinion'], true)), 1)->first();
            $others = $take($decr->reject(fn ($a) => $a->is($feature) || $a->is($fc)), $fc ? 2 : 3);
            $campus = $take($by->get('campus', collect()), 3);

            return [
                'hero' => $hero,
                'flash' => $flash->isNotEmpty() ? $flash : $pub->take(8),
                'latest' => $latest,
                'talents' => $talents,
                'innovations' => $innovations,
                'startups' => $startups,
                'campus' => $campus,
                'spotlight' => $spot,
                'decryptFeature' => $feature,
                'factcheck' => $fc,
                'decryptOthers' => $others,
                'opportunities' => Opportunity::where(fn ($q) => $q->whereNull('deadline')->orWhereDate('deadline', '>=', now()))->orderBy('deadline')->limit(4)->get(),
                'dossiers' => Dossier::whereHas('articles', fn ($q) => $q->published())->with(['articles' => fn ($q) => $q->published()->with('cover')])->orderBy('position')->limit(2)->get(),
                'rubs' => $rubs,
            ];
        });

        return view('site.home', $data);
    }
}
