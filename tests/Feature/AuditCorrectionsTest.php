<?php

namespace Tests\Feature;

use App\Mail\VoxMail;
use App\Models\{Article, Campaign, Lead, Publication, User};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Artisan, Cache};
use Tests\TestCase;

class AuditCorrectionsTest extends TestCase
{
    public function test_array_parameters_never_crash_public_pages(): void
    {
        foreach (['/rubrique/talents?sous[]=a', '/rubrique/talents?theme[]=a', '/rubrique/campus?opportunite[]=x', '/recherche?q[]=x', '/recherche?q=ia&type[]=x',
            '/api/recherche?q[]=x', '/bibliotheque?type[]=x', '/contact?objet[]=x', '/?utm_source[]=x'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_newsletter_click_only_redirects_to_this_site(): void
    {
        $base = rtrim(config('app.url'), '/');
        foreach ([$base.'.evil.test/x', $base.'@evil.test', 'https://evil.test', '//evil.test', 'javascript:alert(1)'] as $bad) {
            $this->get('/nl/c/inconnu?u='.urlencode($bad))->assertRedirect(route('home'));
        }
        $this->get('/nl/c/inconnu?u='.urlencode($base.'/a-propos'))->assertRedirect($base.'/a-propos');
    }

    public function test_out_of_range_pages_are_not_found_and_titles_are_unique(): void
    {
        $this->get('/rubrique/talents?page=9999')->assertNotFound();
        $this->get('/rubrique/talents?sous=bidon')->assertRedirect('/rubrique/talents')->assertStatus(301);
    }

    public function test_emails_render_with_the_configured_theme(): void
    {
        $this->assertStringContainsString('#D3141B', (new VoxMail('Sujet', 'Titre', ['Bonjour'], ['label' => 'Ouvrir', 'url' => 'https://exemple.test']))->render());
    }

    public function test_svg_uploads_are_refused(): void
    {
        $svg = UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->actingAs($this->admin())->post(route('admin.media.store'), ['files' => [$svg]])->assertSessionHasErrors();
    }

    public function test_login_is_limited_per_account_whatever_the_address(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.'.$i])->post(route('admin.login.post'), ['email' => 'admin@voxtechglobal.com', 'password' => 'faux']);
        }
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])->post(route('admin.login.post'), ['email' => 'admin@voxtechglobal.com', 'password' => 'faux'])->assertTooManyRequests();
    }

    public function test_legal_page_has_no_placeholder_and_uses_settings(): void
    {
        $this->get(route('mentions'))->assertOk()->assertDontSee('à compléter')->assertSee('LWS');
        $this->setSetting(['legal_entity' => 'EVC, RCCM test', 'legal_director' => 'Personne Test']);
        $this->get(route('mentions'))->assertSee('EVC, RCCM test')->assertSee('Personne Test');
    }

    public function test_admin_link_and_empty_mobile_banner_are_hidden_from_readers(): void
    {
        Campaign::where('slot', 'mobile')->delete();
        Cache::flush();
        $this->get('/')->assertDontSee('Espace admin')->assertDontSee('data-ad-mobile', false);
        $this->actingAs($this->admin())->get('/')->assertDontSee('Espace admin');
        $this->get(route('apropos'))->assertOk()->assertDontSee('ab-equipe', false)->assertDontSee('<h2>La rédaction</h2>', false);
        $this->get(route('annoncer'))->assertOk()->assertDontSee('Tarifs de lancement')->assertSee('Demander une proposition');
    }

    public function test_scheduler_heartbeat_and_retention(): void
    {
        Artisan::call('schedule:run');
        $this->assertNotNull(Cache::get('vox.scheduler.heartbeat'));
        $old = Lead::create(['kind' => 'Contact', 'name' => 'A', 'email' => 'a@exemple.test', 'subject' => 'S', 'message' => 'Ancien message']);
        $old->forceFill(['created_at' => now()->subYears(4)])->save();
        $new = Lead::create(['kind' => 'Contact', 'name' => 'B', 'email' => 'b@exemple.test', 'subject' => 'S', 'message' => 'Message récent']);
        Artisan::call('vox:prune');
        $this->assertNull(Lead::find($old->id));
        $this->assertNotNull(Lead::find($new->id));
    }

