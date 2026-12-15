<?php

namespace Tests\Feature;

use App\Mail\VoxMail;
use App\Models\AiUsage;
use App\Models\Article;
use App\Models\NewsItem;
use App\Models\NewsSource;
use App\Models\NewsTopic;
use App\Models\Rubrique;
use App\Services\Desk\FeedReader;
use App\Services\Desk\NewsDesk;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class DeskTest extends TestCase
{
    private function rss(array $titles, string $host = 'a.test'): string
    {
        $x = '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0"><channel><title>Flux</title>';
        foreach ($titles as $i => $t) {
            $x .= '<item><title><![CDATA['.$t.']]></title><link>https://'.$host.'/a-'.$i.'?utm_source=rss&amp;id='.$i.'</link><description>&lt;p&gt;Résumé &amp;amp; détail '.$i.'&lt;/p&gt;</description><pubDate>'.now()->subHours($i + 1)->toRssString().'</pubDate></item>';
        }

        return $x.'</channel></rss>';
    }

    private function sources(array $urls): void
    {
        NewsSource::query()->delete();
        foreach ($urls as $n => $u) {
            NewsSource::create(['name' => $n, 'url' => $u, 'zone' => 'Afrique']);
        }
    }

    public function test_feeds_are_read_cleaned_and_discovered(): void
    {
        $atom = '<?xml version="1.0"?><feed xmlns="http://www.w3.org/2005/Atom"><entry><title>Un titre Atom</title><link rel="alternate" href="https://b.test/x"/><updated>'.now()->subHour()->toAtomString().'</updated><summary>Texte</summary></entry></feed>';
        Http::fake([
            'a.test/feed' => Http::response($this->rss(['Fintech &amp; Afrique', 'Deuxième titre'])),
            'b.test/page' => Http::response('<html><head><link rel="alternate" type="application/atom+xml" href="/atom.xml"></head></html>'),
            'b.test/atom.xml' => Http::response($atom),
            'c.test/*' => Http::response('non', 403),
            '*' => Http::response('', 500),
        ]);
        $this->sources(['A' => 'https://a.test/feed', 'B' => 'https://b.test/page', 'C' => 'https://c.test/feed', 'D' => 'http://127.0.0.1/feed']);
        $this->assertSame(3, app(FeedReader::class)->collect());
        $this->assertSame(0, app(FeedReader::class)->collect());
        $i = NewsItem::where('title', 'Fintech & Afrique')->sole();
        $this->assertSame('https://a.test/a-0?id=0', $i->url);
        $this->assertSame('Résumé & détail 0', $i->summary);
        $this->assertSame('https://b.test/atom.xml', NewsSource::where('name', 'B')->value('url'));
        $this->assertStringContainsString('403', NewsSource::where('name', 'C')->value('error'));
        $this->assertSame('Adresse non autorisée.', NewsSource::where('name', 'D')->value('error'));
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '127.0.0.1'));
    }

    public function test_without_a_key_topics_are_grouped_by_the_simple_ranking(): void
    {
        config(['services.claude.key' => null]);
        Http::fake(['a.test/*' => Http::response($this->rss(['Wave lève des fonds importants au Sénégal', 'Autre nouvelle locale'])), 'b.test/*' => Http::response($this->rss(['Sénégal : Wave annonce une levée de fonds'], 'b.test'))]);
        $this->sources(['A' => 'https://a.test/feed', 'B' => 'https://b.test/feed']);
        $this->artisan('vox:sujets')->assertSuccessful();
        $t = app(NewsDesk::class)->today();
        $this->assertCount(2, $t);
        $this->assertSame(2, $t->first()->mediaCount());
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'anthropic'));
    }

    public function test_ai_topics_use_collected_links_and_respect_the_budget(): void
    {
        config(['services.claude.key' => 'cle-de-test']);
        Mail::fake();
        $rub = Rubrique::where('slug', 'startups')->sole();
        $answer = ['sujets' => [
            ['titre' => 'Wave renforce sa présence', 'angle' => 'Expliquer les effets [lien](https://pirate.test).', 'interet' => 'Utile.', 'rubrique' => 'Startups', 'ids' => [1, 2, 99], 'note' => 42],
            ['titre' => 'Sujet inventé', 'angle' => '', 'interet' => '', 'rubrique' => 'campus', 'ids' => [77], 'note' => 5],
        ]];
        Http::fake(['a.test/*' => Http::response($this->rss(['Wave lève des fonds', 'Autre'])),
            'api.anthropic.com/*' => Http::response(['stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 10000, 'output_tokens' => 2000], 'content' => [['type' => 'thinking', 'thinking' => ''], ['type' => 'text', 'text' => json_encode($answer)]]])]);
        $this->sources(['A' => 'https://a.test/feed']);
        $this->artisan('vox:sujets --mail')->assertSuccessful();
        $t = NewsTopic::sole();
        $this->assertSame([$rub->id, 10, 2], [$t->rubrique_id, $t->score, count($t->sources)]);
        $this->assertStringStartsWith('https://a.test/', $t->sources[0]['url']);
        $this->assertEqualsWithDelta(.04, AiUsage::monthCost(), .0001);
        Mail::assertSent(VoxMail::class, fn ($m) => str_contains($m->mailSubject, 'Desk VOX') && ! str_contains(implode($m->lines), '[lien]'));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'anthropic') && $r->hasHeader('x-api-key', 'cle-de-test') && $r['output_config']['format']['type'] === 'json_schema');

        AiUsage::create(['task' => 'x', 'model' => 'x', 'cost' => 29.95]);
        $this->artisan('vox:sujets')->assertSuccessful();
        $this->assertSame(1, AiUsage::where('task', 'sujets')->count());
        $this->assertSame(2, NewsTopic::count());
        $this->actingAs($this->admin())->get('/admin/desk')->assertOk()->assertSee('plafond de dépense du mois est atteint');
    }

    public function test_editor_keeps_a_topic_and_writes_the_article(): void
    {
        $rub = Rubrique::where('slug', 'campus')->sole();
        $t = NewsTopic::create(['day' => today(), 'title' => 'Sujet <b>test</b>', 'rubrique_id' => $rub->id, 'sources' => [['name' => 'A', 'title' => 'T', 'url' => 'https://a.test/1']]]);
        $this->actingAs($this->admin());
        $this->get('/admin/desk')->assertOk()->assertSee('Sujet <b>test</b>')->assertSee('Une seule source');
        $this->post('/admin/desk/sujets/'.$t->id, ['status' => 'retenu'])->assertRedirect();
        $this->get('/admin/desk?onglet=retenus')->assertOk()->assertSee('Écrire');
        $this->get('/admin/articles/nouveau?sujet='.$t->id)->assertOk()->assertSee('https://a.test/1')->assertSee('name="sujet"', false);
        $this->post('/admin/articles', ['sujet' => $t->id, 'title' => 'Mon article', 'chapo' => 'Un chapeau', 'text' => str_repeat('Contenu utile. ', 5), 'type' => 'article', 'rubrique_id' => $rub->id, 'date' => today()->toDateString(), 'action' => 'save'])->assertSessionHasNoErrors();
        $a = Article::where('title', 'Mon article')->sole();
        $this->assertSame([$a->id, 'brouillon'], [$t->fresh()->article_id, $a->status]);
    }

    public function test_access_and_source_management(): void
    {
        $this->get('/admin/desk')->assertRedirect();
        $this->actingAs($this->userWithRole('Contributeur'))->get('/admin/desk')->assertRedirect()->assertDontSee('Titres lus');
        $this->actingAs($this->userWithRole('Rédacteur en chef'));
        foreach (['', '?onglet=sources', '?onglet=reglages'] as $q) $this->get('/admin/desk'.$q)->assertOk()->assertDontSee('Plafond IA par mois');
        $this->put('/admin/desk/reglages', ['desk_budget' => 400, 'desk_count' => 5]);
        $this->assertSame(30, setting('desk_budget'));
        Http::fake(['ok.test/*' => Http::response($this->rss(['Titre'], 'ok.test')), '*' => Http::response('<html></html>')]);
        $this->post('/admin/desk/sources', ['name' => 'Bon', 'url' => 'https://ok.test/feed', 'zone' => 'Monde'])->assertSessionHas('ok');
        foreach (['https://vide.test/', 'http://169.254.169.254/', 'http://localhost/'] as $u) $this->post('/admin/desk/sources', ['name' => 'X', 'url' => $u, 'zone' => 'Monde'])->assertSessionHas('err');
        $this->actingAs($this->admin())->put('/admin/desk/reglages', ['desk_budget' => 20, 'desk_count' => 5, 'desk_on' => 1])->assertSessionHas('ok');
        $this->assertSame([20, 5, true, false], [setting('desk_budget'), setting('desk_count'), setting('desk_on'), setting('desk_mail')]);
        $this->get('/admin/diagnostic')->assertOk()->assertSee('Desk VOX');
    }
}
