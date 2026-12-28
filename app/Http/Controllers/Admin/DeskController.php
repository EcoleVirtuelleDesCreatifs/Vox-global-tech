<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\AiUsage;
use App\Models\Author;
use App\Models\NewsItem;
use App\Models\NewsSource;
use App\Models\NewsTopic;
use App\Models\Rubrique;
use App\Services\Desk\Ai;
use App\Services\Desk\FeedReader;
use App\Services\Desk\NewsDesk;
use App\Services\Desk\Writer;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Desk VOX : sujets du jour, sujets retenus, sources et réglages. */
class DeskController extends Controller
{
    public const TABS = ['sujets' => 'Sujets du jour', 'retenus' => 'Brouillons', 'sources' => 'Sources', 'reglages' => 'Réglages'];

    public function index(Request $r, NewsDesk $desk, Ai $ai)
    {
        $tabs = $r->user()->canDo('settings') ? self::TABS : array_diff_key(self::TABS, ['reglages' => 1]);
        $tab = array_key_exists((string) $r->query('onglet'), $tabs) ? $r->query('onglet') : 'sujets';

        return view('admin.desk', [
            'tab' => $tab, 'tabs' => $tabs, 'ready' => $ai->ready(), 'state' => Cache::get('vox.desk.state'), 'running' => Cache::has('vox.desk.run'), 'cron' => $this->cron(),
            'topics' => $desk->today(), 'theme' => NewsDesk::theme(),
            'kept' => NewsTopic::with(['rubrique:id,name', 'article:id,title,rubrique_id,status,published_at', 'article.rubrique:id,name'])
                ->select(['id', 'title', 'angle', 'rubrique_id', 'status', 'article_id', 'draft_state', 'draft_error', 'checks', 'reviewed_at', 'updated_at'])
                ->where('status', 'retenu')->whereDoesntHave('article', fn ($q) => $q->published()) // un article en ligne n'est plus un brouillon
                ->orderByRaw('reviewed_at is not null')->latest('updated_at')->limit(60)->get(),
            'sources' => NewsSource::withCount(['items' => fn ($q) => $q->where('published_at', '>=', now()->subDay())])->orderBy('zone')->orderBy('name')->get(),
            'read' => NewsItem::where('created_at', '>=', now()->subDay())->count(), 'cost' => AiUsage::monthCost(), 'rubriques' => Rubrique::orderBy('position')->get(['id', 'name']),
            'authors' => $tab === 'reglages' ? Author::orderBy('name')->get() : collect(), 'keyHint' => $tab === 'reglages' && ($k = Ai::key()) ? '…'.substr($k, -4) : null,
            'learnable' => NewsTopic::whereNotNull('final_text')->whereColumn('final_text', '!=', 'draft_text')->count(),
        ]);
    }

    /** Lance la veille : par le cron dans la minute, sinon juste après l'affichage de la page. */
    public function refresh()
    {
        Cache::put('vox.desk.run', 1, now()->addMinutes(6));
        $this->background('vox:sujets');

        return redirect()->route('admin.desk');
    }

    private function cron(): bool
    {
        $hb = Cache::get('vox.scheduler.heartbeat');

        return $hb && now()->diffInMinutes($hb, true) < 4;
    }

    /** Démarre aussitôt, une fois la page envoyée. Le cron reprend le travail si le serveur l'interrompt. */
    private function background(string $command, array $args = []): void
    {
        // Sans cette fonction, le navigateur attendrait la fin du travail : on laisse alors faire le cron
        $detached = function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request');
        if ($detached || ! $this->cron()) {
            dispatch(function () use ($command, $args) {
                @set_time_limit(0);
                ignore_user_abort(true);
                Artisan::call($command, $args);
            })->afterResponse();
        }
    }

    /** « Rédiger et ouvrir l'article » : écrit l'article si besoin, puis l'ouvre dans l'éditeur. */
    public function draft(NewsTopic $topic, Ai $ai)
    {
        if ($topic->article_id && $topic->draft_state !== 'echec') {
            return redirect()->route('admin.articles.edit', $topic->article_id);
        }
        if ($ai->ready() && ! $topic->inProgress()) {
            Writer::queue($topic);
            $topic->update(['chosen_by' => auth()->id()]);
            ActivityLog::record('a demandé un brouillon sur « '.$topic->title.' »');
            $this->background('vox:rediger', ['sujet' => $topic->id]);
        }

        return redirect()->route('admin.desk.writing', $topic);
    }

