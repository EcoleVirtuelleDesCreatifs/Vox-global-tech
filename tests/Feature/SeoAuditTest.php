<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\User;
use App\Support\SiteCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class SeoAuditTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_www_redirects_to_the_single_address(): void
    {
        config(['app.url' => 'https://voxtechglobal.com']);
        $this->get('http://www.voxtechglobal.com/rubrique/talents?page=2')->assertStatus(301)->assertRedirect('https://voxtechglobal.com/rubrique/talents?page=2');
    }

    public function test_published_password_is_refused(): void
    {
        $u = User::where('role', 'Administrateur')->first();
        $leak = 'VoxTech'.'@'.'2026';
        $u->forceFill(['password' => $leak])->save();
        $this->post(route('admin.login.post'), ['email' => $u->email, 'password' => $leak])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->artisan('vox:mot-de-passe')->expectsQuestion('Adresse e-mail du compte', $u->email)
            ->expectsQuestion('Nouveau mot de passe (8 caractères minimum, avec lettres et chiffres)', 'Nouveau2027')
            ->expectsQuestion('Confirmez le mot de passe', 'Nouveau2027')->assertExitCode(0);
        $this->post(route('admin.login.post'), ['email' => $u->email, 'password' => 'Nouveau2027'])->assertRedirect(route('admin.dashboard'));
    }

    public function test_noindex_article_stays_readable_but_leaves_google(): void
    {
        $a = Article::published()->first();
        $a->update(['noindex' => true, 'event_date' => '2026-03-12']);
        SiteCache::flush();
        $this->get($a->url())->assertOk()->assertSee('noindex, follow')->assertSee('Information du');
        $this->get('/sitemaps/articles.xml')->assertOk()->assertDontSee($a->url().'<', false);
        $this->get('/feed')->assertDontSee($a->url().'<', false);
        $this->actingAs(User::where('role', 'Administrateur')->first())->get(route('admin.articles', ['statut' => 'noindex']))->assertSee($a->title)->assertSee('Masqué de Google');
        $form = ['title' => $a->title, 'chapo' => $a->chapo, 'text' => $a->bodyToText(), 'type' => $a->type, 'rubrique_id' => $a->rubrique_id, 'date' => $a->published_at->format('Y-m-d'), 'time' => '08:00', 'action' => 'publish', 'event_date' => '2026-03-12'];
        $this->put(route('admin.articles.update', $a->id), $form + ['indexable' => '0'])->assertSessionHasNoErrors();
        $this->assertTrue($a->fresh()->noindex);
        $this->put(route('admin.articles.update', $a->id), $form + ['indexable' => '1'])->assertSessionHasNoErrors();
        $this->assertFalse($a->fresh()->noindex);
        $this->assertSame('2026-03-12', $a->fresh()->event_date->toDateString());
    }

    public function test_sub_sections_have_clean_addresses(): void
    {
        $a = Article::published()->whereNotNull('sub')->first();
        $r = $a->rubrique;
        $url = $r->subUrl($a->sub);
        $this->assertStringNotContainsString('?', $url);
        $this->get($r->url().'?sous='.urlencode($a->sub))->assertStatus(301)->assertRedirect($url);
        $this->get($url)->assertOk()->assertSee('<link rel="canonical" href="'.$url.'">', false)->assertSee($a->title);
        $this->get($r->url().'/inconnue')->assertNotFound();
    }

    public function test_descriptions_end_on_a_full_sentence(): void
    {
        $s = Article::summary('Une première phrase qui présente clairement le sujet traité par cet article de presse. Une seconde phrase plus longue ajoute des éléments de contexte, des chiffres et des noms que Google couperait.');
        $this->assertSame('Une première phrase qui présente clairement le sujet traité par cet article de presse.', $s);
    }

    public function test_founder_link_is_disclosed(): void
    {
        $a = Article::published()->first();
        $a->update(['chapo' => 'Un programme de l’École Virtuelle des Créatifs.']);
        $this->get($a->url())->assertSee('est à l’origine de VOX TECH GLOBAL', false);
    }

    public function test_cached_page_keeps_forms_counts_and_freshness(): void
    {
        config(['vox.page_cache' => true]);
        Cache::store('file')->flush();
        $a = Article::published()->first();
        $path = parse_url($a->url(), PHP_URL_PATH);
        $this->get($path)->assertOk()->assertHeaderMissing('X-Vox-Cache');
        $this->flushSession();
        $html = $this->get($path.'?fbclid=abc')->assertOk()->assertHeader('X-Vox-Cache', 'oui')->getContent();
        $this->assertStringContainsString('value="'.csrf_token().'"', $html);
        $this->assertStringNotContainsString('jeton-formulaire', $html);
        $this->get($path.'?tri=populaires')->assertHeaderMissing('X-Vox-Cache');
        $a->update(['title' => 'Titre corrigé par la rédaction']);
        SiteCache::flush();
        $this->get($path)->assertHeaderMissing('X-Vox-Cache')->assertSee('Titre corrigé par la rédaction');
        $this->actingAs(User::where('role', 'Administrateur')->first())->get($path)->assertHeaderMissing('X-Vox-Cache');
        Cache::store('file')->flush();
    }
}
