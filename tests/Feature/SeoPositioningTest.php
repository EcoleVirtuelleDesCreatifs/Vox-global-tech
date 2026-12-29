<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Services\InternalLinks;
use App\Support\Countries;
use App\Support\SiteCache;
use Tests\TestCase;

class SeoPositioningTest extends TestCase
{
    public function test_country_pages_exist_only_for_covered_countries(): void
    {
        Article::query()->update(['country' => null]);
        $a = Article::indexable()->take(4)->get();
        foreach ([0 => 'Côte d\'Ivoire', 1 => 'Côte d’Ivoire', 2 => 'Sénégal, Côte d’Ivoire', 3 => 'France'] as $i => $c) $a[$i]->update(['country' => $c]);
        SiteCache::flush();
        $this->get('/pays')->assertOk()->assertSee('Sénégal')->assertDontSee('/pays/france');
        $this->get('/pays/cote-d-ivoire')->assertOk()->assertSee('La tech en Côte d’Ivoire')->assertSee('3 articles')->assertDontSee('noindex, follow')->assertSee('<title>Tech en Côte d’Ivoire', false);
        $this->get('/pays/senegal')->assertOk()->assertSee('noindex, follow');
        $this->get('/pays/france')->assertNotFound();
        $this->get('/pays/togo')->assertNotFound();
        $this->get('/sitemaps/taxonomies.xml')->assertSee('/pays/cote-d-ivoire<', false)->assertDontSee('/pays/senegal<', false);
        $this->get($a[0]->url())->assertSee('href="'.Countries::url('cote-d-ivoire').'"', false);
    }

    public function test_links_are_added_once_and_never_inside_a_brand_or_a_link(): void
    {
        Article::query()->update(['country' => null]);
        foreach (Article::indexable()->take(3)->get() as $a) $a->update(['country' => 'Maroc']);
        SiteCache::flush();
        $u = Countries::url('maroc');
        $go = fn ($h) => app()->make(InternalLinks::class)->apply($h);
        foreach (['<p>Maroc Telecom avance.</p>', '<p>Selon Orange Maroc, tout va.</p>', '<p><a href="https://x.test">Le Maroc</a></p>', '<p title="Maroc">Rien</p>', '<p>Pro-Maroc</p>'] as $h) $this->assertSame($h, $go($h));
        $this->assertSame('<p>Maroc Telecom, au <a href="'.$u.'">Maroc</a>. Le Maroc avance.</p>', str_replace('x', 'x', $go('<p>Maroc Telecom, au Maroc. Le Maroc avance.</p>')));
    }

    public function test_changed_and_merged_addresses_are_redirected(): void
    {
        [$a, $b] = Article::published()->take(2)->get();
        $old = $a->url();
        $a->update(['slug' => 'nouvelle-adresse']);
        $this->get($old)->assertStatus(301)->assertRedirect('/article/nouvelle-adresse');
        $b->update(['title' => $a->title]);
        $this->actingAs($this->admin())->get('/admin/referencement')->assertOk()->assertSee('Doublons');
        $this->post('/admin/referencement/doublon', ['garder' => $b->id, 'retirer' => $a->id])->assertSessionHas('ok');
        auth()->logout();
        $this->get('/article/nouvelle-adresse')->assertStatus(301)->assertRedirect($b->url());
        $this->get($old)->assertStatus(301)->assertRedirect($b->url());
        $a->fresh()->update(['status' => 'publié']);
        SiteCache::flush();
        $this->get('/article/nouvelle-adresse')->assertOk();
        $this->get('/article/inconnue')->assertNotFound();
        $this->actingAs($this->userWithRole('Contributeur'))->get('/admin/referencement')->assertDontSee('À améliorer en priorité');
    }

    public function test_sources_lose_tracking_and_duplicates(): void
    {
        $a = Article::published()->first();
        $a->sources = ['BOCRA — https://bocra.test/news?utm_source=chatgpt.com', 'BOCRA, https://bocra.test/news', '[Rapport](https://r.test/a?id=3&utm_medium=x#p)', 'Entretien avec A. Diop', 'https://www.seul.test/x'];
        $this->assertSame([['name' => 'BOCRA', 'url' => 'https://bocra.test/news'], ['name' => 'Rapport', 'url' => 'https://r.test/a?id=3#p'], ['name' => 'Entretien avec A. Diop', 'url' => null], ['name' => 'seul.test', 'url' => 'https://www.seul.test/x']], $a->sourceList());
        $a->save();
        SiteCache::flush();
        $this->get($a->url())->assertOk()->assertDontSee('chatgpt.com')->assertSee('href="https://bocra.test/news"', false);
        $this->assertSame('Vraiment ? https://a.test/?q=1 et https://b.test', Article::stripTracking('Vraiment ? https://a.test/?utm_source=x&q=1 et https://b.test?fbclid=9'));
    }

    public function test_addresses_are_never_cut_inside_a_word(): void
    {
        $this->assertSame('cote-ivoire-artci-sensibilise-les-jeunes', Article::uniqueSlug('Côte d’Ivoire : l\'ARTCI sensibilise les jeunes'));
        $s = Article::uniqueSlug('RD Congo : le gouvernement ambitionne 3 000 sites télécoms en zones rurales d’ici 2030');
        $this->assertSame('rd-congo-le-gouvernement-ambitionne-3-000-sites-telecoms-en-zones', $s);
        $this->assertStringContainsString('conte', Article::uniqueSlug('Un conte'));
    }

