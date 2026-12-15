<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\AiUsage;
use App\Models\NewsItem;
use App\Models\NewsSource;
use App\Models\NewsTopic;
use App\Services\Desk\Claude;
use App\Services\Desk\FeedReader;
use App\Services\Desk\NewsDesk;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Desk VOX : sujets du jour, sujets retenus, sources et réglages. */
class DeskController extends Controller
{
    public const TABS = ['sujets' => 'Sujets du jour', 'retenus' => 'Retenus', 'sources' => 'Sources', 'reglages' => 'Réglages'];

    public function index(Request $r, NewsDesk $desk, Claude $claude)
    {
        $tabs = $r->user()->canDo('settings') ? self::TABS : array_diff_key(self::TABS, ['reglages' => 1]);
        $tab = array_key_exists((string) $r->query('onglet'), $tabs) ? $r->query('onglet') : 'sujets';

        return view('admin.desk', [
            'tab' => $tab, 'tabs' => $tabs, 'ready' => $claude->ready(), 'state' => Cache::get('vox.desk.state'), 'running' => Cache::has('vox.desk.run'),
            'topics' => $desk->today(), 'theme' => NewsDesk::WEEK[now()->isoWeekday()],
            'kept' => NewsTopic::with(['rubrique', 'article'])->where('status', 'retenu')->latest('updated_at')->limit(60)->get(),
            'sources' => NewsSource::withCount(['items' => fn ($q) => $q->where('published_at', '>=', now()->subDay())])->orderBy('zone')->orderBy('name')->get(),
            'read' => NewsItem::where('created_at', '>=', now()->subDay())->count(), 'cost' => AiUsage::monthCost(),
        ]);
    }

    public function refresh(NewsDesk $desk, FeedReader $feeds)
    {
        $hb = Cache::get('vox.scheduler.heartbeat');
        if ($hb && now()->diffInMinutes($hb, true) < 4) {
            Cache::put('vox.desk.run', 1, now()->addMinutes(10)); // pris en charge par le cron dans la minute

            return redirect()->route('admin.desk');
        }
        $lock = Cache::lock('vox.desk', 300);
        if (! $lock->get()) {
            return redirect()->route('admin.desk')->with('err', 'Une préparation est déjà en cours.');
        }
        try {
            @set_time_limit(240);
            ignore_user_abort(true);
            $feeds->collect();
            $n = $desk->propose()->count();
        } finally {
            $lock->release();
        }

        return redirect()->route('admin.desk')->with($n ? 'ok' : 'err', $n ? $n.' sujets proposés.' : 'Aucun sujet trouvé : vérifiez l’onglet Sources.');
    }

    public function status(Request $r, NewsTopic $topic)
    {
        $d = $r->validate(['status' => ['required', Rule::in(NewsTopic::STATUSES)]]);
        $topic->update(['status' => $d['status'], 'chosen_by' => $r->user()->id] + ($d['status'] === 'proposé' ? ['day' => today()->toDateString()] : []));
        if ($d['status'] === 'retenu') {
            ActivityLog::record('a retenu le sujet « '.$topic->title.' »');
        }

        return back()->with('ok', ['retenu' => 'Sujet retenu.', 'écarté' => 'Sujet écarté.', 'proposé' => 'Sujet remis dans la liste du jour.'][$d['status']]);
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

    public function settings(Request $r, Settings $settings)
    {
        $d = $r->validate(['desk_budget' => 'required|integer|min:1|max:500', 'desk_count' => 'required|integer|min:3|max:15'], [], ['desk_budget' => 'plafond mensuel', 'desk_count' => 'nombre de sujets']);
        $settings->set(['desk_budget' => (int) $d['desk_budget'], 'desk_count' => (int) $d['desk_count'], 'desk_on' => $r->boolean('desk_on'), 'desk_mail' => $r->boolean('desk_mail')]);
        ActivityLog::record('a modifié les réglages du Desk VOX');

        return back()->with('ok', 'Réglages enregistrés.');
    }
}
