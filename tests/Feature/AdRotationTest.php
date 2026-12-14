<?php

namespace Tests\Feature;

use App\Mail\VoxMail;
use App\Models\{AdSlot, Campaign};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Mail, Storage};
use Tests\TestCase;

class AdRotationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Mail::fake();
        Campaign::query()->delete();
        $this->setSetting(['ads_on' => true]);
    }

    private function payload(array $over = []): array
    {
        return array_merge(['advertiser' => 'Wave', 'slot' => 'leaderboard', 'format' => 'image', 'alt' => 'Envoyez de l’argent sans frais', 'weight' => 5,
            'url' => 'https://www.wave.com', 'starts_on' => now()->format('Y-m-d'), 'ends_on' => now()->addDays(20)->format('Y-m-d'),
            'image' => UploadedFile::fake()->image('wave.png', 1456, 180)], $over);
    }

    public function test_image_and_gif_creatives_are_stored_and_several_advertisers_share_a_slot(): void
    {
        $this->actingAs($this->admin());
        $this->post(route('admin.ads.store'), $this->payload(['advertiser_email' => 'pub@wave.test']))->assertRedirect(route('admin.ads'))->assertSessionHas('ok');
        $this->post(route('admin.ads.store'), $this->payload(['advertiser' => 'Orange', 'format' => 'gif', 'image' => UploadedFile::fake()->image('o.gif', 728, 90)]))->assertSessionHas('ok');
        $this->post(route('admin.ads.store'), $this->payload(['advertiser' => 'Djamo', 'format' => 'texte', 'title' => 'Votre carte bancaire en 5 minutes', 'image' => null]))->assertSessionHas('ok');

        $this->assertSame(3, Campaign::running()->where('slot', 'leaderboard')->count());
        $wave = Campaign::where('advertiser', 'Wave')->first();
        $this->assertStringEndsWith('.webp', $wave->image_path);
        $this->assertSame([1456, 180], [$wave->image_width, $wave->image_height]);
        Storage::disk('public')->assertExists($wave->image_path);
        $this->assertStringEndsWith('.gif', Campaign::where('advertiser', 'Orange')->value('image_path'));
        Mail::assertSent(VoxMail::class, fn ($m) => $m->hasTo('pub@wave.test') && str_contains($m->mailSubject, 'programmée'));

        auth()->logout();
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('data-ad-rotate="8"', $html);
        $this->assertSame(3, substr_count($html, 'class="ad-slide"'));
        $this->assertStringContainsString($wave->imageUrl(), $html);
        $this->assertStringContainsString('rel="sponsored noopener"', $html);
        $this->assertSame(1, Campaign::where('slot', 'leaderboard')->sum('impressions'));
    }

    public function test_creative_with_wrong_proportions_is_rejected(): void
    {
        $this->actingAs($this->admin());
        $this->post(route('admin.ads.store'), $this->payload(['image' => UploadedFile::fake()->image('carre.png', 600, 600)]))->assertSessionHasErrors('image');
        $this->post(route('admin.ads.store'), $this->payload(['image' => null]))->assertSessionHasErrors(['image']);
        $this->post(route('admin.ads.store'), $this->payload(['alt' => '']))->assertSessionHasErrors(['alt']);
        $this->assertSame(0, Campaign::count());
    }

    public function test_rotation_settings_order_and_limit_are_applied(): void
    {
        $this->actingAs($this->admin());
        $this->put(route('admin.ads.slot', 'pave'), ['rotation_seconds' => 12, 'rotation_order' => 'priorite', 'max_ads' => 2])->assertSessionHas('ok');
        foreach ([2, 9, 5] as $w) Campaign::create(['advertiser' => 'A'.$w, 'slot' => 'pave', 'format' => 'texte', 'title' => 'Annonce '.$w, 'weight' => $w, 'active' => true,
            'starts_on' => now()->subDay(), 'ends_on' => now()->addDay()]);
        $slot = AdSlot::find('pave');
        $this->assertSame(12, $slot->rotation_seconds);
        $this->assertSame([9, 5], $slot->arrange(Campaign::running()->where('slot', 'pave')->get())->pluck('weight')->all());

        auth()->logout();
        $html = $this->get(\App\Models\Article::published()->first()->url())->assertOk()->getContent();
        $this->assertStringContainsString('data-ad-rotate="12"', $html);
        $this->assertStringContainsString('Annonce 9', $html);
        $this->assertStringNotContainsString('Annonce 2', $html);
    }

    public function test_rotated_impressions_are_counted_once_and_capped_campaigns_stop(): void
    {
        $c = Campaign::create(['advertiser' => 'Cap', 'slot' => 'pave', 'format' => 'texte', 'title' => 'Plafonnée', 'active' => true, 'max_impressions' => 2, 'impressions' => 1,
            'starts_on' => now()->subDay(), 'ends_on' => now()->addDay()]);
        $this->post(route('campaign.view'), ['c' => $c->id])->assertNoContent();
        $this->post(route('campaign.view'), ['c' => $c->id])->assertNoContent();
        $this->assertSame(2, $c->fresh()->impressions);
        $this->assertFalse(Campaign::running()->whereKey($c->id)->exists());
    }

    public function test_editing_replaces_creative_and_deleting_removes_files(): void
    {
        $this->actingAs($this->admin());
        $this->post(route('admin.ads.store'), $this->payload());
        $c = Campaign::firstOrFail();
        $old = $c->image_path;
        $this->get(route('admin.ads.edit', $c))->assertOk()->assertSee('Modifier la campagne');
        $this->put(route('admin.ads.update', $c), $this->payload(['advertiser' => 'Wave CI', 'image' => UploadedFile::fake()->image('n.jpg', 1456, 180)]))->assertSessionHas('ok');
        $c->refresh();
        $this->assertSame('Wave CI', $c->advertiser);
        Storage::disk('public')->assertMissing($old);
        $this->put(route('admin.ads.update', $c), $this->payload(['image' => null, 'alt' => 'Nouveau texte']))->assertSessionHas('ok');
        $this->assertSame('Nouveau texte', $c->fresh()->alt);
        $this->delete(route('admin.ads.destroy', $c))->assertSessionHas('ok');
        Storage::disk('public')->assertMissing($c->image_path);
    }

    public function test_broadcast_switch_controls_display_on_the_site(): void
    {
        Campaign::create(['advertiser' => 'EVC', 'slot' => 'leaderboard', 'format' => 'texte', 'title' => 'Inscriptions ouvertes', 'active' => true,
            'starts_on' => now(), 'ends_on' => now()->addDays(5)]);
        $this->actingAs($this->admin());
        $this->put(route('admin.ads.broadcast'), ['on' => 0])->assertSessionHas('ok');
        $this->get(route('admin.ads'))->assertSee('Activer la diffusion');
        auth()->logout();
        $this->get('/')->assertDontSee('Inscriptions ouvertes');
        $this->actingAs($this->admin())->put(route('admin.ads.broadcast'), ['on' => 1])->assertSessionHas('ok');
        auth()->logout();
        $this->get('/')->assertSee('Inscriptions ouvertes');
    }

    public function test_admin_pages_render_and_emails_use_the_styled_theme(): void
    {
        $this->actingAs($this->admin())->get(route('admin.ads'))->assertOk()->assertSee('Rotation : 8 s', false)->assertSee('Nouvelle campagne');
        $this->get(route('admin.ads.create', ['emplacement' => 'billboard']))->assertOk()->assertSee('GIF animé')->assertSee('data-ad-form', false);

        $html = (new VoxMail('Sujet', 'Titre', ['Bonjour'], ['label' => 'Ouvrir', 'url' => 'https://exemple.test'], [], [['Clics', '12']]))->render();
        $this->assertStringContainsString('background-color: #D3141B', $html);
        $this->assertStringContainsString('class="kv"', $html);
        $this->assertStringNotContainsString('<thead>', $html);
        $this->assertStringNotContainsString('x-mail', $html);
    }
}
