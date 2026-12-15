<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Audit SEO du 15 décembre 2026 : titres entiers, brèves courtes hors de Google et dates de mise en ligne réelles.
 * La date d'origine de chaque brève est gardée dans « event_date » : down() la rétablit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $t) {
            $t->boolean('noindex')->default(false)->index();
            $t->date('event_date')->nullable();
        });

        // Titres et descriptions coupés par « … » : le site reprend le titre et le chapô complets
        DB::table('articles')->where('seo_title', 'like', '%…')->update(['seo_title' => null]);
        DB::table('articles')->where('seo_description', 'like', '%…')->update(['seo_description' => null]);

        $briefs = [];
        foreach (glob(database_path('data/news-*.json')) as $file) {
            foreach (json_decode(file_get_contents($file), true) as $i) $briefs[$i['slug']] = $i['source_date'];
        }
        $rows = DB::table('articles')->whereIn('slug', array_keys($briefs))->orderBy('published_at')->orderBy('id')
            ->get(['id', 'slug', 'body', 'published_at', 'created_at', 'updated_at']);
        $rank = [];
        foreach ($rows as $a) {
            $text = collect(json_decode((string) $a->body, true) ?: [])->flatten()->implode(' ');
            $set = ['noindex' => str_word_count(Str::ascii($text)) < 350]; // une brève déjà enrichie reste dans Google
            $online = $a->created_at ? Carbon::parse($a->created_at) : null;
            // Seulement si la page porte encore la date de la source, antérieure à sa mise en ligne
            if ($online && $a->published_at && str_starts_with($a->published_at, $briefs[$a->slug]) && Carbon::parse($a->published_at)->lt($online->copy()->startOfDay())) {
                // L'ordre chronologique des faits est conservé, à une seconde d'écart
                $day = $online->toDateString();
                $date = min($online->copy()->addSeconds($rank[$day] = ($rank[$day] ?? 0) + 1), now());
                $set += ['event_date' => $briefs[$a->slug], 'published_at' => $date];
                if (! $a->updated_at || Carbon::parse($a->updated_at)->lt($date)) $set['updated_at'] = $date;
            }
            DB::table('articles')->where('id', $a->id)->update($set);
        }
    }

    public function down(): void
    {
        DB::table('articles')->where('noindex', true)->whereNotNull('event_date')->orderBy('id')->get(['id', 'event_date'])
            ->each(fn ($a) => DB::table('articles')->where('id', $a->id)->update(['published_at' => Str::substr($a->event_date, 0, 10).' 09:00:00']));
        Schema::table('articles', function (Blueprint $t) {
            $t->dropIndex(['noindex']);
            $t->dropColumn(['noindex', 'event_date']);
        });
    }
};