    public function test_empty_sitemaps_are_not_declared(): void
    {
        Publication::query()->delete();
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('publications.xml');
    }

    public function test_unreachable_smtp_never_crashes_user_management(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
        $this->actingAs($this->admin())->post(route('admin.users.invite'), ['name' => 'Test Invité', 'email' => 'invite@exemple.test', 'role' => 'Journaliste', 'author' => '1'])
            ->assertRedirect()->assertSessionHas('err');
        $u = User::where('email', 'invite@exemple.test')->firstOrFail();
        $this->put(route('admin.users.update', $u), ['resend' => 1])->assertRedirect()->assertSessionHas('err');
        auth()->logout();
        $this->post(route('admin.password.email'), ['email' => $u->email])->assertRedirect()->assertSessionHas('ok');
    }

    public function test_author_profile_can_be_detached_and_other_fields_are_kept(): void
    {
        $u = User::whereNotNull('author_id')->where('role', '!=', 'Administrateur')->firstOrFail();
        $role = $u->role;
        $this->actingAs($this->admin())->put(route('admin.users.update', $u), ['author_id' => ''])->assertSessionHas('ok');
        $this->assertNull($u->fresh()->author_id);
        $this->assertSame($role, $u->fresh()->role);
        $this->put(route('admin.users.update', $u), ['active' => 0])->assertSessionHas('ok');
        $this->assertFalse($u->fresh()->active);
        $this->delete(route('admin.users.destroy', $u))->assertSessionHas('ok');
        $this->assertNull(User::find($u->id));
    }

    public function test_invitation_lasts_seven_days_and_accepts_a_simple_password(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $this->actingAs($this->admin())->post(route('admin.users.invite'), ['name' => 'Invité', 'email' => 'sept@exemple.test', 'role' => 'Journaliste'])->assertSessionHas('ok');
        auth()->logout();
        $u = User::where('email', 'sept@exemple.test')->firstOrFail();
        $token = null;
        \Illuminate\Support\Facades\Notification::assertSentTo($u, \Illuminate\Auth\Notifications\ResetPassword::class, function ($n) use (&$token, $u) {
            $token = $n->token;
            $html = (string) $n->toMail($u)->render();
            $this->assertStringContainsString('7 jours', $html);
            $this->assertStringContainsString('ne fonctionne pas', $html);
            $this->assertStringNotContainsString('having trouble', $html);

            return true;
        });
        $form = fn ($p) => ['token' => $token, 'email' => $u->email, 'password' => $p, 'password_confirmation' => $p];
        $this->travel(6)->days();
        Artisan::call('auth:clear-resets', ['name' => 'invitations']);
        foreach (['abc1234', 'abcdefgh', '12345678'] as $refused) {
            $this->post(route('admin.password.update'), $form($refused))->assertSessionHasErrors('password');
        }
        $this->post(route('admin.password.update'), $form('abcd1234'))->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($u->fresh());
    }

    public function test_links_expire_after_their_own_delay(): void
    {
        $guest = User::create(['name' => 'N', 'email' => 'n@exemple.test', 'password' => 'x', 'role' => 'Journaliste', 'active' => true]);
        $known = $this->admin();
        $known->forceFill(['last_login_at' => now()])->save();
        $try = function (User $u, int $days) {
            $token = \Illuminate\Support\Facades\Password::broker(User::passwordBroker($u))->createToken($u);
            $this->travel($days)->days();
            $this->post(route('admin.password.update'), ['token' => $token, 'email' => $u->email, 'password' => 'abcd1234', 'password_confirmation' => 'abcd1234'])->assertSessionHasErrors('email');
            $this->travelBack();
        };
        $try($guest, 8);
        $try($known, 3);
    }

