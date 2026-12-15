<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Support\Seo;
use Illuminate\Http\Request;

class ArticleController extends Controller
{
    public function show(Request $request, string $slug, Seo $seo)
    {
        $article = Article::with(['rubrique', 'author', 'theme', 'cover'])->where('slug', $slug)->firstOrFail();
        $preview = ! $article->isLive();
        if ($preview && (! $request->user()?->active || ! $request->user()->canDo('draft'))) {
            abort(404);
        }
        $request->attributes->set('vox.article', $preview ? null : $article);

        $seo->article($article);
        if ($preview) {
            $seo->noindex();
        }
        $crumbs = [['Accueil', route('home')]];
        if ($article->rubrique) {
            $crumbs[] = [$article->rubrique->name, route('rubrique', $article->rubrique)];
        }
        $crumbs[] = [$article->title, $article->url()];
        $seo->crumbs($crumbs);

        $comments = setting('comments_on')
            ? $article->comments()->approved()->whereNull('parent_id')->with(['replies' => fn ($q) => $q->approved()->oldest()])->oldest()->get()
            : collect();

        $others = fn () => Article::published()->with(['rubrique', 'author', 'theme', 'cover'])->where('id', '!=', $article->id);
        $next = $others()->where('rubrique_id', $article->rubrique_id)->where('published_at', '<=', $article->published_at ?? now())->latestFirst()->first()
            ?? $others()->latestFirst()->first();
        // Même thématique et même rubrique d'abord, puis l'une ou l'autre
        $related = $others()->when($next, fn ($q) => $q->where('id', '!=', $next->id))
            ->where(fn ($q) => $q->where('rubrique_id', $article->rubrique_id)->when($article->theme_id, fn ($w, $t) => $w->orWhere('theme_id', $t)))
            ->orderByRaw('(CASE WHEN theme_id = ? THEN 2 ELSE 0 END) + (CASE WHEN rubrique_id = ? THEN 1 ELSE 0 END) DESC', [$article->theme_id, $article->rubrique_id])
            ->latestFirst()->limit(3)->get();

        // Les quatre articles qui précèdent dans la rubrique (en boucle) : chacun reçoit ainsi plusieurs liens internes
        $ring = fn () => Article::published()->select(['id', 'slug', 'title'])->where('rubrique_id', $article->rubrique_id)->where('id', '!=', $article->id)->orderByDesc('id');
        $more = $ring()->where('id', '<', $article->id)->limit(4)->get();
        if ($more->count() < 4) {
            $more = $more->concat($ring()->where('id', '>', $article->id)->limit(4 - $more->count())->get());
        }

        return view('site.article', compact('article', 'comments', 'related', 'next', 'preview', 'more'));
    }

    /** Version Markdown de l'article (pour les assistants IA et agents). */
    public function markdown(Article $article)
    {
        abort_unless($article->isLive(), 404);

        return response($article->toMarkdown(), 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Link' => '<'.$article->url().'>; rel="canonical"',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
