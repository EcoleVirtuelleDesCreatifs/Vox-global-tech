<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Article;
use App\Services\IndexNow;
use App\Services\SeoAudit;
use App\Support\Countries;
use App\Support\SiteCache;
use Illuminate\Http\Request;

/** Référencement : ce qu'il reste à améliorer, article par article. */
class SeoController extends Controller
{
    public function index(SeoAudit $audit)
    {
        $live = Article::indexable()->with(['cover', 'rubrique'])->latestFirst()->limit(400)->get();
        $rows = $live->map(fn ($a) => ['a' => $a, 'issues' => $i = $audit->issues($a), 'w' => array_sum(array_column($i, 0))])->sortByDesc('w')->values();

        return view('admin.seo', [
            'rows' => $rows->where('w', '>', 0)->take(60), 'total' => $live->count(), 'good' => $rows->filter(fn ($r) => ! collect($r['issues'])->contains(fn ($i) => $i[0] >= 2))->count(),
            'short' => $live->filter(fn ($a) => $a->wordCount() < SeoAudit::SHORT)->count(), 'pairs' => $audit->duplicates($live), 'countries' => count(Countries::indexable()),
            'hidden' => Article::published()->where('noindex', true)->count(),
        ]);
    }

    /** Garde un seul des deux articles : l'autre redevient un brouillon et son adresse renvoie vers le premier. */
    public function merge(Request $r, IndexNow $indexNow)
    {
        $d = $r->validate(['garder' => 'required|integer|exists:articles,id', 'retirer' => 'required|integer|different:garder|exists:articles,id']);
        $keep = Article::published()->findOrFail($d['garder']);
        $drop = Article::published()->findOrFail($d['retirer']);
        $old = $drop->url();
        $drop->update(['status' => 'brouillon', 'is_featured' => false]);
        Article::redirect($drop->slug, $keep->id);
        SiteCache::flush();
        ActivityLog::record('a redirigé le doublon « '.$drop->title.' » vers l’article conservé');
        $indexNow->submit([$old, $keep->url()]);

        return back()->with('ok', 'Doublon retiré : son adresse renvoie maintenant vers l’article conservé.');
    }
}
