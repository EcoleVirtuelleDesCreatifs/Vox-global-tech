<?php

use App\Support\Settings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Référencement : anciennes adresses d'articles redirigées, et titre de la page d'accueil plus explicite pour Google. */
return new class extends Migration
{
    private const OLD = 'VOX TECH GLOBAL, la voix des talents qui innovent';

    public function up(): void
    {
        Schema::create('article_redirects', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 190)->unique();
            $t->foreignId('article_id')->constrained()->cascadeOnDelete();
            $t->timestamps();
        });
        // Un titre personnalisé dans les réglages est conservé
        if (setting('seo_title') === self::OLD) {
            app(Settings::class)->set(['seo_title' => 'VOX TECH GLOBAL : actualité tech et startups en Afrique']);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('article_redirects');
    }
};
