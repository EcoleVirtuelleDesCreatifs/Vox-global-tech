<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Order;
use App\Models\Publication;
use App\Services\Chariow;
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
        $paid = Order::where('status', 'payée');

        return view('admin.sales', [
            'orders' => Order::when($status, fn ($q) => $q->where('status', $status))->latest()->paginate(30)->withQueryString(), 'status' => $status,
            'count' => (clone $paid)->count(), 'month' => (clone $paid)->where('paid_at', '>=', now()->startOfMonth())->count(),
            'total' => (clone $paid)->where('currency', 'XOF')->sum('amount'), 'pending' => Order::where('status', 'en attente')->count(),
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

    public function sync(Order $order, Chariow $chariow)
    {
        $chariow->sync($order);

        return back()->with('ok', 'État de la vente : '.$order->status.'.');
    }
}
