<?php

namespace App\Http\Middleware;

use App\Models\Article;
use App\Models\Campaign;
use App\Support\SiteCache;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Garde le rendu des pages publiques pour les visiteurs non connectés. Le jeton des formulaires et l'heure
 * anti-robots sont remis à neuf à chaque visite ; toute action de la rédaction vide ce cache (SiteCache::flush).
 */
class CachePublicPage
{
    protected const TOKEN = '%%jeton-formulaire%%';
    protected const ADS = '/^(utm_[a-z]+|fbclid|gclid|msclkid|igshid)$/'; // paramètres de suivi : même page

    public function handle(Request $request, Closure $next): Response
    {
        $extra = collect($request->query())->keys()->reject(fn ($k) => $k === 'page');
        $session = $request->session();
        if (! config('vox.page_cache') || ! $request->isMethod('GET') || $request->user() || $request->routeIs('recherche')
            || $session->get('_flash.old') || $session->get('_flash.new') || $extra->contains(fn ($k) => ! preg_match(self::ADS, $k))) {
            return $next($request);
        }
        $key = 'vox.page.'.sha1($request->getHost().'|'.$request->path().'|'.$request->query('page'));
        $version = SiteCache::version();
        $store = Cache::store('file');
        $hit = $store->get($key);
        if (is_array($hit) && $hit['v'] === $version && $hit['until'] > time()) {
            if ($hit['article']) {
                $request->attributes->set('vox.article', Article::find($hit['article']));
            }
            if ($hit['ads'] && ! $request->attributes->get('vox.bot')) {
                foreach ($hit['ads'] as $id) Campaign::whereKey($id)->increment('impressions');
            }
            $html = str_replace(self::TOKEN, csrf_token(), $hit['html']);

            return response(preg_replace('/(name="_t" value=")\d+/', '${1}'.time(), $html))->header('X-Vox-Cache', 'oui');
        }

        $response = $next($request);
        if ($extra->isEmpty() && $response->getStatusCode() === 200 && str_contains((string) $response->headers->get('Content-Type', 'text/html'), 'text/html')) {
            $ads = $request->attributes->get('vox.ads', []);
            // Jamais au-delà de minuit (date du jour affichée) ni de la prochaine parution programmée
            $next = Article::where('status', 'programmé')->where('published_at', '>', now())->min('published_at');
            $until = min(time() + ($ads ? 120 : 1800), now()->endOfDay()->timestamp, $next ? \Illuminate\Support\Carbon::parse($next)->timestamp : PHP_INT_MAX);
            if ($until > time()) {
                $store->put($key, ['v' => $version, 'until' => $until, 'article' => $request->attributes->get('vox.article')?->id, 'ads' => $ads,
                    'html' => str_replace(csrf_token(), self::TOKEN, (string) $response->getContent())], $until - time());
            }
        }

        return $response;
    }
}
