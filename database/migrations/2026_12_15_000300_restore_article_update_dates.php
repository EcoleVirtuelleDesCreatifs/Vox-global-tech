<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Chaque lecture modifiait la date de mise à jour des articles. Ceux qu'aucune action
 * de la rédaction n'a touchés (journal d'activité) retrouvent leur date de publication.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('articles')->whereNotNull('published_at')->whereColumn('updated_at', '>', 'published_at')->select(['id', 'title', 'published_at'])->orderBy('id')->each(function ($a) {
            $title = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $a->title);
            if (! DB::table('activity_logs')->whereRaw("action LIKE ? ESCAPE '!'", ['%« '.$title.' »%'])->exists()) {
                DB::table('articles')->where('id', $a->id)->update(['updated_at' => $a->published_at]);
            }
        });
    }

    public function down(): void {}
};
