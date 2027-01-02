<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Comment;
use App\Models\Lead;
use App\Models\Media;
use App\Models\Order;
use App\Models\Publication;
use App\Models\Submission;
use App\Models\Subscriber;
use App\Models\User;
use App\Services\Analytics;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Défauts trouvés pendant l'audit de janvier 2027. */
class CorrectionsJanvierTest extends TestCase
{
    private function membre(string $role): User
    {
        return User::factory()->create(['role' => $role, 'active' => true]);
    }

    public function test_un_desinscrit_ne_redevient_abonne_qu_apres_sa_confirmation(): void
    {
        $s = Subscriber::create(['email' => 'parti@example.com', 'confirmed_at' => now()->subYear(), 'unsubscribed_at' => now()->subMonth()]);
        $this->post('/newsletter', ['email' => 'parti@example.com']);
        $this->assertFalse($s->fresh()->isActive(), 'n’importe qui pourrait réinscrire une personne désinscrite');
        $this->get(route('newsletter.confirm', $s->token));
        $this->assertTrue($s->fresh()->isActive());
    }

    public function test_une_recherche_sans_mot_utile_ne_rend_pas_tout_le_site(): void
    {
        $this->getJson('/api/recherche?q=a+b')->assertOk()->assertJsonPath('results', []);
        $this->getJson('/api/recherche?q=%25%25')->assertOk()->assertJsonPath('results', []);
    }

