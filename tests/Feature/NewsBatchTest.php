<?php

namespace Tests\Feature;

use App\Models\{Article, Media};
use Database\Seeders\{EditorialSeeder, NewsBatchSeeder, NewsExpansionSeeder};
use Tests\TestCase;

class NewsBatchTest extends TestCase
{
    public function test_news_import_is_sourced_balanced_and_repeatable(): void
    {
        $this->seed(EditorialSeeder::class);
        $media = Media::create(['name' => 'illustration.webp', 'path' => 'illustration.webp', 'type' => 'Image', 'alt' => 'Photographie d’illustration', 'width' => 1600, 'height' => 900]);
        $items = json_decode(file_get_contents(database_path('data/news-batch-2026-11-26.json')), true, 512, JSON_THROW_ON_ERROR);
        Article::whereIn('slug', array_column($items, 'cover_from'))->update(['cover_id' => $media->id]);
        $before = Article::count();
        $this->seed(NewsBatchSeeder::class);
        $this->assertSame($before + count($items), Article::count());
        $articles = Article::with('rubrique')->whereIn('slug', array_column($items, 'slug'))->get();
        $this->assertCount(6, $articles->groupBy('rubrique.slug'));
        foreach ($articles->groupBy('rubrique.slug') as $group) $this->assertCount(2, $group);
        foreach ($articles as $article) {
            $this->assertTrue($article->isLive());
            $this->assertSame($media->id, $article->cover_id);
            $this->assertNotEmpty($article->sources);
            $this->assertGreaterThanOrEqual(150, $article->wordCount());
            $this->get($article->url())->assertOk();
        }
        $first = $articles->first();
        $first->update(['title' => 'Titre corrigé par la rédaction']);
        $this->seed(NewsBatchSeeder::class);
        $this->assertSame($before + count($items), Article::count());
        $this->assertSame('Titre corrigé par la rédaction', $first->fresh()->title);
    }

    public function test_expansion_adds_48_recent_sourced_articles_per_rubrique(): void
    {
        $this->seed(EditorialSeeder::class);
        $media = Media::create(['name' => 'illustration.webp', 'path' => 'illustration.webp', 'type' => 'Image', 'alt' => 'Photographie d’illustration', 'width' => 1600, 'height' => 900]);
        Article::query()->update(['cover_id' => $media->id]);
        $this->seed(NewsBatchSeeder::class);
        $before = Article::count();
        $this->seed(NewsExpansionSeeder::class);
        $this->assertSame($before + 288, Article::count());
        $added = Article::with('rubrique')->latest('id')->take(288)->get();
        foreach ($added->groupBy('rubrique.slug') as $group) $this->assertCount(48, $group);
        $this->assertCount(6, $added->groupBy('rubrique.slug'));
        $this->assertTrue($added->every(fn ($a) => $a->isLive() && $a->published_at->year === 2026 && $a->wordCount() >= 150));
        $this->get($added->first()->url())->assertOk();
        $this->seed(NewsExpansionSeeder::class);
        $this->assertSame($before + 288, Article::count());
    }
}
