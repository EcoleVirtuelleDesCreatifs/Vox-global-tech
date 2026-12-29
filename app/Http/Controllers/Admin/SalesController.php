<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Order;
use App\Models\Publication;
use App\Services\Chariow;
use App\Services\Guichet;
use App\Services\XPaye;
use App\Support\Settings;
use App\Support\SiteCache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;

/** Ventes en ligne et connexion du guichet Chariow. */
class SalesController extends Controller
{
    public function index(Request $r)
    {
        $status = in_array($r->query('statut'), Order::STATUSES, true) ? $r->query('statut') : null;
        $paid = Order::where('status', 'payée')->where('test', false);

        return view('admin.sales', [
            'orders' => Order::when($status, fn ($q) => $q->where('status', $status))->latest()->paginate(30)->withQueryString(), 'status' => $status,
            'count' => (clone $paid)->count(), 'month' => (clone $paid)->where('paid_at', '>=', now()->startOfMonth())->count(),
            'total' => (clone $paid)->where('currency', 'XOF')->sum('amount'), 'pending' => Order::where('status', 'en attente')->where('test', false)->count(),
            'toSend' => (clone $paid)->where('format', 'imprime')->whereNull('sent_at')->count(),
            'xkey' => ($x = XPaye::key()) ? '…'.substr($x, -4) : null, 'xsecret' => (bool) XPaye::webhookSecret(), 'xtest' => XPaye::testMode(),
            'missing' => Publication::where('price', '>', 0)->get()->reject(fn ($p) => Guichet::deliverable($p))->pluck('title'),
            'key' => ($k = Chariow::key()) ? '…'.substr($k, -4) : null, 'secret' => (bool) Chariow::webhookSecret(),
            'unlinked' => Publication::where('price', '>', 0)->whereNull('chariow_product')->pluck('title'),
        ]);
    }

    public function settings(Request $r, Settings $settings, Chariow $chariow)
    {
        $line = ['nullable', 'string', 'max:300', 'regex:/^[\x21-\x7E]+$/'];
        $d = $r->validate(['chariow_key' => $line, 'chariow_secret' => $line], ['regex' => 'La clé ne doit contenir ni espace ni accent.']);
        $set = ['chariow_on' => $r->boolean('chariow_on')];
        foreach (['chariow_key', 'chariow_secret'] as $k) {
            if (filled($d[$k] ?? null)) $set[$k] = Crypt::encryptString($d[$k]);
        }
        $settings->set($set);
        Cache::forget('vox.chariow.products');
        SiteCache::flush();
        ActivityLog::record('a modifié les réglages du guichet de paiement');
        if (Chariow::key()) {
            try {
                $chariow->test();
            } catch (RuntimeException $e) {
                $settings->set(['chariow_on' => false]); // jamais de guichet ouvert avec une clé qui ne marche pas
                SiteCache::flush();

                return back()->with('err', 'Réglages enregistrés, mais le guichet reste fermé. '.$e->getMessage());
            }
        } elseif ($set['chariow_on']) {
            $settings->set(['chariow_on' => false]);

            return back()->with('err', 'Ajoutez votre clé API Chariow avant d’ouvrir le guichet.');
        }

        return back()->with('ok', $set['chariow_on'] ? 'Connexion réussie : le guichet est ouvert.' : 'Réglages enregistrés. Le guichet est fermé.');
    }

    public function forget(Settings $settings)
    {
        $settings->set(['chariow_on' => false, 'chariow_key' => '', 'chariow_secret' => '']);
        SiteCache::flush();
        ActivityLog::record('a déconnecté le guichet de paiement');

        return back()->with('ok', 'Clés supprimées du site. Pensez à les révoquer aussi dans Chariow.');
    }

    public function xpaye(Request $r, Settings $settings, XPaye $xpaye)
    {
        $line = ['nullable', 'string', 'max:300', 'regex:/^[\x21-\x7E]+$/'];
        $d = $r->validate(['xpaye_key' => [...$line, 'starts_with:xp_test_,xp_live_', 'not_regex:/_pk_/'], 'xpaye_secret' => [...$line, 'starts_with:whsec_']], [
            'regex' => 'La clé ne doit contenir ni espace ni accent.', 'xpaye_key.starts_with' => 'La clé XPaye commence par xp_test_ ou xp_live_.',
            'xpaye_key.not_regex' => 'C’est une clé publique (pk) : il faut la clé secrète (sk).', 'xpaye_secret.starts_with' => 'Le secret des notifications commence par whsec_.']);
        $old = XPaye::key();
        $set = ['xpaye_on' => false];
        if (filled($d['xpaye_key'] ?? null)) {
            $set['xpaye_key'] = Crypt::encryptString($d['xpaye_key']);
            if ($d['xpaye_key'] !== $old) $set['xpaye_secret'] = ''; // chaque clé a ses propres notifications
        }
        if (filled($d['xpaye_secret'] ?? null)) $set['xpaye_secret'] = Crypt::encryptString($d['xpaye_secret']);
        $settings->set($set);
        SiteCache::flush();
        ActivityLog::record('a modifié les réglages du guichet XPaye');
        $on = $r->boolean('xpaye_on');
        if (! XPaye::key()) {
            return $on ? back()->with('err', 'Ajoutez votre clé secrète XPaye avant d’ouvrir le guichet.') : back()->with('ok', 'Réglages enregistrés.');
        }
        try {
            $xpaye->test();
        } catch (RuntimeException $e) { // jamais de guichet ouvert avec une clé qui ne marche pas
            return back()->with('err', 'Réglages enregistrés, mais le guichet reste fermé. '.$e->getMessage());
        }
        $settings->set(['xpaye_on' => $on]);
        SiteCache::flush();

        return back()->with('ok', ! $on ? 'Connexion réussie. Le guichet est fermé.' : (XPaye::testMode() ? 'Connexion réussie. Guichet ouvert en mode test : seule l’équipe connectée le voit.' : 'Connexion réussie : le guichet est ouvert aux lecteurs.'));
    }

    public function xpayeWebhook(Settings $settings, XPaye $xpaye)
    {
        try {
            $settings->set(['xpaye_secret' => Crypt::encryptString($xpaye->connectWebhook())]);
        } catch (RuntimeException $e) {
            return back()->with('err', $e->getMessage());
        }
        ActivityLog::record('a relié les notifications XPaye');

        return back()->with('ok', 'Notifications reliées : chaque paiement est annoncé au site.');
    }

    public function xpayeForget(Settings $settings)
    {
        $settings->set(['xpaye_on' => false, 'xpaye_key' => '', 'xpaye_secret' => '']);
        SiteCache::flush();
        ActivityLog::record('a déconnecté le guichet XPaye');

        return back()->with('ok', 'Clés supprimées du site. Pensez à les révoquer aussi dans XPaye.');
    }

    public function sent(Order $order)
    {
        abort_unless($order->paid() && $order->format === 'imprime', 404);
        $order->update(['sent_at' => $order->sent_at ? null : now()]);

        return back()->with('ok', $order->sent_at ? 'Commande marquée comme envoyée.' : 'Commande remise dans les livres à envoyer.');
    }

    public function sync(Order $order)
    {
        $order->sync(true);

        return back()->with('ok', 'État de la vente : '.$order->status.'.');
    }
}