    public function test_un_png_a_palette_est_accepte_et_une_photo_de_telephone_est_redressee(): void
    {
        Storage::fake('public');
        $this->actingAs($this->membre('Administrateur'));
        $im = imagecreate(300, 200);
        imagecolorallocate($im, 200, 16, 26);
        $png = tempnam(sys_get_temp_dir(), 'p').'.png';
        imagepng($im, $png);
        $this->post(route('admin.media.store'), ['files' => [new UploadedFile($png, 'logo.png', 'image/png', null, true)]])->assertSessionHasNoErrors()->assertRedirect();
        $m = Media::latest('id')->first();
        $this->assertSame('image/webp', $m->mime);
        $this->assertGreaterThan(0, Storage::disk('public')->size($m->path));

        // Photo prise à la verticale : 400 × 200 enregistrés, avec la consigne EXIF « tourner d'un quart de tour »
        $jpg = tempnam(sys_get_temp_dir(), 'p').'.jpg';
        imagejpeg(imagecreatetruecolor(400, 200), $jpg);
        $exif = "Exif\0\0MM\0*\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01\0\x06\0\0\0\0\0\0";
        file_put_contents($jpg, "\xFF\xD8\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr(file_get_contents($jpg), 2));
        $this->post(route('admin.media.store'), ['files' => [new UploadedFile($jpg, 'photo.jpg', 'image/jpeg', null, true)]])->assertSessionHasNoErrors();
        $m = Media::latest('id')->first();
        $this->assertSame([200, 400], [$m->width, $m->height]);
    }

    public function test_un_journaliste_n_agit_pas_en_groupe_sur_les_articles_des_autres(): void
    {
        $a = Article::published()->first();
        $j = $this->membre('Journaliste');
        $this->actingAs($j)->post(route('admin.articles.bulk'), ['ids' => [$a->id], 'do' => 'unpublish']);
        $this->assertTrue($a->fresh()->isLive());
        $a->update(['created_by' => $j->id]);
        $this->post(route('admin.articles.bulk'), ['ids' => [$a->id], 'do' => 'unpublish'])->assertSessionHas('ok', '1 article(s) repassé(s) en brouillon.');
        $this->assertFalse($a->fresh()->isLive());
    }

    public function test_un_contributeur_ne_met_pas_en_ligne_et_ne_supprime_pas_un_article_programme_ou_publie(): void
    {
        $c = $this->membre('Contributeur');
        $a = Article::published()->first();
        $a->update(['created_by' => $c->id, 'status' => 'programmé', 'published_at' => now()->addWeek()]);
        $this->actingAs($c)->put(route('admin.articles.update', $a->id), ['title' => $a->title, 'chapo' => $a->chapo, 'text' => $a->bodyToText(), 'type' => $a->type,
            'rubrique_id' => $a->rubrique_id, 'date' => now()->subDay()->format('Y-m-d'), 'time' => '08:00', 'action' => 'save'])->assertForbidden();
        $this->assertFalse($a->fresh()->isLive());
        $a->update(['status' => 'publié', 'published_at' => now()->subDay()]);
        $this->delete(route('admin.articles.destroy', $a->id))->assertForbidden();
        $a->update(['status' => 'brouillon']);
        $this->delete(route('admin.articles.destroy', $a->id))->assertRedirect();
    }

    public function test_la_boite_de_reception_respecte_les_roles(): void
    {
        Mail::fake();
        $s = Submission::create(['kind' => 'Un talent', 'name' => 'Awa', 'email' => 'awa@example.com', 'project' => 'Robot', 'category' => 'Talents', 'description' => str_repeat('x', 40)]);
        $pub = Lead::create(['kind' => 'Annonceur', 'name' => 'Marque', 'email' => 'm@example.com', 'message' => 'Budget confidentiel']);
        $msg = Lead::create(['kind' => 'Contact', 'name' => 'Lecteur', 'email' => 'l@example.com', 'message' => 'Bonjour à tous']);
        $this->actingAs($this->membre('Contributeur'));
        $this->post(route('admin.inbox.status', $s), ['status' => 'Refusée'])->assertForbidden();
        $this->delete(route('admin.inbox.submission.destroy', $s))->assertForbidden();
        $this->delete(route('admin.inbox.lead.destroy', $msg))->assertForbidden();
        $this->post(route('admin.inbox.read', $pub))->assertForbidden();
        $this->get(route('admin.inbox', ['onglet' => 'messages']))->assertOk()->assertDontSee('Budget confidentiel')->assertSee('Annonceurs et contact (1)')->assertDontSee('Supprimer ce message');
        $this->actingAs($this->membre('Commercial'));
        $this->delete(route('admin.inbox.lead.destroy', $pub))->assertRedirect();
        $this->actingAs($this->membre('Rédacteur en chef'));
        $this->post(route('admin.inbox.status', $s), ['status' => 'En étude'])->assertRedirect();
        $this->delete(route('admin.inbox.lead.destroy', $msg))->assertRedirect();
    }

    public function test_les_sources_de_visite_ne_confondent_pas_les_sites(): void
    {
        $src = fn (string $u) => app(Analytics::class)->source(Request::create('/', 'GET', [], [], [], ['HTTP_REFERER' => $u]))[0];
        foreach (['https://www.medianet.com/', 'https://fedex.com/', 'https://blog.netflix.com/', 'https://thankyou.com/'] as $u) {
            $this->assertSame('referral', $src($u), $u);
        }
        foreach (['https://t.co/abc', 'https://x.com/', 'https://m.facebook.com/', 'https://l.instagram.com/'] as $u) $this->assertSame('social', $src($u), $u);
        $this->assertSame('search', $src('https://www.google.ci/'));
        $this->assertSame('ai', $src('https://gemini.google.com/'));
    }

    public function test_des_parametres_en_tableau_ne_cassent_pas_l_administration(): void
    {
        $this->actingAs($this->membre('Administrateur'));
        foreach (['articles?q[]=x', 'articles?statut[]=x', 'mediatheque?q[]=x', 'mediatheque?m[]=1', 'reglages?onglet[]=x', 'calendrier?mois[]=x', 'recherche?q[]=x', 'commentaires?statut[]=x', 'abonnes?q[]=x', 'ventes?statut[]=x', 'desk?onglet[]=x', 'articles/nouveau?titre[]=x'] as $u) {
            $this->assertLessThan(400, $this->get('/admin/'.$u)->getStatusCode(), $u);
        }
    }

    public function test_changer_son_mot_de_passe_ferme_les_autres_sessions(): void
    {
        config(['session.driver' => 'database']);
        $u = $this->membre('Administrateur');
        \DB::table('sessions')->insert(['id' => 'autre-appareil', 'user_id' => $u->id, 'payload' => '', 'last_activity' => time()]);
        $this->actingAs($u)->put(route('admin.profile.update'), ['name' => $u->name, 'email' => $u->email, 'current_password' => 'password', 'password' => 'Nouveau2027x', 'password_confirmation' => 'Nouveau2027x'])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('sessions', ['id' => 'autre-appareil']);
    }

    public function test_une_publication_deja_vendue_reste_disponible_pour_ses_acheteurs(): void
    {
        $p = Publication::first();
        Order::create(['token' => Str::random(40), 'publication_id' => $p->id, 'title' => $p->title, 'first_name' => 'A', 'last_name' => 'B', 'email' => 'a@example.com', 'phone' => '0700000000', 'country' => 'CI', 'status' => 'payée', 'provider' => 'xpaye', 'format' => 'fichier', 'amount' => 1000]);
        $this->actingAs($this->membre('Administrateur'))->delete(route('admin.library.destroy', $p->id))->assertSessionHas('err');
        $this->assertModelExists($p);
    }

    public function test_repondre_a_une_reponse_reste_visible(): void
    {
        $a = Article::published()->first();
        $c = $a->comments()->create(['name' => 'Léa', 'email' => 'lea@example.com', 'text' => 'Question', 'status' => 'approuvé']);
        $r = $c->replies()->create(['article_id' => $a->id, 'name' => 'Rédaction', 'email' => 'r@example.com', 'text' => 'Réponse', 'status' => 'approuvé']);
        $this->actingAs($this->membre('Administrateur'))->post(route('admin.comments.reply', $r), ['text' => 'Une précision utile']);
        $this->assertSame($c->id, Comment::latest('id')->first()->parent_id);
        $this->get($a->url())->assertSee('Une précision utile');
    }

    public function test_alleger_les_images_ignore_les_fiches_sans_fichier(): void
    {
        Media::create(['name' => 'sans-fichier', 'type' => 'Image']);
        $this->artisan('vox:images')->assertSuccessful();
    }

    public function test_une_newsletter_refusee_par_le_serveur_n_est_pas_comptee_comme_envoyee(): void
    {
        Subscriber::query()->delete();
        $s = Subscriber::create(['email' => 'a@example.com', 'confirmed_at' => now()]);
        $nl = \App\Models\Newsletter::create(['subject' => 'Test', 'intro' => '', 'article_ids' => [Article::first()->id], 'status' => 'Programmée', 'recipients' => 1]);
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP'));
        (new \App\Jobs\SendNewsletter($nl))->handle();
        $this->assertSame(0, $nl->fresh()->recipients);
        $this->assertSame('Échec', $nl->fresh()->status);
        $this->assertDatabaseCount('newsletter_deliveries', 0);
    }

    public function test_le_plan_du_site_ne_date_pas_un_article_programme_avant_sa_parution(): void
    {
        $a = Article::indexable()->latestFirst()->first();
        Article::whereKey($a->id)->toBase()->update(['updated_at' => now()->subDays(5), 'published_at' => $when = now()->subHour()]);
        \App\Support\SiteCache::flush();
        $this->assertStringContainsString('<loc>'.$a->url().'</loc><lastmod>'.$when->toAtomString(), $this->get('/sitemaps/articles.xml')->getContent());
    }
}