    public function test_article_list_shows_thumbnails_and_editor_is_visual(): void
    {
        $m = \App\Models\Media::create(['name' => 'c.webp', 'path' => 'c.webp', 'type' => 'Image', 'variants' => [960 => 'c-960.webp', 480 => 'c-480.webp']]);
        $a = Article::published()->latestFirst()->firstOrFail();
        $a->update(['cover_id' => $m->id, 'body' => Article::textToBody("## Titre\n\nUn **mot** <script>x</script>\n\n> Citation — Awa")]);
        $this->actingAs($this->admin())->get(route('admin.articles'))->assertOk()->assertSee('c-480.webp');
        $html = $this->get(route('admin.articles.edit', $a->id))->assertOk()->assertSee('<h2>Titre</h2>', false)->assertSee('<strong>mot</strong>', false)->assertSee('<blockquote>Citation — Awa</blockquote>', false)->getContent();
        $this->assertStringNotContainsString('<script>x', $html);
    }

    public function test_image_upload_answers_the_editor_in_json(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $this->actingAs($this->admin())->post(route('admin.media.store'), ['files' => [UploadedFile::fake()->image('a.jpg', 600, 400)]], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonStructure(['files' => [['id', 'url', 'name']]]);
    }

    public function test_taxonomy_tabs_and_rubrique_order(): void
    {
        $this->actingAs($this->admin());
        foreach (['', '?onglet=thematiques', '?onglet=dossiers', '?onglet=opportunites', '?onglet=inconnu', '?onglet[]=x'] as $q) $this->get('/admin/rubriques'.$q)->assertOk();
        $ids = fn () => \App\Models\Rubrique::orderBy('position')->pluck('id')->all();
        $before = $ids();
        $this->post(route('admin.rubriques.move', $before[1]), ['sens' => 'haut'])->assertSessionHas('ok');
        $this->assertSame([$before[1], $before[0]], array_slice($ids(), 0, 2));
        $this->post(route('admin.rubriques.move', $before[1]), ['sens' => 'haut'])->assertSessionHas('ok');
        $this->assertSame($before[1], $ids()[0]);
    }

    public function test_legal_pages_are_complete_and_linked(): void
    {
        foreach (['mentions', 'confidentialite', 'conditions', 'plan'] as $r) {
            $this->get(route($r))->assertOk()->assertDontSee('à compléter')->assertSee(route('conditions'), false);
            $this->get('/sitemaps/pages.xml')->assertSee(route($r));
        }
        $this->get(route('confidentialite'))->assertSee('2013-450')->assertSee('ARTCI');
    }

    public function test_robots_protect_private_areas_for_ai_bots_and_llms_is_well_formed(): void
    {
        $robots = $this->get('/robots.txt')->getContent();
        $group = substr($robots, strpos($robots, 'User-agent: GPTBot'));
        foreach (['/admin', '/recherche', '/api/', '/nl/', '/pub/'] as $p) $this->assertStringContainsString('Disallow: '.$p, $group);
        $llms = $this->get('/llms.txt')->assertOk()->getContent();
        $this->assertSame(1, preg_match_all('/^# /m', $llms));
        $this->assertStringContainsString('## Optional', $llms);
        foreach (preg_grep('/^- \\[/', explode("\n", $llms)) as $line) $this->assertMatchesRegularExpression('/^- \\[[^\\[\\]]+\\]\\(https?:\\/\\/[^\\s)]+\\)(: .+)?$/u', $line);
    }

    public function test_feeds_contain_no_markup_syntax_and_thin_pages_are_not_indexed(): void
    {
        $a = Article::published()->latestFirst()->firstOrFail();
        $a->update(['body' => Article::textToBody("Un **mot** et [un lien](https://exemple.test).\n\n- un\n- deux")]);
        $this->assertSame("Un mot et un lien.\n\nun\ndeux", $a->plainText());
        $this->get('/feed')->assertOk()->assertSee('<strong>mot</strong>', false);
        $t = \App\Models\Theme::create(['slug' => 'vide', 'name' => 'Vide']);
        $this->get(route('theme', $t))->assertOk()->assertSee('noindex', false);
        $this->get('/sitemaps/taxonomies.xml')->assertDontSee('/theme/vide');
    }

    public function test_single_email_address_across_the_site(): void
    {
        $this->setSetting(['email_redaction' => 'contact@voxtechglobal.com', 'email_partners' => 'autre@voxtechglobal.com']);
        foreach (['contact', 'apropos', 'mentions', 'confidentialite', 'conditions', 'annoncer', 'home'] as $r) {
            preg_match_all('/[a-z.]+@voxtechglobal\.com/', $this->get(route($r))->assertOk()->getContent(), $m);
            $this->assertSame(['contact@voxtechglobal.com'], array_values(array_unique($m[0])), $r);
        }
    }

    public function test_traffic_sources_count_visits_and_not_internal_clicks(): void
    {
        $row = fn ($session, $source) => \App\Models\PageView::create(['path' => '/', 'visitor' => $session, 'session' => $session, 'source' => $source, 'device' => 'mobile', 'created_at' => now()->subMinute()]);
        $row('a', 'search'); $row('a', 'direct'); $row('a', 'direct'); $row('b', 'direct');
        $n = collect(app(\App\Services\Analytics::class)->visitsBy('source', 7))->pluck('n', 'k');
        $this->assertSame(1, $n['search']);
        $this->assertSame(1, $n['direct']);
        foreach ([7, 30, 90, 365] as $p) $this->actingAs($this->admin())->get(route('admin.stats', ['periode' => $p]))->assertOk()->assertSee('Moteurs de recherche');
    }

    public function test_reading_an_article_does_not_change_its_update_date(): void
    {
        $a = Article::published()->latestFirst()->firstOrFail();
        \Illuminate\Support\Facades\DB::table('articles')->where('id', $a->id)->update(['updated_at' => '2026-01-02 03:04:05', 'views' => 0]);
        $html = $this->withHeader('User-Agent', 'Mozilla/5.0 Chrome/140 Safari')->get($a->url())->assertOk()->getContent();
        $this->assertSame(1, $a->fresh()->views);
        $this->assertSame('2026-01-02 03:04:05', $a->fresh()->updated_at->format('Y-m-d H:i:s'));
        $this->assertStringContainsString('Écrire un commentaire', $html);
        $side = substr($html, strpos($html, 'Les plus lus'), 2500);
        $this->assertStringNotContainsString('href="'.$a->url().'"', strstr($side, '</ol>', true));
    }

    public function test_article_classification_is_valid_and_empty_filters_are_hidden(): void
    {
        $map = json_decode(file_get_contents(database_path('data/article-classification.json')), true);
        $this->assertCount(300, $map);
        $this->seed(\Database\Seeders\EditorialSeeder::class);
        $subs = \App\Models\Rubrique::pluck('subs')->flatten()->all();
        foreach ($map as [$sub, $theme]) {
            $this->assertContains($sub, $subs);
            $this->assertTrue($theme === null || \App\Models\Theme::where('slug', $theme)->exists());
        }
        $r = \App\Models\Rubrique::firstOrFail();
        $r->update(['subs' => [...$r->subs, 'Sous-rubrique vide']]);
        \App\Support\SiteCache::flush();
        $this->get(route('rubrique', $r))->assertOk()->assertDontSee('Sous-rubrique vide');
    }

    public function test_home_shows_each_article_only_once(): void
    {
        $tpl = Article::published()->firstOrFail()->getAttributes();
        unset($tpl['id']);
        foreach (\App\Models\Rubrique::pluck('id') as $r) {
            for ($i = 0; $i < 14; $i++) {
                Article::insert(array_merge($tpl, ['slug' => "h-$r-$i", 'rubrique_id' => $r, 'nature' => 'Article', 'verdict' => null, 'is_featured' => false, 'published_at' => now()->subMinutes($i + 1)->toDateTimeString()]));
            }
        }
        \App\Support\SiteCache::flush();
        $this->get('/')->assertOk();
        $h = \Illuminate\Support\Facades\Cache::get('vox.home');
        $ids = collect(['hero', 'flash', 'latest', 'talents', 'innovations', 'startups', 'campus', 'decryptOthers'])->flatMap(fn ($k) => $h[$k]->pluck('id'))
            ->concat([$h['decryptFeature']?->id, $h['factcheck']?->id, $h['spotlight']?->id])->filter();
        $this->assertSame($ids->unique()->count(), $ids->count());
    }
}
