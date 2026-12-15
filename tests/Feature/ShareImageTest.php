<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Media;
use App\Services\OgImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ShareImageTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_shared_article_sends_a_light_jpg(): void
    {
        Storage::fake('public');
        $im = imagecreatetruecolor(1600, 1200);
        for ($i = 0; $i < 60000; $i++) imagefilledrectangle($im, $x = random_int(0, 1600), $y = random_int(0, 1200), $x + 6, $y + 6, random_int(0, 0xFFFFFF));
        ob_start(); imagewebp($im, null, 90);
        Storage::disk('public')->put('medias/t.webp', ob_get_clean());
        $a = Article::published()->first();
        $before = OgImage::shareUrl($a->load('cover', 'rubrique'));
        $a->update(['cover_id' => Media::create(['name' => 't.webp', 'path' => 'medias/t.webp', 'type' => 'Image', 'mime' => 'image/webp', 'size' => 1, 'width' => 1600, 'height' => 1200, 'variants' => []])->id]);
        $url = OgImage::shareUrl($a->fresh(['cover', 'rubrique']));
        $this->assertNotSame($before, $url);
        $this->get($a->url())->assertOk()->assertSee('<meta property="og:image" content="'.$url.'">', false)->assertSee('image/jpeg');
        $res = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $file = $res->baseResponse->getFile()->getPathname();
        $this->assertSame([1200, 630, IMAGETYPE_JPEG], array_slice(getimagesize($file), 0, 3));
        $this->assertLessThanOrEqual(OgImage::MAX_BYTES, filesize($file));
    }

    public function test_article_without_cover_gets_a_branded_card_and_drafts_stay_private(): void
    {
        Storage::fake('public');
        $a = Article::published()->first();
        $a->update(['cover_id' => null]);
        $url = OgImage::shareUrl($a->fresh(['rubrique']));
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $a->update(['status' => 'brouillon']);
        $this->get($url)->assertNotFound();
    }
}
