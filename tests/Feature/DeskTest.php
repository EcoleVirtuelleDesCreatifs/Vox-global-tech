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
        $this->setSetting(['desk_provider' => 'claude']);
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
        $this->get('/admin/desk?onglet=retenus')->assertOk()->assertSee('Rédiger et ouvrir l’article');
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
        foreach (['', '?onglet=sources', '?onglet=reglages'] as $q) $this->get('/admin/desk'.$q)->assertOk()->assertDontSee('Plafond de dépense par mois');
        $this->put('/admin/desk/reglages', ['desk_budget' => 400, 'desk_count' => 5]);
        $this->assertSame(30, setting('desk_budget'));
        Http::fake(['ok.test/*' => Http::response($this->rss(['Titre'], 'ok.test')), '*' => Http::response('<html></html>')]);
        $this->post('/admin/desk/sources', ['name' => 'Bon', 'url' => 'https://ok.test/feed', 'zone' => 'Innovation'])->assertSessionHas('ok');
        foreach (['https://vide.test/', 'http://169.254.169.254/', 'http://localhost/'] as $u) $this->post('/admin/desk/sources', ['name' => 'X', 'url' => $u, 'zone' => 'Innovation'])->assertSessionHas('err');
        $this->actingAs($this->admin())->put('/admin/desk/reglages', $this->form(['desk_budget' => 20, 'desk_count' => 5, 'desk_on' => 1]))->assertSessionHas('ok');
        $this->assertSame([20, 5, true, false], [setting('desk_budget'), setting('desk_count'), setting('desk_on'), setting('desk_mail')]);
        $this->get('/admin/diagnostic')->assertOk()->assertSee('Desk VOX');
    }

    private function form(array $x = []): array
    {
        return $x + ['desk_provider' => 'claude', 'desk_model' => 'claude-sonnet-5-5', 'desk_budget' => 30, 'desk_count' => 8, 'desk_hours' => '17, 7,12', 'desk_words' => 600, 'desk_searches' => 3, 'desk_slots' => '9:00, 18:00',
            'desk_style' => 'Sobre.', 'desk_learned' => '', 'desk_week' => array_fill(0, 7, 'Thème')];
    }

    public function test_api_key_is_managed_in_the_admin_and_never_shown(): void
    {
        config(['services.claude.key' => null]);
        $key = 'cle-secrete-1234WXYZ';
        Http::fake(['api.anthropic.com/*' => Http::sequence()->push(['id' => 'x'])->push(['error' => ['message' => 'invalid']], 401)]);
        $this->actingAs($this->admin());
        $this->put('/admin/desk/reglages', $this->form(['desk_key' => $key, 'desk_mail' => 1]))->assertSessionHas('ok', 'Réglages enregistrés. Le moteur de rédaction est connecté.');
        $this->assertStringNotContainsString('WXYZ', json_encode(\App\Models\Setting::pluck('value', 'key')));
        $this->assertSame($key, \App\Services\Desk\Ai::key());
        Http::assertSent(fn ($r) => $r->hasHeader('x-api-key', $key));
        $this->get('/admin/desk?onglet=reglages')->assertOk()->assertSee('…WXYZ')->assertDontSee($key);
        $this->put('/admin/desk/reglages', $this->form())->assertSessionHas('ok');
        $this->assertSame($key, \App\Services\Desk\Ai::key());
        $this->post('/admin/desk/cle')->assertSessionHas('err', 'La clé est refusée par Claude.');
        $this->put('/admin/desk/reglages', $this->form(['desk_key' => 'autre-cle', 'desk_slots' => 'matin']))->assertSessionHasErrors('desk_slots');
        $this->assertNull(session()->getOldInput('desk_key'));
        $this->delete('/admin/desk/cle')->assertSessionHas('ok');
        $this->assertNull(\App\Services\Desk\Ai::key());
        $this->actingAs($this->userWithRole('Rédacteur en chef'))->delete('/admin/desk/cle')->assertForbidden();
    }

    public function test_ai_draft_is_researched_checked_and_must_be_reviewed(): void
    {
        config(['services.claude.key' => 'cle-de-test']);
        $this->setSetting(['desk_provider' => 'claude']);
        Mail::fake();
        $this->setSetting(['desk_slots' => '09:00, 13:00']);
        $rub = Rubrique::where('slug', 'startups')->sole();
        $t = NewsTopic::create(['day' => today(), 'title' => 'NALA rachète Mon Remit', 'rubrique_id' => $rub->id, 'sources' => [['name' => 'A', 'title' => 'T', 'url' => 'https://a.test/1']]]);
        $inside = Article::published()->latestFirst()->first()->url();
        $copied = 'the company said it will expand across ten new european markets next year';
        $use = ['input_tokens' => 20000, 'output_tokens' => 1000, 'server_tool_use' => ['web_search_requests' => 2]];
        $page = fn ($u, $x) => ['type' => 'web_fetch_tool_result', 'tool_use_id' => 's', 'content' => ['type' => 'web_fetch_result', 'url' => $u, 'content' => ['type' => 'document', 'title' => 'P', 'source' => ['type' => 'text', 'data' => $x]]]];
        $json = fn ($d) => ['stop_reason' => 'end_turn', 'usage' => $use, 'content' => [['type' => 'text', 'text' => json_encode($d)]]];
        $body = "NALA rachète Mon Remit, selon [A](https://a.test/1). L’opération porte sur 2,5 millions de dollars.\n## Ce que cela change\nLe groupe vise 47 pays. Voir [notre article]($inside) et [ce site](https://pirate.test/x). <script>alert(1)</script> $copied.\n\n".str_repeat('Une phrase sobre et utile pour nos lecteurs. ', 10);
        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push(['stop_reason' => 'pause_turn', 'usage' => $use, 'content' => [['type' => 'server_tool_use', 'id' => 's', 'name' => 'web_search', 'input' => (object) []], $page('https://a.test/1', 'NALA paid 2.5 million. '.$copied)]])
            ->push(['stop_reason' => 'end_turn', 'usage' => $use, 'content' => [$page('https://b.test/2', 'Confirmed.'), ['type' => 'text', 'text' => 'Faits : rachat pour 2,5 millions.']]])
            ->push($json(['titre' => 'NALA s’offre Mon Remit', 'chapeau' => 'Le groupe se renforce.', 'texte' => $body, 'titre_google' => str_repeat('Titre google ', 9), 'description_google' => 'Desc', 'mots_cles' => ['Fintech', 'NALA'], 'rubrique' => 'startups', 'sous_rubrique' => 'n’existe pas', 'thematique' => 'fintech', 'nature' => 'annonce', 'region' => 'Afrique', 'pays' => 'Tanzanie',
                'sources' => [['nom' => 'A', 'url' => 'https://a.test/1', 'officielle' => false], ['nom' => 'Inventée', 'url' => 'https://faux.test/9', 'officielle' => true]]]))
            ->push($json(['charte' => [['point' => 'Annonce présentée comme un fait', 'remarque' => 'Écrire « affirme ».']], 'verifications' => [['affirmation' => 'Rachat', 'statut' => 'confirmé', 'url' => 'https://a.test/1', 'remarque' => ''], ['affirmation' => 'Pays', 'statut' => 'non confirmé', 'url' => 'https://faux.test/9', 'remarque' => 'Absent']]]))]);

        $this->actingAs($admin = $this->admin());
        $this->post('/admin/desk/sujets/'.$t->id.'/rediger')->assertRedirect();
        $t->refresh();
        $this->assertSame(['pret', null], [$t->draft_state, $t->draft_error]);
        $a = $t->article;
        $this->assertSame(['brouillon', $rub->id, null, ['A, https://a.test/1']], [$a->status, $a->rubrique_id, $a->sub, $a->sources]);
        $this->assertContains($a->published_at->format('H:i'), ['09:00', '13:00']);
        $text = $a->bodyToText();
        $this->assertStringContainsString("## Ce que cela change\n\n", $text);
        $this->assertStringContainsString('[notre article]('.$inside.')', $text);
        $this->assertStringNotContainsString('pirate', $text);
        $this->assertStringNotContainsString('<script', $text);
        $this->assertLessThanOrEqual(70, mb_strlen($a->seo_title));
        $this->assertTrue($t->weakSources());
        $ko = collect($t->checks['items'])->where('state', 'ko')->pluck('text')->implode(' | ');
        $this->assertStringContainsString('47', $ko);
        $this->assertStringContainsString('Charte : Annonce', $ko);
        $this->assertSame('Annonce', $a->nature);
        Http::assertSent(fn ($r) => str_contains((string) ($r['system'] ?? ''), 'titres sensationnalistes') && str_contains($r['system'], 'africain'));
        $this->assertStringNotContainsString('2,5', $ko);
        $this->assertStringContainsString('the company said it', $ko);
        $this->assertSame('', $t->notes['pages'][0]['text']);
        $this->assertNull(collect($t->checks['items'])->firstWhere('text', 'Pays')['url']);
        $this->assertEqualsWithDelta(4 * (.05 + .02), AiUsage::monthCost(), .0001);
        Http::assertSent(fn ($r) => count($r['messages'] ?? []) === 2 && str_contains($r->body(), '"input":{}'));
        Mail::assertSent(VoxMail::class);

        $this->get('/admin/desk?onglet=retenus')->assertOk()->assertSee('À relire');
        $this->get('/admin/articles/'.$a->id)->assertOk()->assertSee('Contrôle du Desk VOX')->assertSee('Une seule source et aucune source officielle');
        // Aucune voie ne publie sans relecture
        $this->post('/admin/articles/'.$a->id.'/statut')->assertSessionHas('err');
        $this->post('/admin/articles-groupes', ['ids' => [$a->id], 'do' => 'publish'])->assertSessionHas('err');
        $put = ['title' => $a->title, 'chapo' => $a->chapo, 'text' => 'Version corrigée. '.$text, 'type' => 'article', 'rubrique_id' => $rub->id, 'date' => $a->published_at->toDateString(), 'time' => $a->published_at->format('H:i'), 'action' => 'publish'];
        $this->put('/admin/articles/'.$a->id, $put)->assertSessionHasErrors('desk_ok');
        $this->assertSame('brouillon', $a->fresh()->status);
        $this->put('/admin/articles/'.$a->id, $put + ['desk_ok' => 1])->assertSessionHasNoErrors();
        $this->assertSame('programmé', $a->fresh()->status);
        $this->assertSame($admin->id, $t->fresh()->reviewed_by);
        $this->assertStringStartsWith('Version corrigée', $t->fresh()->final_text);
    }

    public function test_failed_draft_can_be_retried_and_style_is_learned(): void
    {
        config(['services.claude.key' => 'cle-de-test']);
        $this->setSetting(['desk_provider' => 'claude']);
        $this->actingAs($this->admin());
        $t = NewsTopic::create(['day' => today(), 'title' => 'Sujet', 'sources' => [['name' => 'A', 'title' => 'T', 'url' => 'https://a.test/1']]]);
        Http::fake(['api.anthropic.com/*' => Http::sequence()->push(['error' => ['message' => 'Your credit balance is too low']], 400)
            ->push(['stop_reason' => 'end_turn', 'usage' => [], 'content' => [['type' => 'text', 'text' => json_encode(['regles' => ['- Titres courts', 'Pas de jargon']])]]])]);
        $this->post('/admin/desk/sujets/'.$t->id.'/rediger');
        $this->assertSame(['echec', 'Le crédit de votre compte Claude est épuisé.'], [$t->fresh()->draft_state, $t->fresh()->draft_error]);
        $this->get('/admin/desk?onglet=retenus')->assertSee('Réessayer')->assertSee('crédit');
        $this->post('/admin/desk/style')->assertSessionHas('err');
        foreach ([1, 2] as $i) NewsTopic::create(['day' => today(), 'title' => "S$i", 'sources' => [], 'draft_text' => 'Avant', 'final_text' => 'Après', 'reviewed_at' => now()]);
        $this->post('/admin/desk/style')->assertSessionHas('ok');
        $this->assertSame("- Titres courts\n- Pas de jargon", setting('desk_learned'));
    }

    public function test_topics_are_editable_and_everything_stays_in_french(): void
    {
        $L = \App\Support\Language::class;
        foreach (['11 African startups selected for Askya AI Growth Platform', 'Why African fund managers must prove they can return capital', 'NALA acquires FCA-authorised UK payment institution Mon Remit'] as $x) $this->assertTrue($L::isEnglish($x), $x);
        foreach (Article::all() as $x) $this->assertFalse($L::isEnglish($x->title.' '.$x->chapo.' '.$x->bodyToText()), $x->title);
        foreach (['NALA s’offre Mon Remit', 'Google Africa Applied AI Lab : dix startups choisies'] as $x) $this->assertFalse($L::isEnglish($x), $x);

        $this->actingAs($this->admin());
        $rub = Rubrique::where('slug', 'campus')->sole();
        $t = NewsTopic::create(['day' => today(), 'title' => 'Why the market must change', 'sources' => [['name' => 'A', 'title' => 'T', 'url' => 'https://a.test/1']]]);
        $this->get('/admin/desk')->assertOk()->assertSee('Modifier le sujet')->assertSee('Titre d’origine en anglais');
        $this->get('/admin/articles/nouveau?sujet='.$t->id)->assertOk()->assertDontSee('>Why the market must change</textarea>', false);
        $this->put('/admin/desk/sujets/'.$t->id, ['title' => 'Pourquoi le marché change', 'angle' => 'Parler des prix.', 'rubrique_id' => $rub->id])->assertSessionHas('ok');
        $this->assertSame(['Pourquoi le marché change', 'Parler des prix.', $rub->id, true], [$t->fresh()->title, $t->fresh()->angle, $t->fresh()->rubrique_id, $t->fresh()->edited]);
        NewsSource::query()->delete();
        app(NewsDesk::class)->propose();
        $this->assertNotNull($t->fresh()); // un sujet modifié survit à l'actualisation
        $en = ['title' => 'The market is changing', 'chapo' => 'This is why it matters to the readers.', 'text' => str_repeat('The company said that it will launch in the new market. ', 5), 'type' => 'article', 'rubrique_id' => $rub->id, 'date' => today()->toDateString(), 'action' => 'publish'];
        $this->post('/admin/articles', $en)->assertSessionHasErrors('text');
        $this->post('/admin/articles', ['action' => 'save'] + $en)->assertSessionHasNoErrors();
    }

    public function test_african_angle_is_the_rule(): void
    {
        $L = \App\Support\Language::class;
        foreach (['Pour l’Afrique', 'Au Bénin, iYara réunit', 'A Lagos startup', 'L’Égypte délivre', 'Kenyan fintech', 'En Côte d’Ivoire'] as $x) $this->assertTrue($L::mentionsAfrica($x), $x);
        foreach (['Apple says Siri Recap', 'Une startup américaine', 'Le nouveau maillage du réseau'] as $x) $this->assertFalse($L::mentionsAfrica($x), $x);
        $this->seed(\Database\Seeders\EditorialSeeder::class);
        foreach (['000800_add_first_desk_drafts', '000900_african_angle_for_desk_drafts'] as $m) (require database_path('migrations/2026_12_15_'.$m.'.php'))->up();
        $topics = NewsTopic::with('article')->whereNotNull('article_id')->get();
        $this->assertCount(3, $topics);
        foreach ($topics as $t) {
            $a = $t->article;
            $this->assertSame('brouillon', $a->status);
            $this->assertTrue($t->needsReview());
            $this->assertTrue($L::mentionsAfrica($a->title) && $L::mentionsAfrica(mb_substr($a->plainText(), 0, 300)), $a->title);
            $this->assertFalse($L::isEnglish($a->bodyToText()));
            $this->assertStringNotContainsString('{{', $a->bodyToText());
            $this->assertLessThanOrEqual(60, mb_strlen($a->seo_title));
        }
    }

    public function test_three_editions_in_french_with_official_pages(): void
    {
        config(['services.claude.key' => null]);
        Mail::fake();
        $page = fn (array $t) => '<html><body><nav><a href="/menu">Un lien de menu très long qui ne compte pas ici</a></nav>'.implode('', array_map(fn ($x, $i) => '<h3><a href="/actu-'.md5($x).'">'.$x.'</a></h3>', $t, array_keys($t))).'</body></html>';
        $old = ['Le ministre reçoit une délégation étrangère', 'Une plateforme numérique pour les communes', 'Les travaux de la route avancent bien'];
        $now = $old;
        $feed = ['Wave lève des fonds au Sénégal', 'Why the market must change now'];
        Http::fake(['gouv.test/*' => function () use (&$now, $page) { return Http::response($page($now)); }, 'a.test/*' => function () use (&$feed) { return Http::response($this->rss($feed)); }]);
        $this->sources(['A' => 'https://a.test/feed', 'Gouv' => 'https://gouv.test/actualites']);
        NewsSource::where('name', 'Gouv')->update(['zone' => 'Officielle']);
        $this->travelTo(today()->setTime(7, 0));
        $this->artisan('vox:sujets --mail')->assertSuccessful();
        $t = NewsTopic::all();
        $this->assertSame([['Wave lève des fonds au Sénégal', 7]], $t->map(fn ($x) => [$x->title, $x->edition])->all());
        $this->assertTrue(NewsSource::where('name', 'Gouv')->sole()->html);

        $this->travelTo(today()->setTime(12, 0));
        $now = [...$old, 'Le gouvernement lance un portail numérique pour les startups', 'Cérémonie officielle au palais cette semaine'];
        $this->artisan('vox:sujets --mail')->assertSuccessful();
        $this->artisan('vox:sujets')->assertSuccessful();
        $this->assertSame([[12, 'Le gouvernement lance un portail numérique pour les startups'], [7, 'Wave lève des fonds au Sénégal']], app(NewsDesk::class)->today()->map(fn ($x) => [$x->edition, $x->title])->all());
        Mail::assertSent(VoxMail::class, fn ($m) => str_contains($m->mailSubject, 'édition de 12 h'));
        $this->actingAs($this->admin())->get('/admin/desk')->assertOk()->assertSeeInOrder(['Prochaine : 17 h', 'Édition de 12 h', 'Édition de 7 h'])->assertSee('1 titres en anglais')->assertDontSee('Why the market');

        $due = fn ($h) => collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->filter(fn ($e) => str_contains((string) $e->command, 'vox:sujets --mail'))->every(fn ($e) => $e->filtersPass(app()));
        foreach ([7 => true, 9 => false, 12 => true, 17 => true, 22 => false] as $h => $want) {
            $this->travelTo(today()->setTime($h, 0));
            $this->assertSame($want, $due($h), "$h h");
        }
    }

    public function test_one_click_opens_the_written_article(): void
    {
        config(['services.claude.key' => null]);
        $t = NewsTopic::create(['day' => today(), 'title' => 'Sujet au Togo', 'status' => 'retenu', 'sources' => [['name' => 'A', 'title' => 'T', 'url' => 'https://a.test/1']]]);
        $this->actingAs($this->admin());
        $wait = '/admin/desk/sujets/'.$t->id.'/article';
        $this->post('/admin/desk/sujets/'.$t->id.'/rediger')->assertRedirect($wait);
        $this->assertNull($t->fresh()->draft_state);
        $this->get($wait)->assertOk()->assertSee('Enregistrer et écrire l’article');
        Http::fake(['generativelanguage.googleapis.com/v1beta/models*' => Http::sequence()->push(['error' => ['message' => 'API key not valid']], 400)->push(['data' => []])]);
        $this->post('/admin/desk/sujets/'.$t->id.'/cle', ['desk_provider' => 'gemini', 'desk_key' => 'mauvaise'])->assertSessionHas('err');
        $this->assertNull(\App\Services\Desk\Ai::key());
        \Illuminate\Support\Facades\Cache::put('vox.scheduler.heartbeat', now()->toIso8601String());
        $this->post('/admin/desk/sujets/'.$t->id.'/cle', ['desk_provider' => 'gemini', 'desk_key' => 'bonne'])->assertRedirect($wait);
        $this->assertSame('recherche', $t->fresh()->draft_state);
        $this->get($wait)->assertOk()->assertSee('en cours d’écriture')->assertSee('data-poll', false);
        $this->getJson($wait)->assertExactJson(['state' => 'recherche']);
        $a = Article::firstOrFail();
        $t->update(['draft_state' => 'pret', 'article_id' => $a->id]);
        $this->get($wait)->assertRedirect('/admin/articles/'.$a->id);
        $this->post('/admin/desk/sujets/'.$t->id.'/rediger')->assertRedirect('/admin/articles/'.$a->id);
    }

    public function test_free_engine_with_home_made_research(): void
    {
        Mail::fake();
        $this->setSetting(['desk_provider' => 'gemini', 'desk_key' => \Illuminate\Support\Facades\Crypt::encryptString('cle-gratuite')]);
        $rub = Rubrique::where('slug', 'startups')->sole();
        $page = fn ($x) => '<html><body><nav><p>'.str_repeat('Menu à ignorer absolument ici. ', 9).'</p></nav><article><p>'.$x.'</p><p>'.str_repeat('Une précision utile sur le contexte du marché local. ', 8).'</p><script>secret()</script></article></body></html>';
        $src = NewsSource::create(['name' => 'C', 'url' => 'https://c.test/feed', 'zone' => 'Afrique']);
        NewsItem::create(['news_source_id' => $src->id, 'title' => 'Paiement : Kuda ouvre une filiale bancaire', 'url' => 'https://c.test/kuda', 'url_hash' => sha1('c'), 'published_at' => now()->subDay()]);
        $t = NewsTopic::create(['day' => today(), 'title' => 'Kuda ouvre une filiale bancaire au Ghana', 'rubrique_id' => $rub->id, 'sources' => [['name' => 'A', 'title' => 'Kuda opens banking subsidiary', 'url' => 'https://a.test/kuda']]]);
        $json = fn ($d) => Http::response(['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => 'réflexion', 'thought' => true], ['text' => "```json\n".json_encode($d)."\n```"]]]]], 'usageMetadata' => ['promptTokenCount' => 10, 'candidatesTokenCount' => 5]]);
        $article = ['titre' => 'Au Ghana, Kuda ouvre une filiale bancaire', 'chapeau' => 'La fintech s’étend.', 'texte' => str_repeat('La fintech nigériane avance dans le pays, selon [A](https://a.test/kuda). ', 10), 'titre_google' => 'Kuda au Ghana', 'description_google' => 'Desc', 'mots_cles' => ['Kuda'], 'rubrique' => 'startups', 'sous_rubrique' => '', 'thematique' => 'fintech', 'nature' => 'Fait', 'region' => 'Afrique', 'pays' => 'Ghana',
            'sources' => [['nom' => 'A', 'url' => 'https://a.test/kuda', 'officielle' => false], ['nom' => 'D', 'url' => 'https://d.test/kuda', 'officielle' => false]]];
        $calls = [];
        Http::fake([
            '*/robots.txt' => fn ($r) => str_contains($r->url(), 'c.test') ? Http::response("User-agent: *\nDisallow: /kuda") : Http::response('', 404),
            'a.test/*' => Http::response($page('Kuda annonce 12 agences à Accra dès le mois prochain.')), 'c.test/*' => Http::response($page('Interdit')), 'd.test/*' => Http::response($page('Confirmation de la banque centrale.')),
            'api.gdeltproject.org/*' => Http::response(['articles' => [['url' => 'https://d.test/kuda', 'title' => 'Kuda Ghana', 'domain' => 'd.test'], ['url' => 'http://127.0.0.1/x', 'title' => 'Piège', 'domain' => 'x']]]),
            'generativelanguage.googleapis.com/*' => function ($r) use (&$calls, $json, $article) {
                $calls[] = $r;
                if (str_contains($r->url(), 'gemini-3.8-flash')) return Http::response(['error' => ['message' => 'quota']], 429);

                return $json(count($calls) < 3 ? $article : ['charte' => [], 'verifications' => [['affirmation' => 'Filiale', 'statut' => 'Confirmé', 'url' => 'https://d.test/kuda', 'remarque' => '']]]);
            },
        ]);
        $this->actingAs($this->admin())->post('/admin/desk/sujets/'.$t->id.'/rediger');
        $t->refresh();
        $this->assertSame(['pret', null], [$t->draft_state, $t->draft_error]);
        $this->assertFalse($t->weakSources());
        $this->assertSame(['https://a.test/kuda', 'https://d.test/kuda'], array_column($t->notes['pages'], 'url'));
        $this->assertSame('', $t->notes['text'].$t->notes['pages'][0]['text']);
        $sent = json_encode($calls[1]->data(), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('12 agences', $sent);
        $this->assertStringNotContainsString('Menu à ignorer', $sent);
        $this->assertStringNotContainsString('secret()', $sent);
        $this->assertSame('cle-gratuite', $calls[0]->header('x-goog-api-key')[0]);
        $this->assertFalse($calls[0]->hasHeader('Authorization'));
        $this->assertStringNotContainsString('cle-gratuite', $calls[0]->url());
        $this->assertSame(0.0, AiUsage::monthCost());
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '127.0.0.1') || str_contains($r->url(), 'anthropic') || str_ends_with($r->url(), 'c.test/kuda'));
        $this->get('/admin/desk?onglet=reglages')->assertOk()->assertSee('Gratuit')->assertSee('Google Gemini');
        // Changer de moteur sans clé efface l'ancienne
        $this->put('/admin/desk/reglages', $this->form(['desk_provider' => 'mistral']))->assertSessionHas('ok');
        $this->assertNull(\App\Services\Desk\Ai::key());
        $this->put('/admin/desk/reglages', $this->form(['desk_provider' => 'local']))->assertSessionHasErrors('desk_url');
    }

    public function test_compatible_route_takes_over_when_google_refuses_the_native_one(): void
    {
        $this->setSetting(['desk_provider' => 'gemini', 'desk_key' => \Illuminate\Support\Facades\Crypt::encryptString('AQ.x')]);
        Http::fake(['*/v1beta/openai/chat/completions' => Http::response(['choices' => [['message' => ['content' => '{"a":"ok"}']]]]), '*/v1beta/models/*' => Http::response(['error' => ['message' => 'ACCESS_TOKEN_TYPE_UNSUPPORTED']], 401)]);
        $this->assertSame(['a' => 'ok'], app(\App\Services\Desk\Ai::class)->json('t', 's', 'p', ['type' => 'object', 'required' => ['a'], 'properties' => ['a' => ['type' => 'string']]]));
    }

    public function test_online_articles_leave_the_drafts_tab(): void
    {
        $this->actingAs($this->admin());
        $a = Article::published()->take(3)->get();
        $a[0]->update(['title' => 'Déjà en ligne', 'status' => 'publié', 'published_at' => now()->subHour()]);
        $a[1]->update(['title' => 'Créneau passé', 'status' => 'programmé', 'published_at' => now()->subMinute()]);
        $a[2]->update(['title' => 'Paraît demain', 'status' => 'programmé', 'published_at' => now()->addDay()]);
        NewsTopic::query()->delete();
        foreach ($a as $x) NewsTopic::create(['day' => today(), 'title' => 'S', 'sources' => [], 'status' => 'retenu', 'article_id' => $x->id, 'draft_state' => 'pret', 'reviewed_at' => now()]);
        $this->get('/admin/desk?onglet=retenus')->assertOk()->assertSee('Paraît demain')->assertDontSee('Déjà en ligne')->assertDontSee('Créneau passé')->assertSee('Brouillons (1)');
        $a[0]->update(['status' => 'brouillon']);
        $this->get('/admin/desk?onglet=retenus')->assertSee('Déjà en ligne');
    }

    public function test_article_opens_before_the_fact_check_ends_but_cannot_be_published(): void
    {
        $a = Article::published()->first();
        $a->update(['status' => 'brouillon']);
        $t = NewsTopic::create(['day' => today(), 'title' => 'S', 'sources' => [], 'status' => 'retenu', 'article_id' => $a->id, 'draft_state' => 'controle', 'draft_text' => 'x', 'checks' => ['weak' => false, 'items' => []]]);
        $this->actingAs($this->admin());
        $this->get('/admin/desk/sujets/'.$t->id.'/article')->assertRedirect('/admin/articles/'.$a->id);
        $this->post('/admin/desk/sujets/'.$t->id.'/rediger')->assertRedirect('/admin/articles/'.$a->id);
        $this->get('/admin/desk?onglet=retenus')->assertOk()->assertSee('Relire et modifier')->assertDontSee('Suivre');
        $this->get('/admin/articles/'.$a->id)->assertOk()->assertSee('data-swap=".dk-chk"', false)->assertDontSee('name="desk_ok"', false);
        $put = ['title' => $a->title, 'chapo' => $a->chapo, 'text' => str_repeat('Texte corrigé en français pour les lecteurs. ', 5), 'type' => 'article', 'rubrique_id' => $a->rubrique_id, 'date' => today()->toDateString(), 'desk_ok' => 1];
        $this->put('/admin/articles/'.$a->id, $put + ['action' => 'publish'])->assertSessionHasErrors('desk_ok');
        $this->post('/admin/articles/'.$a->id.'/statut')->assertSessionHas('err');
        $this->put('/admin/articles/'.$a->id, $put + ['action' => 'save'])->assertSessionHasNoErrors();
        // Contrôle en échec : la relecture reste obligatoire
        $t->update(['draft_state' => 'echec', 'draft_error' => 'Quota.']);
        $this->get('/admin/articles/'.$a->id)->assertSee('name="desk_ok"', false)->assertSee('Quota.');
        $this->put('/admin/articles/'.$a->id, ['desk_ok' => 0] + $put + ['action' => 'publish'])->assertSessionHasErrors('desk_ok');
        $this->put('/admin/articles/'.$a->id, $put + ['action' => 'publish'])->assertSessionHasNoErrors();
        $this->assertNotNull($t->fresh()->reviewed_at);
    }

    public function test_slow_model_is_replaced_and_then_tried_last(): void
    {
        $this->setSetting(['desk_provider' => 'gemini', 'desk_key' => \Illuminate\Support\Facades\Crypt::encryptString('k')]);
        $sent = [];
        Http::fake(['*' => function ($r) use (&$sent) {
            $sent[] = [str_contains($r->url(), 'lite') ? 'lite' : 'flash', $r['generationConfig']['thinkingConfig']['thinkingLevel'] ?? null];
            if (end($sent)[0] === 'flash') throw new \Illuminate\Http\Client\ConnectionException('timeout');

            return Http::response(['candidates' => [['content' => ['parts' => [['text' => '{"a":"ok"}']]]]]]);
        }]);
        $go = fn () => app(\App\Services\Desk\Ai::class)->json('t', 's', 'p', ['type' => 'object', 'required' => ['a'], 'properties' => ['a' => ['type' => 'string']]]);
        $this->assertSame(['a' => 'ok'], $go());
        $go();
        $this->assertSame([['flash', 'low'], ['lite', null], ['lite', null]], $sent);
    }

    public function test_a_topic_is_never_written_twice_at_once(): void
    {
        $t = NewsTopic::create(['day' => today(), 'title' => 'S', 'sources' => [], 'status' => 'retenu', 'draft_state' => 'recherche']);
        $lock = \Illuminate\Support\Facades\Cache::lock('vox.desk.sujet.'.$t->id, 60);
        $lock->get();
        $this->artisan('vox:rediger')->assertSuccessful();
        $this->assertSame(['recherche', 0], [$t->fresh()->draft_state, (int) $t->fresh()->draft_tries]);
        $lock->release();
    }

    public function test_hot_news_is_searched_beyond_the_followed_sources(): void
    {
        $this->travelTo(now()->setTime(12, 30));
        NewsSource::query()->where('url', '!=', \App\Services\Desk\HotNews::INDEX)->delete();
        $src = NewsSource::sole();
        $a = fn ($u, $t, $h, $c = 'France') => ['url' => $u, 'title' => $t, 'seendate' => now()->subHours($h)->utc()->format('Ymd\THis\Z'), 'sourcecountry' => $c];
        Http::fake([\App\Services\Desk\HotNews::INDEX.'*' => Http::sequence()
            ->push('Please limit requests', 429)
            ->push(['articles' => [
                $a('https://www.un.test/1', 'Sénégal : Wave annonce une levée de fonds pour sa fintech - Un Journal', 2),
                $a('https://deux.test/1', 'La fintech Wave annonce une levée de fonds record au Sénégal', 3),
                $a('https://trois.test/1', 'Florida restricts state investments in Belgium , Ireland', 1, 'United States'),
                $a('ftp://quatre.test/1', 'Une startup au Mali', 1), $a('https://cinq.test/1', 'Une startup au Mali lève des fonds', 1),
                ['url' => 'https://six.test', 'title' => 'Startup au Togo', 'seendate' => 'hier'],
            ]])
            ->push('Erreur de requête', 200)]);
        config(['services.claude.key' => null]);
        $this->assertSame(3, app(FeedReader::class)->collect());
        $this->assertNull($src->fresh()->error);
        $this->assertSame('Sénégal : Wave annonce une levée de fonds pour sa fintech', NewsItem::where('url', 'https://www.un.test/1')->value('title'));
        $t = app(NewsDesk::class)->propose();
        $wave = $t->first();
        $this->assertStringContainsString('Wave', $wave->title); // deux médias : plus chaud qu'un titre isolé, même plus récent
        $this->assertSame(['un.test', 'deux.test'], array_column($wave->sources, 'name'));
        $this->assertTrue($wave->isHot());
        $this->assertFalse($t->last()->isHot());
        $this->actingAs($this->admin())->get('/admin/desk')->assertOk()->assertSee('À chaud')->assertSee('Repéré il y a 2 heures');
        $this->travel(20)->hours();
        $this->assertFalse($wave->fresh()->isHot());

    }

    public function test_old_news_only_fills_quiet_days(): void
    {
        config(['services.claude.key' => 'k']);
        $this->setSetting(['desk_provider' => 'claude', 'desk_count' => 3]);
        $sent = '';
        Http::fake(function ($r) use (&$sent) { $sent = $r->body(); return Http::response(['stop_reason' => 'end_turn', 'usage' => [], 'content' => [['type' => 'text', 'text' => '{"sujets":[]}']]]); });
        $src = NewsSource::create(['name' => 'S', 'url' => 'https://s.test/feed', 'zone' => 'Innovation']);
        $add = fn ($n, $h, $w) => collect(range(1, $n))->each(fn ($i) => NewsItem::create(['news_source_id' => $src->id, 'title' => "$w$i unique$i$w autre$i$w", 'url' => "https://$w$i.test/x", 'url_hash' => sha1($w.$i), 'published_at' => now()->subHours($h)]));
        $add(5, 30, 'hier');
        $add(10, 2, 'frais');
        app(NewsDesk::class)->propose();
        $this->assertStringContainsString('hier1', $sent);
        $this->assertLessThan(strpos($sent, 'hier1'), strpos($sent, 'frais1'));
        $add(40, 3, 'jour');
        app(NewsDesk::class)->propose();
        $this->assertStringNotContainsString('hier1', $sent);
        $this->assertStringContainsString('chaude avant tout', json_decode($sent, true)['system']);
    }
}
