<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Desk VOX : sujets modifiables par la rédaction et sources francophones supplémentaires. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('news_topics', fn (Blueprint $t) => $t->boolean('edited')->default(false));
        foreach ([['CIO Mag', 'https://cio-mag.com/feed/'], ['Digital Business Africa', 'https://www.digitalbusiness.africa/feed/'], ['Osiris · Sénégal', 'https://www.osiris.sn/spip.php?page=backend']] as [$n, $u]) {
            if (! DB::table('news_sources')->where('url', $u)->exists()) {
                DB::table('news_sources')->insert(['name' => $n, 'url' => $u, 'zone' => 'Afrique', 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('news_topics', fn (Blueprint $t) => $t->dropColumn('edited'));
    }
};
