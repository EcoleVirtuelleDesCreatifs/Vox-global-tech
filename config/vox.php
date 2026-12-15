<?php

return [
    // Garde le rendu des pages publiques (voir App\Http\Middleware\CachePublicPage)
    'page_cache' => env('VOX_PAGE_CACHE', true),
];