    public function test_article_shows_a_close_article_in_the_text(): void
    {
        Article::query()->update(['tags' => null, 'country' => null, 'theme_id' => null]);
        [$a, $b] = Article::published()->take(2)->get();
        $p = fn ($n) => implode("\n\n", array_fill(0, $n, 'Un paragraphe utile.'));
        $a->update(['tags' => ['Wave', 'Mobile money'], 'body' => Article::textToBody($p(6))]);
        $b->update(['tags' => ['wave', 'mobile money'], 'title' => 'Wave grandit encore']);
        SiteCache::flush();
        $this->assertSame($b->id, app(InternalLinks::class)->related($a->fresh())->first()->id);
        $this->get($a->url())->assertOk();
        $b->update(['rubrique_id' => \App\Models\Rubrique::where('id', '!=', $a->rubrique_id)->value('id')]); // hors de « À lire ensuite »
        SiteCache::flush();
        $this->get($a->url())->assertSeeInOrder(['Un paragraphe utile', 'À lire aussi', 'Wave grandit encore', 'Un paragraphe utile']);
        $this->actingAs($this->admin())->get('/admin/articles/'.$a->id)->assertOk()->assertSee('Contenu court');
    }

    public function test_publication_gets_a_cover_and_a_formatted_text(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $this->actingAs($this->admin());
        $d = ['_pub' => 'n', 'title' => 'Livre test', 'type' => 'Livre', 'color' => 'ink', 'description' => "Un livre **utile**.\n\n## Pour qui ?\n\n- Débutants\n\n<script>alert(1)</script>"];
        $this->post('/admin/bibliotheque', $d + ['cover_file' => \Illuminate\Http\UploadedFile::fake()->image('c.jpg', 900, 1200)])->assertSessionHasNoErrors();
        $p = \App\Models\Publication::where('title', 'Livre test')->sole();
        $this->assertSame('Couverture : Livre test', $p->cover->alt);
        $this->get('/admin/bibliotheque')->assertOk()->assertSee('data-writing-editor', false)->assertSee($p->cover->url(), false);
        $this->get($p->url())->assertOk()->assertSee('<strong>utile</strong>', false)->assertSee('<h2>Pour qui ?</h2>', false)->assertSee($p->cover->url(), false)->assertDontSee('<script>alert', false)->assertDontSee('content="Un livre **', false);
        $this->get('/bibliotheque')->assertSee($p->cover->url(), false);
        $this->put('/admin/bibliotheque/'.$p->id, ['_pub' => $p->id, 'cover_file' => \Illuminate\Http\UploadedFile::fake()->create('x.pdf', 5)] + $d)->assertSessionHasErrors('cover_file');
        $this->put('/admin/bibliotheque/'.$p->id, ['remove_cover' => 1] + $d)->assertSessionHasNoErrors();
        $this->assertNull($p->fresh()->cover_id);
        $this->get($p->url())->assertOk()->assertSee('c-title', false);
    }

    public function test_library_stages_each_book_in_its_cover_colour(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $make = function (string $t, callable $draw, string $on) {
            $im = imagecreatetruecolor(300, 400);
            $draw($im);
            ob_start(); imagepng($im); $f = $t.'.png';
            \Illuminate\Support\Facades\Storage::disk('public')->put($f, ob_get_clean());
            $m = \App\Models\Media::create(['name' => $t, 'path' => $f, 'type' => 'Image', 'width' => 300, 'height' => 400]);

            return \App\Models\Publication::create(['slug' => $t, 'title' => $t, 'type' => 'Livre', 'published_on' => $on, 'cover_id' => $m->id, 'color' => 'ink', 'description' => 'Un **bon** livre.', 'toc' => ['A', 'B', 'C', 'D', 'E'], 'price' => 25000]);
        };
        \App\Models\Publication::query()->delete();
        $red = $make('mise-en-scene', function ($im) { imagefill($im, 0, 0, imagecolorallocate($im, 140, 26, 17)); imagefilledrectangle($im, 60, 80, 240, 340, imagecolorallocate($im, 240, 240, 240)); }, '2026-12-01');
        $white = $make('couverture-seule', fn ($im) => imagefill($im, 0, 0, imagecolorallocate($im, 250, 250, 250)), '2026-11-01');
        $this->assertSame(['bg' => '#8c1a11', 'light' => false, 'blend' => true], \App\Services\CoverStage::of($red));
        $this->assertSame([true, false], [\App\Services\CoverStage::of($white)['light'], \App\Services\CoverStage::of($white)['blend']]);
        $this->get('/bibliotheque')->assertOk()->assertSeeInOrder(['bk-lead on-dark bk-blend', 'mise-en-scene', 'Un bon livre.', 'bk-price', 'et 1 autre chapitre', 'bk-tile on-light bk-solo', 'couverture-seule'], false);
        $this->get($red->url())->assertOk()->assertSee('<h1 class="bk-title">mise-en-scene</h1>', false)->assertSeeInOrder(['href="#obtenir"', 'Commander le livre', 'Au sommaire', 'Envoyer ma commande', 'À découvrir aussi'], false);
        $white->update(['price' => 0]);
        $this->get($white->url())->assertOk()->assertSee('Télécharger le livre')->assertDontSee('id="o-n"', false);
    }
}
