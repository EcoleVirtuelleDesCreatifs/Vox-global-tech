<?php

use App\Models\Article;
use Illuminate\Database\Migrations\Migration;

/** Remplace les trois premiers brouillons du Desk par leur version à angle africain, sauf s'ils ont déjà été retouchés. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (json_decode(file_get_contents(database_path('data/desk-articles-2026-12-15.json')), true) as $d) {
            $a = Article::with('topic')->where('slug', $d['slug'])->first();
            $t = $a?->topic;
            if (! $t || $a->status !== 'brouillon' || $t->reviewed_at || $a->bodyToText() !== $t->draft_text || $a->title === $d['title']) {
                continue;
            }
            $text = preg_replace_callback('/\{\{([^|}]+)\|([^}]+)\}\}/', function ($m) {
                $l = Article::where('slug', $m[1])->first();

                return $l?->isLive() ? '['.$m[2].']('.$l->url().')' : $m[2];
            }, $d['text']);
            $a->fill(['nature' => $d['nature'] ?? 'Fait', 'title' => $d['title'], 'chapo' => $d['chapo'], 'body' => Article::textToBody($text), 'region' => $d['region'], 'country' => $d['country'] ?: null, 'tags' => $d['tags'],
                'sources' => array_map(fn ($s) => $s[0].', '.$s[1], $d['src']), 'seo_title' => $d['seo'], 'seo_description' => $d['desc']]);
            $a->read_time = Article::estimateReadTime($a->chapo.' '.$a->plainText());
            $a->save();
            $t->update(['title' => $d['title'], 'draft_text' => $a->bodyToText(),
                'notes' => ['text' => '', 'pages' => array_map(fn ($s) => ['url' => $s[1], 'title' => $s[0], 'text' => ''], $d['src'])],
                'checks' => ['weak' => false, 'items' => array_map(fn ($c) => ['state' => $c[0], 'text' => $c[1], 'url' => $c[2] === null ? null : $d['src'][$c[2]][1], 'note' => $c[3]], $d['chk'])]]);
        }
    }

    public function down(): void {}
};