    /** Page d'attente : avancement, puis ouverture de l'article dès qu'il est écrit. Le contrôle des faits continue en arrière-plan. */
    public function writing(Request $r, NewsTopic $topic, Ai $ai)
    {
        if ($r->expectsJson()) {
            return response()->json(['state' => $topic->draft_state]);
        }
        if ($topic->article_id && $topic->draft_state !== 'echec') {
            return redirect()->route('admin.articles.edit', $topic->article_id);
        }

        return view('admin.desk-writing', ['t' => $topic, 'ready' => $ai->ready()]);
    }

    /** Clé saisie depuis la page d'attente : elle est vérifiée, puis la rédaction démarre. */
    public function connect(Request $r, NewsTopic $topic, Ai $ai, Settings $settings)
    {
        $d = $r->validate(['desk_provider' => ['required', Rule::in(['gemini', 'mistral', 'claude'])], 'desk_key' => ['required', 'string', 'max:300', 'regex:/^[\x21-\x7E]+$/']], ['desk_key.required' => 'Collez votre clé.', 'desk_key.regex' => 'La clé ne doit contenir ni espace ni accent.']);
        $old = ['desk_key' => setting('desk_key'), 'desk_provider' => Ai::provider()];
        $settings->set(['desk_provider' => $d['desk_provider'], 'desk_key' => Crypt::encryptString($d['desk_key'])]);
        try {
            $ai->test();
        } catch (RuntimeException $e) {
            $settings->set($old);

            return back()->with('err', $e->getMessage());
        }
        ActivityLog::record('a connecté le moteur de rédaction du Desk VOX ('.Ai::info()['name'].')');

        return $this->draft($topic, $ai);
    }

    public function status(Request $r, NewsTopic $topic)
    {
        $d = $r->validate(['status' => ['required', Rule::in(NewsTopic::STATUSES)]]);
        $topic->update(['status' => $d['status'], 'chosen_by' => $r->user()->id] + ($d['status'] === 'proposé' ? ['day' => today()->toDateString(), 'edition' => NewsDesk::edition()] : []));
        if ($d['status'] === 'retenu') {
            ActivityLog::record('a retenu le sujet « '.$topic->title.' »');
        }

        return back()->with('ok', ['retenu' => 'Sujet retenu.', 'écarté' => 'Sujet écarté.', 'proposé' => 'Sujet remis dans la liste du jour.'][$d['status']]);
    }

    /** La rédaction ajuste le titre, l'angle ou la rubrique avant l'écriture. */
    public function updateTopic(Request $r, NewsTopic $topic)
    {
        abort_if($topic->inProgress() || $topic->article_id, 409);
        $d = $r->validate(['title' => 'required|string|max:190', 'angle' => 'nullable|string|max:1000', 'rubrique_id' => 'nullable|exists:rubriques,id'], ['title.required' => 'Le titre est obligatoire.']);
        // Les notes d'une première recherche ne servent plus si l'angle a changé
        $topic->update($d + ['edited' => true, 'notes' => null]);
        if ($r->input('then') === 'rediger') {
            return $this->draft($topic, app(Ai::class));
        }

        return back()->with('ok', 'Sujet modifié.');
    }

    public function storeSource(Request $r, FeedReader $feeds)
    {
        $d = $r->validate(['name' => 'required|string|max:80', 'url' => 'required|url:http,https|max:500', 'zone' => ['required', Rule::in(NewsSource::ZONES)]], ['url.*' => 'Adresse invalide (https://…).']);
        try {
            $t = $feeds->test($d['url']);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('err', 'Source non ajoutée. '.$e->getMessage());
        }
        if (NewsSource::where('url', $t['url'])->exists()) {
            return back()->withInput()->with('err', 'Cette source est déjà suivie.');
        }
        NewsSource::create(['url' => $t['url']] + $d + ['active' => true, 'checked_at' => now(), 'last_ok_at' => now()]);
        ActivityLog::record('a ajouté la source '.$d['name'].' au Desk VOX');

        return back()->with('ok', 'Source ajoutée : '.$t['count'].' titres lisibles.');
    }

    public function toggleSource(NewsSource $source)
    {
        $source->update(['active' => ! $source->active]);

        return back()->with('ok', $source->active ? 'Source activée.' : 'Source mise en pause.');
    }

    public function destroySource(NewsSource $source)
    {
        $source->delete();
        ActivityLog::record('a retiré la source '.$source->name.' du Desk VOX');

        return back()->with('ok', 'Source supprimée.');
    }

