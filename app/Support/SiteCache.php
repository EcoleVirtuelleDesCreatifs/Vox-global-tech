<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/** Invalidation des caches publics après une modification éditoriale. */
class SiteCache
{
    /** Version du contenu public : une page gardée avec une autre version est refaite. */
    public static function version(): string
    {
        return Cache::rememberForever('vox.page.version', fn () => \Illuminate\Support\Str::random(12));
    }

    public static function flush(): void
    {
        foreach (['vox.home', 'vox.nav', 'vox.countries', 'vox.subs', 'vox.mostread', 'vox.mega', 'vox.ads', 'vox.slots', 'vox.llms', 'vox.llms.full',
            'vox.sitemap.pages', 'vox.sitemap.articles', 'vox.sitemap.news', 'vox.sitemap.taxonomies', 'vox.sitemap.publications'] as $k) {
            Cache::forget($k);
        }
        Cache::forget('vox.page.version');
    }
}
