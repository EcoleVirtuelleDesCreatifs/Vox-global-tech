<?php

namespace Database\Seeders;

use App\Models\{Article, Author, Rubrique};
use App\Support\SiteCache;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Support\{Carbon, Str};
use Illuminate\Validation\Rule;

class NewsBatchSeeder extends Seeder
{
    protected function items(): array
    {
        return json_decode(file_get_contents(database_path('data/news-batch-2026-11-26.json')), true, 512, JSON_THROW_ON_ERROR);
    }

    public function run(): void
    {
        $items = $this->items();
        Validator::make(['items' => $items], [
            'items' => 'required|array', 'items.*.slug' => 'required|string|max:90|distinct|regex:/^[a-z0-9-]+$/',
            'items.*.rubrique' => 'required|exists:rubriques,slug', 'items.*.title' => 'required|string|max:200|distinct',
            'items.*.chapo' => 'required|string|max:600', 'items.*.text' => 'required|string|min:600|max:100000',
            'items.*.type' => ['required', Rule::in(array_keys(Article::TYPES))],
            'items.*.nature' => ['required', Rule::in(Article::NATURES)],
            'items.*.country' => 'required|string|max:80', 'items.*.cover_from' => 'required|string',
            'items.*.source_name' => 'required|string', 'items.*.source_url' => 'required|url:https|distinct',
            'items.*.source_date' => 'required|date_format:Y-m-d|after_or_equal:2026-01-01|before_or_equal:today',
        ])->validate();

        DB::transaction(function () use ($items) {
            $author = Author::where('slug', 'redaction-vox-tech-global')->firstOrFail();
            $rubriques = Rubrique::pluck('id', 'slug');
            $covers = Article::whereIn('slug', array_column($items, 'cover_from'))->pluck('cover_id', 'slug');
            $classes = json_decode(file_get_contents(database_path('data/article-classification.json')), true);
            $themes = \App\Models\Theme::pluck('id', 'slug');
            foreach ($items as $item) {
                [$sub, $theme] = $classes[$item['slug']] ?? [null, null];
                if (empty($covers[$item['cover_from']])) throw new \RuntimeException('Couverture manquante : '.$item['cover_from']);
                if (str_word_count(Str::ascii($item['text'])) < 150) throw new \RuntimeException('Article trop court : '.$item['slug']);
                Article::firstOrCreate(['slug' => $item['slug']], [
                    'title' => $item['title'], 'chapo' => $item['chapo'], 'body' => Article::textToBody($item['text']),
                    'rubrique_id' => $rubriques[$item['rubrique']], 'sub' => $sub, 'theme_id' => $themes[$theme] ?? null, 'author_id' => $author->id,
                    'cover_id' => $covers[$item['cover_from']] ?? null,
                    'region' => 'Afrique', 'country' => $item['country'], 'type' => $item['type'], 'nature' => $item['nature'],
                    'status' => 'publié', 'published_at' => now(), 'event_date' => Carbon::parse($item['source_date']), 'noindex' => str_word_count(Str::ascii($item['text'])) < 350, 'views' => 0,
                    'read_time' => Article::estimateReadTime($item['chapo'].' '.$item['text']),
                    'tags' => [], 'sources' => [$item['source_name'].' — '.$item['source_url']],
                    'seo_title' => null, 'seo_description' => $item['chapo'],
                    'is_featured' => false, 'is_sponsored' => false,
                ]);
            }
        });
        SiteCache::flush();
    }
}
