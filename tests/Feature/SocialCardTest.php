<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Media;
use App\Services\SocialCard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SocialCardTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_each_format_has_its_size_with_or_without_photo(): void
    {
        Storage::fake('public');
        $a = Article::published()->first();
        $a->update(['cover_id' => null]);
        foreach (SocialCard::FORMATS as $f => [, $w, $h]) {
            $this->assertSame([$w, $h, IMAGETYPE_JPEG], array_slice(getimagesize(app(SocialCard::class)->forArticle($a->fresh(), $f)), 0, 3));
        }
        $im = imagecreatetruecolor(1600, 1000);
        ob_start(); imagewebp($im, null, 80);
        Storage::disk('public')->put('medias/s.webp', ob_get_clean());
        $a->update(['cover_id' => Media::create(['name' => 's.webp', 'path' => 'medias/s.webp', 'type' => 'Image', 'mime' => 'image/webp', 'size' => 1, 'width' => 1600, 'height' => 1000, 'variants' => []])->id]);
        $file = app(SocialCard::class)->forArticle($a->fresh(), 'story');
        $this->assertSame([1080, 1920], array_slice(getimagesize($file), 0, 2));
        $this->assertCount(1, glob(dirname($file).'/'.$a->id.'-story-*.jpg')); // l'ancienne version est supprimée
    }

    public function test_admin_sees_and_downloads_the_visuals(): void
    {
        Storage::fake('public');
        $a = Article::published()->first();
        $this->actingAs($this->admin());
        $this->get(route('admin.articles.edit', $a->id))->assertOk()->assertSee('Visuels réseaux sociaux')->assertSee(route('admin.articles.social', [$a->id, 'carre'], false), false);
        $this->get(route('admin.articles.social', [$a->id, 'portrait']))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get(route('admin.articles.social', [$a->id, 'carre', 'dl' => 1]))->assertOk()->assertDownload();
        $this->get('/admin/articles/'.$a->id.'/visuel/inconnu.jpg')->assertNotFound();
        auth()->logout();
        $this->get(route('admin.articles.social', [$a->id, 'carre']))->assertRedirect();
    }
}
