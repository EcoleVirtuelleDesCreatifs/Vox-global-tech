<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Article;
use App\Models\User;
use App\Services\MediaUploader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class PublishingTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function payload(Article $a, array $over = []): array
    {
        return $over + ['title' => 'Une innovation ivoirienne', 'chapo' => 'Le chapeau de cet article est en français.', 'text' => 'Un texte complet en français pour vérifier la publication.',
            'type' => 'article', 'rubrique_id' => $a->rubrique_id, 'date' => now()->addDay()->format('Y-m-d'), 'time' => '13:00', 'action' => 'publish'];
    }

    public function test_publish_now_ignores_the_planned_date(): void
    {
        $admin = User::where('role', 'Administrateur')->first();
        $a = Article::first();
        $a->update(['status' => 'brouillon', 'published_at' => now()->addDay()]);
        $this->actingAs($admin)->get(route('admin.articles.edit', $a->id))->assertSee('Publier maintenant')->assertSee('Programmer');
        $this->put(route('admin.articles.update', $a->id), $this->payload($a))->assertSessionHasNoErrors();
        $this->assertSame('programmé', $a->fresh()->status);
        $this->put(route('admin.articles.update', $a->id), $this->payload($a, ['action' => 'publish_now', 'seo_description' => str_repeat('é', 250)]))->assertSessionHasNoErrors();
        $this->assertTrue($a->fresh()->isLive());
    }

    public function test_a_broken_log_does_not_block_publishing(): void
    {
        $admin = User::where('role', 'Administrateur')->first();
        $a = Article::first();
        ActivityLog::creating(fn () => throw new \RuntimeException('journal en panne'));
        $this->actingAs($admin)->put(route('admin.articles.update', $a->id), $this->payload($a, ['action' => 'publish_now']))->assertRedirect();
        $this->assertTrue($a->fresh()->isLive());
        ActivityLog::flushEventListeners();
    }

    public function test_error_page_shows_the_cause_to_administrators_only(): void
    {
        config(['app.debug' => false]);
        Route::middleware('web')->get('/panne', fn () => \DB::table('table_absente')->where('x', 'donnee-privee')->get());
        $this->get('/panne')->assertStatus(500)->assertDontSee('table_absente');
        $this->actingAs(User::where('role', 'Administrateur')->first())->get('/panne')->assertStatus(500)->assertSee('table_absente')->assertSee('migrate --force')->assertDontSee('donnee-privee');
    }

    public function test_huge_photo_is_not_decoded(): void
    {
        $f = tempnam(sys_get_temp_dir(), 'png');
        $png = fn ($w, $h) => "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.pack('NN', $w, $h)."\x08\x02\0\0\0".pack('N', 0);
        $old = ini_get('memory_limit');
        ini_set('memory_limit', '256M');
        file_put_contents($f, $png(20000, 20000));
        $this->assertFalse(MediaUploader::fitsInMemory($f));
        file_put_contents($f, $png(1600, 1000));
        $this->assertTrue(MediaUploader::fitsInMemory($f));
        ini_set('memory_limit', $old);
        unlink($f);
    }
}
