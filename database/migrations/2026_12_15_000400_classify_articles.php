<?php

use App\Models\Setting;
use App\Support\Settings;
use App\Support\SiteCache;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Classe les articles importés sans sous-rubrique ni thématique ; un choix déjà fait par la rédaction est conservé. */
return new class extends Migration
{
    public function up(): void
    {
        $themes = DB::table('themes')->pluck('id', 'slug');
        foreach (json_decode((string) file_get_contents(database_path('data/article-classification.json')), true) as $slug => [$sub, $theme]) {
            DB::table('articles')->where('slug', $slug)->where(fn ($q) => $q->whereNull('sub')->orWhere('sub', ''))->update(['sub' => $sub]);
            if ($theme && isset($themes[$theme])) {
                DB::table('articles')->where('slug', $slug)->whereNull('theme_id')->update(['theme_id' => $themes[$theme]]);
            }
        }
        if ((int) Setting::where('key', 'per_page')->first()?->value === 6) {
            app(Settings::class)->set(['per_page' => 12]);
        }
        SiteCache::flush();
    }

    public function down(): void {}
};
