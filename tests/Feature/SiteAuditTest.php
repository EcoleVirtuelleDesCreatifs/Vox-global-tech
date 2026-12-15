<?php

namespace Tests\Feature;

use App\Models\{Article, Media, Theme};
use App\Support\{Seo, SiteCache};
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SiteAuditTest extends TestCase
{
    public function test_home_keeps_all_rubriques_when_one_has_many_new_articles(): void
    {
        $article = Article::published()->firstOrFail();
        $row = $article->getAttributes();
        unset($row['id']);
        $row['rubrique_id'] = \App\Models\Rubrique::where('slug', 'campus')->sole()->id;
        $row['published_at'] = now()->subMinute()->toDateTimeString();
        $rows = [];
        for ($i = 0; $i < 155; $i++) $rows[] = array_merge($row, ['slug' => 'campus-volume-'.$i]);
        Article::insert($rows);
        SiteCache::flush();
        $this->get('/')->assertOk();
        $home = \Illuminate\Support\Facades\Cache::get('vox.home');
        foreach (['talents', 'innovations', 'flash', 'startups', 'campus'] as $section) {
            $this->assertNotEmpty($home[$section], $section);
        }
        $this->assertNotNull($home['decryptFeature']);
    }

    public function test_collective_newsroom_is_not_presented_as_a_person(): void
    {
        $author = \App\Models\Author::create(['slug' => 'redaction-vox-tech-global', 'name' => 'La rédaction VOX TECH GLOBAL']);
        $this->assertSame('Organization', app(Seo::class)->person($author)['@type']);
    }

    public function test_long_titles_stay_readable_and_short_ones_carry_the_media_name(): void
    {
        $seo = app(Seo::class)->title(str_repeat('Innovation africaine ', 8));
        $this->assertLessThanOrEqual(91, mb_strlen($seo->finalTitle()));
        $this->assertSame('Titre court | '.setting('name'), app(Seo::class)->title('Titre court')->finalTitle());
        $long = 'À Oran, 29 pays africains fixent un calendrier pour transformer la formation';
        $this->assertSame($long, app(Seo::class)->title($long)->finalTitle());
    }

    public function test_public_article_does_not_load_each_cover_separately(): void
    {
        $media = Media::create(['name' => 'audit.webp', 'path' => 'audit.webp', 'type' => 'Image', 'width' => 1600, 'height' => 900]);
        Article::published()->update(['cover_id' => $media->id]);
        $article = Article::published()->firstOrFail();
        SiteCache::flush();
        DB::enableQueryLog();
        $this->get($article->url())->assertOk();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $individual = array_filter($queries, fn ($q) => preg_match('/from ["`]?media["`]? where ["`]?media["`]?\.["`]?id["`]? = /i', $q['query']));
        $this->assertCount(0, $individual, 'Les couvertures doivent être chargées ensemble, y compris dans le méga-menu.');
    }

    public function test_paginated_theme_has_a_self_referencing_canonical(): void
    {
        $theme = Theme::firstOrFail();
        Article::published()->update(['theme_id' => $theme->id]);
        $response = $this->get(route('theme', [$theme, 'page' => 2]));
        $response->assertOk()->assertSee('<link rel="canonical" href="'.route('theme', [$theme, 'page' => 2]).'">', false);
    }

    public function test_filter_links_use_current_state_instead_of_button_attributes(): void
    {
        $this->get(route('rubrique', \App\Models\Rubrique::firstOrFail()))->assertOk()
            ->assertDontSee('aria-pressed=', false)->assertSee('aria-current="true"', false);
        $this->get(route('bibliotheque'))->assertOk()->assertDontSee('aria-pressed=', false);
    }

    public function test_feeds_use_the_real_cover_image(): void
    {
        $media = Media::create(['name' => 'feed.webp', 'path' => 'feed.webp', 'type' => 'Image', 'mime' => 'image/webp', 'width' => 1600, 'height' => 900]);
        Article::published()->update(['cover_id' => $media->id]);
        $this->get(route('feed'))->assertOk()->assertSee($media->url())->assertSee('type="image/webp"', false);
        $this->get(route('feed.json'))->assertOk()->assertJsonPath('items.0.image', $media->url());
    }

    public function test_commercial_and_inactive_users_cannot_preview_drafts(): void
    {
        $draft = Article::where('status', 'brouillon')->firstOrFail();
        $this->actingAs($this->userWithRole('Commercial'))->get($draft->url())->assertNotFound();
        $admin = $this->admin();
        $admin->update(['active' => false]);
        $this->actingAs($admin)->get($draft->url())->assertNotFound();
    }
}
