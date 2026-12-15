<?php

namespace Tests\Feature;

use App\Models\{Article, Media};
use App\Services\MediaUploader;
use Database\Seeders\{EditorialImageSeeder, EditorialSeeder};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Cache, Http, Storage};
use Tests\TestCase;

class EditorialImagesTest extends TestCase
{
    public function test_import_adds_licensed_responsive_images_without_overwriting_covers(): void
    {
        Storage::fake('public');
        Http::preventStrayRequests();
        $photo = UploadedFile::fake()->image('illustration.jpg', 1600, 900);
        Http::fake(['images.unsplash.com/*' => Http::response($photo->get(), 200, ['Content-Type' => 'image/jpeg'])]);
        $this->seed(EditorialSeeder::class);
        $this->seed(EditorialImageSeeder::class);
        $images = json_decode(file_get_contents(database_path('data/editorial-images.json')), true);
        $count = Media::count();
        foreach ($images as $image) {
            $article = Article::where('slug', $image['slug'])->sole();
            $media = $article->cover;
            $this->assertNotNull($media);
            $this->assertSame('image/webp', $media->mime);
            $this->assertSame($image['alt'], $media->alt);
            $this->assertSame('Unsplash License', $media->license);
            $this->assertLessThanOrEqual(65, mb_strlen($article->seo_title));
            Storage::disk('public')->assertExists($media->path);
            foreach ($media->variants as $width => $path) {
                Storage::disk('public')->assertExists($path);
                $this->assertSame((int) $width, getimagesize(Storage::disk('public')->path($path))[0]);
            }
            $this->get($article->url())->assertOk()->assertSee('srcset=', false)
                ->assertSee($image['credit'])->assertSee($image['caption'])
                ->assertSee('<meta property="og:image" content="'.\App\Services\OgImage::shareUrl($article->fresh(['cover', 'rubrique'])).'">', false);
        }
        $this->seed(EditorialImageSeeder::class);
        $this->assertSame($count, Media::count());
        Http::assertSentCount(10);
        // Les articles de démonstration, datés d'hier, ne doivent pas masquer les contenus importés
        Article::whereNotIn('slug', array_column($images, 'slug'))->update(['is_featured' => false]);
        \App\Support\SiteCache::flush();
        $this->get('/')->assertOk()->assertSee('hs-photo', false);
        $this->get('/sitemaps/articles.xml')->assertOk()->assertSee($media->url());
    }

    public function test_backoffice_saves_image_metadata_and_invalidates_public_cache(): void
    {
        Storage::fake('public');
        $media = app(MediaUploader::class)->store(UploadedFile::fake()->image('cover.jpg', 1600, 900));
        Cache::put('vox.home', ['stale']);
        $data = ['alt' => 'Atelier de développement', 'credit' => 'Photographe de test',
            'source_url' => 'https://unsplash.com/photos/YBWetDP6Q8E', 'license' => 'Unsplash License',
            'caption' => 'Photo d’illustration, sans lien avec les personnes citées.'];
        $this->actingAs($this->admin())->put(route('admin.media.update', $media), $data)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame($data['credit'], $media->fresh()->credit);
        $this->assertNull(Cache::get('vox.home'));
        $this->get(route('admin.media', ['m' => $media->id]))->assertOk()->assertSee($data['credit']);
        $this->put(route('admin.media.update', $media), ['source_url' => 'javascript:alert(1)'])->assertSessionHasErrors('source_url');
    }

    public function test_portrait_uploads_are_limited_on_both_axes(): void
    {
        Storage::fake('public');
        $media = app(MediaUploader::class)->store(UploadedFile::fake()->image('portrait.jpg', 1600, 2400));
        $this->assertLessThanOrEqual(2000, max($media->width, $media->height));
        $this->assertStringContainsString('480w', $media->srcset());
        $this->assertStringContainsString('960w', $media->srcset());
    }
}
