<?php

use App\Services\Desk\HotNews;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Desk VOX : recherche de l'actualité chaude dans la presse mondiale. Elle se met en pause dans l'onglet Sources. */
return new class extends Migration
{
    public function up(): void
    {
        if (! DB::table('news_sources')->where('url', HotNews::INDEX)->exists()) {
            DB::table('news_sources')->insert(['name' => 'Recherche d’actualité chaude (GDELT)', 'url' => HotNews::INDEX, 'zone' => 'Afrique', 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        DB::table('news_sources')->where('url', HotNews::INDEX)->delete();
    }
};
