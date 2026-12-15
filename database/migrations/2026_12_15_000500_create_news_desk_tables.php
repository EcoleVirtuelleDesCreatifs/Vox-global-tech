<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Desk VOX : veille des sources, sujets proposés chaque matin et suivi de la dépense IA. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('news_sources', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80);
            $t->string('url', 500);
            $t->string('zone', 20)->default('Afrique');
            $t->boolean('active')->default(true);
            $t->timestamp('checked_at')->nullable();
            $t->timestamp('last_ok_at')->nullable();
            $t->string('error', 200)->nullable();
            $t->timestamps();
        });
        Schema::create('news_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('news_source_id')->constrained()->cascadeOnDelete();
            $t->string('title', 300);
            $t->string('url', 700);
            $t->char('url_hash', 40)->unique();
            $t->text('summary')->nullable();
            $t->timestamp('published_at')->nullable()->index();
            $t->timestamps();
        });
        Schema::create('news_topics', function (Blueprint $t) {
            $t->id();
            $t->date('day')->index();
            $t->string('title', 200);
            $t->text('angle')->nullable();
            $t->text('why')->nullable();
            $t->foreignId('rubrique_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedTinyInteger('score')->default(5);
            $t->json('sources');
            $t->string('status', 20)->default('proposé')->index();
            $t->foreignId('chosen_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('article_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('ai_usages', function (Blueprint $t) {
            $t->id();
            $t->string('task', 40);
            $t->string('model', 60);
            $t->unsignedInteger('input_tokens')->default(0);
            $t->unsignedInteger('output_tokens')->default(0);
            $t->decimal('cost', 10, 5)->default(0);
            $t->timestamp('created_at')->nullable()->index();
        });

        $now = now();
        DB::table('news_sources')->insert(array_map(fn ($s) => ['name' => $s[0], 'url' => $s[1], 'zone' => $s[2], 'active' => true, 'created_at' => $now, 'updated_at' => $now], [
            ['Disrupt Africa', 'https://disruptafrica.com/feed/', 'Afrique'],
            ['IT News Africa', 'https://www.itnewsafrica.com/feed/', 'Afrique'],
            ['Agence Ecofin · Numérique', 'https://www.ecofinagency.com/news-digital', 'Afrique'],
            ['We Are Tech Africa', 'https://www.wearetech.africa/fr/fils/actualites', 'Afrique'],
            ['Techpoint Africa', 'https://techpoint.africa/feed/', 'Afrique'],
            ['TechCrunch', 'https://techcrunch.com/feed/', 'Monde'],
            ['MIT Technology Review', 'https://www.technologyreview.com/feed/', 'Monde'],
            ['The Verge', 'https://www.theverge.com/rss/index.xml', 'Monde'],
            ['Google · Blog officiel', 'https://blog.google/rss/', 'Officielle'],
            ['GSMA · Communiqués', 'https://www.gsma.com/newsroom/feed/', 'Officielle'],
        ]));
    }

    public function down(): void
    {
        foreach (['ai_usages', 'news_topics', 'news_items', 'news_sources'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
