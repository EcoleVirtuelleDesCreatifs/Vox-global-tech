<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\VoxMail;
use App\Models\ActivityLog;
use App\Models\Article;
use App\Models\Author;
use App\Models\Media;
use App\Models\NewsTopic;
use App\Models\Rubrique;
use App\Models\Theme;
use App\Models\User;
use App\Services\IndexNow;
use App\Services\MediaUploader;
use App\Services\Notifier;
use App\Services\SocialCard;
use App\Support\Language;
use App\Support\SiteCache;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ArticleController extends Controller
{
    public function index(Request $r)
    {
        $q = Article::with(['rubrique', 'author', 'cover'])
            ->when($r->query('q'), fn ($w, $s) => $w->where(fn ($x) => $x->where('title', 'like', "%$s%")->orWhereHas('author', fn ($a) => $a->where('name', 'like', "%$s%"))))
            ->when($r->query('rubrique'), fn ($w, $s) => $w->where('rubrique_id', $s))
            ->when($r->query('statut'), function ($w, $s) {
                return match ($s) {
                    'publié' => $w->published(),
                    'programmé' => $w->where('status', 'programmé')->where('published_at', '>', now()),
                    'noindex' => $w->published()->where('noindex', true),
                    default => $w->where('status', $s),
                };
            });
        $q = match ($r->query('tri')) {
            'views' => $q->orderByDesc('views'),
            'title' => $q->orderBy('title'),
            default => $q->orderByDesc('published_at')->orderByDesc('id'),
        };

        return view('admin.articles.index', [
            'articles' => $q->paginate(25)->withQueryString(),
            'rubriques' => Rubrique::orderBy('position')->get(),
            'total' => Article::count(),
        ]);
    }

    public function create()
    {
        $a = new Article(['type' => 'article', 'nature' => 'Fait', 'region' => 'Afrique', 'status' => 'brouillon', 'published_at' => now()->addHour()->startOfHour()]);
        $a->author_id = auth()->user()->author_id ?? Author::value('id');
        $a->rubrique_id = Rubrique::orderBy('position')->value('id');
        $a->title = mb_substr((string) request('titre', ''), 0, 200) ?: null;
        // Sujet retenu au Desk VOX : titre de travail, rubrique et sources sont préremplis
        if (request('sujet') && auth()->user()->canDo('edit-others') && $t = NewsTopic::find((int) request('sujet'))) {
            $a->title = Language::isEnglish($t->title) ? null : $t->title; // le site est en français
            $a->chapo = $t->edited ? $t->angle : null;
            $a->rubrique_id = $t->rubrique_id ?: $a->rubrique_id;
            $a->sources = array_map(fn ($s) => $s['name'].', « '.$s['title'].' », '.$s['url'], $t->sources);

            return $this->form($a, $t);
        }

        return $this->form($a);
    }

    public function edit(Article $article)
    {
        $this->authorizeEdit($article);

        return $this->form($article);
    }

    /** Visuel réseaux sociaux de l'article, au gabarit de sa rubrique (?dl=1 pour le télécharger). */
    public function social(Request $r, Article $article, string $format, SocialCard $cards)
    {
        $file = $cards->forArticle($article, $format);
        $name = Str::limit($article->slug ?: 'article-'.$article->id, 60, '').'-'.$format.'.jpg';

        return $r->boolean('dl')
            ? response()->download($file, $name, ['Content-Type' => 'image/jpeg'])
            : response()->file($file, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=60']);
    }

    protected function form(Article $a, ?NewsTopic $topic = null)
    {
        return view('admin.articles.form', [
            'seoIssues' => $a->exists ? app(\App\Services\SeoAudit::class)->issues($a) : null,
            'a' => $a, 'topic' => $topic, 'desk' => $a->exists && $a->topic?->written() ? $a->topic : null, 'rubriques' => Rubrique::orderBy('position')->get(), 'themes' => Theme::orderBy('name')->get(),
            'authors' => Author::orderBy('name')->get(), 'media' => Media::where('type', 'Image')->whereNotNull('path')->latest()->limit(60)->get(),
            'comments' => $a->exists ? $a->comments()->count() : 0,
        ]);
    }

    public function preview(Request $r)
    {
        $data = $r->validate(['text' => 'nullable|string|max:100000']);

        return response()->json(['html' => Article::renderText($data['text'] ?? ''), 'editor' => Article::editorHtml($data['text'] ?? '')]);
    }

    public function store(Request $r)
    {
        $a = new Article(['created_by' => $r->user()->id, 'views' => 0]);

        return $this->save($r, $a);
    }

    public function update(Request $r, Article $article)
    {
        $this->authorizeEdit($article);

        return $this->save($r, $article);
    }

    protected function save(Request $r, Article $a)
    {
        $data = $r->validate([
            'title' => 'required|string|max:200',
            'chapo' => 'required|string|max:600',
            'text' => 'required|string|min:20|max:100000',
            'slug' => ['nullable', 'string', 'max:90', 'regex:/^[a-z0-9-]*$/'],
            'seo_title' => 'nullable|string|max:70',
            'seo_description' => 'nullable|string|max:300',
            'sources_text' => 'nullable|string|max:3000',
            'type' => ['required', Rule::in(array_keys(Article::TYPES))],
            'nature' => ['nullable', Rule::in(Article::NATURES)],
            'rubrique_id' => 'required|exists:rubriques,id',
            'sub' => 'nullable|string|max:80',
            'theme_id' => 'nullable|exists:themes,id',
            'region' => ['nullable', Rule::in(Article::REGIONS)],
            'country' => 'nullable|string|max:80',
            'author_id' => 'nullable|exists:authors,id',
            'date' => 'required|date',
            'time' => 'nullable|date_format:H:i',
            'tags' => 'nullable|string|max:300',
            'is_featured' => 'nullable|boolean',
            'is_sponsored' => 'nullable|boolean',
            'indexable' => 'nullable|boolean',
            'event_date' => 'nullable|date_format:Y-m-d',
            'fiche' => 'nullable|array', 'startup' => 'nullable|array', 'verdict' => 'nullable|array',
            'cover_id' => 'nullable|exists:media,id',
            'cover_file' => 'nullable|image|max:6144',
            'remove_cover' => 'nullable|boolean',
        ], [
            'title.required' => 'Le titre est obligatoire.', 'chapo.required' => 'Le chapeau est obligatoire.',
            'text.required' => 'Le contenu est obligatoire.', 'text.min' => 'Le contenu est trop court.',
            'slug.regex' => 'L’adresse ne peut contenir que des minuscules, chiffres et tirets.', 'cover_file.image' => 'La couverture doit être une image.',
        ]);

        $user = $r->user();
        $now = $r->input('action') === 'publish_now'; // sans attendre la date prévue
        $publish = $now || $r->input('action') === 'publish';
        $unpublish = $r->input('action') === 'unpublish';
        if (! $user->canDo('publish')) {
            $publish = false;
            // Un article programmé aussi : changer sa date suffirait à le mettre en ligne
            abort_if($a->exists && $a->status !== 'brouillon', 403, 'Vous ne pouvez pas modifier un article publié ou programmé.');
        }
        $wasLive = $a->exists && $a->isLive();
        $topic = $a->exists ? $a->topic : null;
        if ($publish && ! $wasLive && Language::isEnglish($data['title'].' '.$data['chapo'].' '.$data['text'])) {
            throw ValidationException::withMessages(['text' => 'Cet article semble écrit en anglais. Le site paraît en français : traduisez-le avant de publier.']);
        }
        if ($publish && $topic?->needsReview() && $topic->inProgress()) {
            throw ValidationException::withMessages(['desk_ok' => 'Le contrôle des faits se termine. Enregistrez votre texte, puis publiez dès que le résultat s’affiche en haut de la page.']);
        }
        if ($publish && $topic?->needsReview() && ! $r->boolean('desk_ok')) {
            throw ValidationException::withMessages(['desk_ok' => 'Ce brouillon vient du Desk VOX : cochez la case de relecture, en haut de la page, avant de publier.']);
        }
        $when = Carbon::parse($data['date'].' '.($data['time'] ?? '08:00'));
        if ($now && $publish && $when->isFuture()) {
            $when = now();
        }

        $a->fill([
            'title' => trim($data['title']), 'chapo' => trim($data['chapo']), 'body' => Article::textToBody(Article::stripTracking($data['text'])),
            'type' => $data['type'], 'nature' => $data['nature'] ?? null, 'rubrique_id' => $data['rubrique_id'], 'sub' => ($data['sub'] ?? null) ?: null,
            'theme_id' => $data['theme_id'] ?? null, 'region' => $data['region'] ?? null, 'country' => $data['country'] ?? null,
            'author_id' => $data['author_id'] ?? null, 'published_at' => $when,
            'tags' => array_values(array_filter(array_map('trim', explode(',', (string) ($data['tags'] ?? ''))))),
            'sources' => array_values(array_filter(array_map('trim', preg_split('/\R/', Article::stripTracking((string) ($data['sources_text'] ?? '')))))) ?: null,
            'seo_title' => ($data['seo_title'] ?? null) ?: null, 'seo_description' => ($data['seo_description'] ?? null) ?: null,
            'is_featured' => $r->boolean('is_featured'), 'is_sponsored' => $r->boolean('is_sponsored'),
            'noindex' => ! $r->boolean('indexable', true), 'event_date' => array_key_exists('event_date', $data) ? ($data['event_date'] ?: null) : $a->event_date,
            'fiche' => $data['type'] === 'projet' ? array_filter($data['fiche'] ?? []) ?: null : null,
            'startup' => array_filter($data['startup'] ?? []) ?: null,
            'verdict' => $data['type'] === 'factcheck' && ! empty($data['verdict']['label']) ? ['label' => $data['verdict']['label'], 'text' => $data['verdict']['text'] ?? ''] : null,
        ]);
        $a->read_time = Article::estimateReadTime($a->chapo.' '.$a->plainText());
        $a->slug = ! empty($data['slug']) ? Article::uniqueSlug($data['slug'], $a->id) : ($a->slug ?: Article::uniqueSlug($a->title, $a->id));

        if ($r->hasFile('cover_file')) {
            $a->cover_id = app(MediaUploader::class)->store($r->file('cover_file'), $user, $a->title)->id;
        } elseif ($r->boolean('remove_cover')) {
            $a->cover_id = null;
        } elseif (! empty($data['cover_id'])) {
            $a->cover_id = $data['cover_id'];
        }

        if ($publish) {
            $a->status = $when->isFuture() ? 'programmé' : 'publié';
        } elseif ($unpublish) {
            $a->status = 'brouillon';
        } elseif (! $a->exists) {
            $a->status = 'brouillon';
        }
        $a->save();
        if ($a->wasRecentlyCreated && $r->filled('sujet') && $user->canDo('edit-others')) {
            NewsTopic::whereKey((int) $r->input('sujet'))->update(['article_id' => $a->id, 'status' => 'retenu']);
        }
        if ($publish && $topic?->needsReview()) {
            $topic->update(['reviewed_by' => $user->id, 'reviewed_at' => now(), 'final_text' => $a->bodyToText()]);
        }
        self::quietly(fn () => SiteCache::flush());

        $verb = $a->wasRecentlyCreated ? 'a créé' : 'a modifié';
        if ($publish) $verb = $a->status === 'programmé' ? 'a programmé' : 'a publié';
        if ($unpublish) $verb = 'a repassé en brouillon';
        self::quietly(fn () => ActivityLog::record($verb.' « '.$a->title.' »'.($a->status === 'programmé' ? ' pour le '.$a->published_at->format('d/m/Y à H:i') : '')));

        if ($a->isLive() && ! $wasLive) {
            self::quietly(fn () => self::afterPublish($a));
        } elseif ($a->isLive()) {
            app(IndexNow::class)->submit([$a->url()]);
        }

        $msg = match (true) {
            $publish && $a->status === 'programmé' => 'Article programmé : il paraîtra seul le '.$a->published_at->format('d/m/Y à H:i').'. Pour ne pas attendre, cliquez sur « Publier maintenant ».',
            $publish => 'Article publié et notifié aux moteurs de recherche.',
            $unpublish => 'Article repassé en brouillon.',
            default => 'Article enregistré.',
        };

        return redirect()->route('admin.articles.edit', $a->id)->with('ok', $msg);
    }

    /** L'article est déjà enregistré : un journal ou une notification en panne ne doit pas afficher d'erreur. */
    protected static function quietly(callable $step): void
    {
        try {
            $step();
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Actions à la mise en ligne : IndexNow + e-mail à l'auteur. */
    public static function afterPublish(Article $a): void
    {
        self::quietly(fn () => app(\App\Services\OgImage::class)->forShare($a->loadMissing(['cover', 'rubrique', 'author']))); // image de partage prête avant le premier partage
        if (! $a->noindex) app(IndexNow::class)->submit([$a->url(), route('home'), route('sitemap.part', 'news')]);
        $authorUser = User::where('author_id', $a->author_id)->where('active', true)->first();
        if ($authorUser && $authorUser->id !== auth()->id()) {
            Notifier::send($authorUser->email, new VoxMail('Votre article est en ligne : '.$a->title, 'Votre article est publié 🎉', [
                'Bonjour '.e($authorUser->name).',', '« **'.e($a->title).'** » est désormais en ligne sur '.setting('name').'.', 'Pensez à le partager sur vos réseaux !'],
                ['label' => 'Voir l’article', 'url' => $a->url()]));
        }
    }

    public function toggle(Article $article)
    {
        $this->authorizeEdit($article);
        $live = $article->isLive();
        if (! $live && $article->status !== 'programmé' && $article->topic?->needsReview()) {
            return redirect()->route('admin.articles.edit', $article->id)->with('err', 'Ce brouillon vient du Desk VOX : relisez-le avant de le publier.');
        }
        if ($article->status === 'programmé' && ! $live) {
            $article->update(['status' => 'brouillon']);
        } else {
            $article->update(['status' => $live ? 'brouillon' : 'publié', 'published_at' => $live ? $article->published_at : ($article->published_at?->isFuture() ? now() : $article->published_at ?? now())]);
        }
        SiteCache::flush();
        self::quietly(fn () => ActivityLog::record(($article->isLive() ? 'a publié' : 'a repassé en brouillon').' « '.$article->title.' »'));
        if ($article->isLive() && ! $live) self::quietly(fn () => self::afterPublish($article));

        return back()->with('ok', $article->isLive() ? 'Article publié.' : 'Article repassé en brouillon.');
    }

    public function bulk(Request $r)
    {
        $data = $r->validate(['ids' => 'required|array', 'ids.*' => 'integer', 'do' => 'required|in:publish,unpublish,delete,feature,unfeature']);
        $user = $r->user();
        $need = ['publish' => 'publish', 'unpublish' => 'publish', 'delete' => 'edit-others', 'feature' => 'edit-others', 'unfeature' => 'edit-others'][$data['do']];
        abort_unless($user->canDo($need), 403);
        $items = Article::with('topic')->whereIn('id', $data['ids'])->get();
        if (! $user->canDo('edit-others')) { // un journaliste n'agit que sur ses propres articles
            $items = $items->filter(fn ($a) => $this->isOwn($a))->values();
        }
        if ($items->isEmpty()) {
            return back()->with('err', 'Aucun article modifié : vous ne pouvez agir que sur vos propres articles.');
        }
        if ($data['do'] === 'publish' && $items->contains(fn ($a) => $a->topic?->needsReview())) {
            return back()->with('err', 'Aucun article publié : la sélection contient un brouillon du Desk VOX à relire. Ouvrez-le pour valider la relecture.');
        }
        foreach ($items as $a) {
            match ($data['do']) {
                'publish' => tap($a)->update(['status' => 'publié', 'published_at' => $a->published_at?->isFuture() ? now() : ($a->published_at ?? now())]),
                'unpublish' => $a->update(['status' => 'brouillon']),
                'feature' => $a->update(['is_featured' => true]),
                'unfeature' => $a->update(['is_featured' => false]),
                'delete' => $a->delete(),
            };
        }
        SiteCache::flush();
        $label = ['publish' => 'publié(s)', 'unpublish' => 'repassé(s) en brouillon', 'delete' => 'supprimé(s)', 'feature' => 'mis à la une', 'unfeature' => 'retiré(s) de la une'][$data['do']];
        self::quietly(fn () => ActivityLog::record('a '.$label.' '.$items->count().' article(s)'));
        if ($data['do'] === 'publish') app(IndexNow::class)->submit($items->where('noindex', false)->map->url()->values()->all());

        return back()->with('ok', $items->count().' article(s) '.$label.'.');
    }

    public function destroy(Article $article)
    {
        abort_unless(auth()->user()->canDo('edit-others') || $this->isOwn($article), 403);
        abort_if($article->status !== 'brouillon' && ! auth()->user()->canDo('publish'), 403, 'Vous ne pouvez pas supprimer un article publié ou programmé.');
        $title = $article->title;
        $article->delete();
        SiteCache::flush();
        self::quietly(fn () => ActivityLog::record('a supprimé « '.$title.' »'));

        return redirect()->route('admin.articles')->with('ok', 'Article supprimé.');
    }

    public function calendar(Request $r)
    {
        $month = $r->query('mois') && preg_match('/^\d{4}-\d{2}$/', $r->query('mois')) ? Carbon::createFromFormat('Y-m-d', $r->query('mois').'-01') : now()->startOfMonth();
        $month = $month->startOfMonth();
        $start = $month->copy()->startOfWeek(Carbon::MONDAY);
        $items = Article::whereBetween('published_at', [$start, $start->copy()->addDays(42)])->orderBy('published_at')->get()->groupBy(fn ($a) => $a->published_at->toDateString());
        $days = [];
        for ($i = 0; $i < 42; $i++) {
            $d = $start->copy()->addDays($i);
            $days[] = ['d' => $d, 'out' => $d->month !== $month->month, 'today' => $d->isToday(), 'items' => $items->get($d->toDateString(), collect())];
        }

        return view('admin.articles.calendar', compact('month', 'days'));
    }

    protected function isOwn(Article $a): bool
    {
        $u = auth()->user();

        return $a->created_by === $u->id || ($u->author_id && $a->author_id === $u->author_id);
    }

    protected function authorizeEdit(Article $a): void
    {
        abort_unless(auth()->user()->canDo('edit-others') || $this->isOwn($a), 403, 'Vous ne pouvez modifier que vos propres articles.');
    }
}
