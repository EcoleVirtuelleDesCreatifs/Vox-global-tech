<?php

use App\Models\Article;
use App\Models\NewsTopic;
use App\Models\Rubrique;
use App\Models\Theme;
use App\Services\Desk\Writer;
use Illuminate\Database\Migrations\Migration;

/** Trois articles complets rédigés en français, déposés en brouillon dans le Desk VOX pour relecture. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (json_decode(file_get_contents(database_path('data/desk-articles-2026-12-15.json')), true) as $d) {
            $rub = Rubrique::where('slug', $d['rub'])->first();
            if (! $rub || Article::where('slug', $d['slug'])->exists()) {
                continue;
            }
            $text = preg_replace_callback('/\{\{([^|}]+)\|([^}]+)\}\}/', function ($m) {
                $a = Article::where('slug', $m[1])->first();

                return $a?->isLive() ? '['.$m[2].']('.$a->url().')' : $m[2];
            }, $d['text']);
            $a = new Article([
                'slug' => $d['slug'], 'title' => $d['title'], 'chapo' => $d['chapo'], 'body' => Article::textToBody($text), 'type' => 'article', 'nature' => $d['nature'] ?? 'Fait',
                'rubrique_id' => $rub->id, 'sub' => in_array($d['sub'], $rub->subs ?? [], true) ? $d['sub'] : null, 'theme_id' => $d['theme'] ? Theme::where('slug', $d['theme'])->value('id') : null,
                'region' => $d['region'], 'country' => $d['country'] ?: null, 'author_id' => Writer::authorId(), 'published_at' => Writer::nextSlot(), 'status' => 'brouillon', 'views' => 0,
                'tags' => $d['tags'], 'sources' => array_map(fn ($s) => $s[0].', '.$s[1], $d['src']), 'seo_title' => $d['seo'], 'seo_description' => $d['desc'],
            ]);
            $a->read_time = Article::estimateReadTime($a->chapo.' '.$a->plainText());
            $a->save();

            $url = $d['src'][0][1];
            $topic = NewsTopic::whereNull('article_id')->whereNull('draft_state')->latest('id')->limit(200)->get()->first(fn ($t) => in_array($url, array_column($t->sources ?? [], 'url'), true))
                ?? new NewsTopic(['day' => today(), 'score' => 7, 'sources' => [['name' => $d['src'][0][0], 'title' => $d['title'], 'url' => $url]]]);
            $topic->fill([
                'title' => $d['title'], 'rubrique_id' => $rub->id, 'status' => 'retenu', 'edited' => true, 'article_id' => $a->id, 'draft_state' => 'pret', 'draft_text' => $a->bodyToText(),
                'notes' => ['text' => '', 'pages' => array_map(fn ($s) => ['url' => $s[1], 'title' => $s[0], 'text' => ''], $d['src'])],
                'checks' => ['weak' => false, 'items' => array_map(fn ($c) => ['state' => $c[0], 'text' => $c[1], 'url' => $c[2] === null ? null : $d['src'][$c[2]][1], 'note' => $c[3]], $d['chk'])],
            ])->save();
        }
    }

    public function down(): void {}
};
