<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Desk VOX : trois éditions par jour (7 h, 12 h, 17 h) et sources d'innovation, africaines et officielles. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('news_topics', fn (Blueprint $t) => $t->unsignedTinyInteger('edition')->nullable());
        Schema::table('news_sources', fn (Blueprint $t) => $t->boolean('html')->default(false)); // page sans flux RSS
        DB::table('news_sources')->where('zone', 'Monde')->update(['zone' => 'Innovation']);
        foreach ([
            ['APA News · Numérique', 'https://fr.apanews.net/tag/numerique/', 'Afrique'],
            ['Maddyness', 'https://www.maddyness.com/feed/', 'Innovation'],
            ['Siècle Digital', 'https://siecledigital.fr/feed/', 'Innovation'],
            ['Gouvernement de Côte d’Ivoire', 'https://www.gouv.ci/', 'Officielle'],
            ['ARTCI', 'https://www.artci.ci/', 'Officielle'],
            ['Smart Africa', 'https://smartafrica.org/', 'Officielle'],
            ['Banque africaine de développement', 'https://www.afdb.org/fr/news-and-events', 'Officielle'],
            ['ONU Info · Afrique', 'https://news.un.org/feed/subscribe/fr/news/region/africa/feed/rss.xml', 'Officielle'],
        ] as [$n, $u, $z]) {
            if (! DB::table('news_sources')->where('url', $u)->exists()) {
                DB::table('news_sources')->insert(['name' => $n, 'url' => $u, 'zone' => $z, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('news_topics', fn (Blueprint $t) => $t->dropColumn('edition'));
        Schema::table('news_sources', fn (Blueprint $t) => $t->dropColumn('html'));
    }
};
