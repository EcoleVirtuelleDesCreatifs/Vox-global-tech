<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\NewsletterDelivery;
use App\Models\PageView;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class TrackingController extends Controller
{
    /** Balise de fin de lecture : durée active et profondeur de défilement. */
    public function collect(Request $r)
    {
        $id = (int) $r->input('pv');
        $d = min(3600, max(0, (int) $r->input('d')));
        $s = min(100, max(0, (int) $r->input('s')));
        if ($id > 0) {
            PageView::whereKey($id)->where('created_at', '>=', now()->subHours(6))
                ->update(['duration' => \DB::raw('CASE WHEN duration < '.$d.' THEN '.$d.' ELSE duration END'), 'scroll' => \DB::raw('CASE WHEN scroll < '.$s.' THEN '.$s.' ELSE scroll END')]);
        }

        return response()->noContent();
    }

    public function open(string $token)
    {
        $d = NewsletterDelivery::where('token', $token)->first();
        if ($d && ! $d->opened_at) {
            $d->update(['opened_at' => now()]);
            $d->newsletter()->increment('opens');
        }
        $gif = base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');

        return response($gif, 200, ['Content-Type' => 'image/gif', 'Cache-Control' => 'no-store, max-age=0']);
    }

    public function click(Request $r, string $token)
    {
        $url = (string) $r->query('u', route('home'));
        // Pas de redirection ouverte : l'adresse doit être exactement sur le domaine du site
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $own = array_map(fn ($u) => strtolower((string) parse_url($u, PHP_URL_HOST)), [config('app.url'), url('/')]);
        if (! preg_match('~^https?://[^\\\\\s@]+$~i', $url) || ! in_array($host, $own, true)) {
            $url = route('home');
        }
        $d = NewsletterDelivery::where('token', $token)->first();
        if ($d) {
            if (! $d->opened_at) {
                $d->opened_at = now();
                $d->newsletter()->increment('opens');
            }
            if (! $d->clicked_at) {
                $d->clicked_at = now();
                $d->newsletter()->increment('clicks');
            }
            $d->save();
        }

        return redirect()->away($url);
    }

    /** Impression d’une annonce affichée par rotation (la première annonce est comptée au rendu de la page). */
    public function impression(Request $r, \App\Services\Analytics $analytics)
    {
        $id = (int) $r->input('c');
        if ($id > 0 && ! $r->user() && $analytics->detectBot($r->userAgent()) === null
            && Cache::add('vox.adview.'.$id.'.'.sha1($r->ip().$r->userAgent()), 1, now()->addSeconds(20))) {
            Campaign::running()->whereKey($id)->increment('impressions');
        }

        return response()->noContent();
    }

    public function campaign(Request $r, Campaign $campaign)
    {
        $key = 'vox.adclick.'.$campaign->id.'.'.sha1($r->ip().$r->userAgent());
        if (Cache::add($key, 1, now()->addMinutes(30))) {
            $campaign->increment('clicks');
        }
        $target = $campaign->url && filter_var($campaign->url, FILTER_VALIDATE_URL) ? $campaign->url : route('annoncer');

        return redirect()->away($target);
    }
}