    public function settings(Request $r, Settings $settings, Ai $ai)
    {
        $d = $r->validate([
            'desk_key' => ['nullable', 'string', 'max:300', 'regex:/^[\x21-\x7E]+$/'],
            'desk_provider' => ['required', Rule::in(array_keys(Ai::PROVIDERS))], 'desk_url' => 'nullable|required_if:desk_provider,local|url:http,https|max:300', 'desk_local_model' => 'nullable|required_if:desk_provider,local|string|max:120',
            'desk_model' => ['required', Rule::in(array_keys(Ai::MODELS))],
            'desk_budget' => 'required|integer|min:1|max:500', 'desk_count' => 'required|integer|min:3|max:15', 'desk_hours' => ['required', 'string', 'max:60', 'regex:/^\s*([01]?\d|2[0-3])(\s*[,;]\s*([01]?\d|2[0-3])){0,5}\s*$/'],
            'desk_words' => 'required|integer|in:400,600,900,1200', 'desk_searches' => 'required|integer|min:1|max:6',
            'desk_slots' => ['required', 'string', 'max:120', 'regex:/^\s*([01]?\d|2[0-3]):[0-5]\d(\s*[,;]\s*([01]?\d|2[0-3]):[0-5]\d)*\s*$/'],
            'desk_author' => 'nullable|exists:authors,id', 'desk_style' => 'required|string|max:4000', 'desk_learned' => 'nullable|string|max:4000',
            'desk_week' => 'required|array|size:7', 'desk_week.*' => 'nullable|string|max:120',
        ], ['desk_key.regex' => 'La clé ne doit contenir ni espace ni accent.', 'desk_hours.regex' => 'Écrivez les heures ainsi : 7, 12, 17.', 'desk_slots.regex' => 'Écrivez les créneaux ainsi : 09:00, 13:00, 18:00.', 'desk_style.required' => 'La ligne éditoriale est obligatoire.']);
        $key = $d['desk_key'] ?? null;
        unset($d['desk_key']);
        $d['desk_url'] = (string) ($d['desk_url'] ?? '');
        $d['desk_local_model'] = (string) ($d['desk_local_model'] ?? '');
        $changed = $d['desk_provider'] !== Ai::provider();
        if ($changed && ! $key) {
            $d['desk_key'] = ''; // une clé n'est valable que chez celui qui l'a donnée
        }
        foreach (['desk_budget', 'desk_count', 'desk_words', 'desk_searches'] as $k) {
            $d[$k] = (int) $d[$k];
        }
        $d['desk_hours'] = array_map('intval', preg_split('/\s*[,;]\s*/', trim($d['desk_hours'])));
        sort($d['desk_hours']);
        $d['desk_week'] = array_map(fn ($x) => trim((string) $x), array_values($d['desk_week']));
        $d['desk_learned'] = (string) ($d['desk_learned'] ?? '');
        $settings->set($d + ['desk_on' => $r->boolean('desk_on'), 'desk_mail' => $r->boolean('desk_mail')]);
        ActivityLog::record('a modifié les réglages du Desk VOX');
        if ($key || ($changed && $d['desk_provider'] === 'local')) {
            if ($key) $settings->set(['desk_key' => Crypt::encryptString($key)]);
            ActivityLog::record('a connecté le moteur de rédaction du Desk VOX ('.Ai::info()['name'].')');
            try {
                $ai->test();
            } catch (RuntimeException $e) {
                return back()->with('err', 'Réglages enregistrés, mais la connexion ne fonctionne pas. '.$e->getMessage());
            }

            return back()->with('ok', 'Réglages enregistrés. Le moteur de rédaction est connecté.');
        }

        return back()->with('ok', 'Réglages enregistrés.');
    }

    public function testKey(Ai $ai)
    {
        try {
            $ai->test();
        } catch (RuntimeException $e) {
            return back()->with('err', $e->getMessage());
        }

        return back()->with('ok', 'Le moteur de rédaction répond bien.');
    }

    public function forgetKey(Settings $settings)
    {
        $settings->set(['desk_key' => '']);
        ActivityLog::record('a supprimé la clé API du Desk VOX');

        return back()->with('ok', 'Clé supprimée du site. Pensez aussi à la désactiver sur le site qui l’a fournie.');
    }

    public function learn(Writer $writer)
    {
        @set_time_limit(180);
        try {
            $n = $writer->learn();
        } catch (RuntimeException $e) {
            return back()->with('err', $e->getMessage());
        }
        ActivityLog::record('a actualisé le style appris du Desk VOX');

        return back()->with('ok', $n.' règles tirées de vos corrections. Relisez-les ci-dessous.');
    }
}
