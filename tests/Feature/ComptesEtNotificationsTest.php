<?php

namespace Tests\Feature;

use App\Mail\VoxMail;
use App\Models\Media;
use App\Models\Rubrique;
use App\Models\Submission;
use App\Models\User;
use App\Services\Notifier;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ComptesEtNotificationsTest extends TestCase
{
    private function membre(string $role, array $plus = []): User
    {
        return User::factory()->create($plus + ['role' => $role, 'active' => true]);
    }

    private function proposer(): void
    {
        $this->post(route('proposer.store'), ['kind' => Submission::KINDS[0], 'name' => 'Awa Koné', 'email' => 'awa@example.com', 'project' => 'Robot agricole',
            'country' => 'Côte d’Ivoire', 'category' => Rubrique::value('name'), 'description' => str_repeat('Un projet utile. ', 4), 'ok' => '1', '_t' => time() - 30])
            ->assertSessionHasNoErrors()->assertSessionHas('talent_sent');
    }

    public function test_sans_tache_planifiee_une_proposition_de_talent_previent_tout_de_suite_les_deux_cotes(): void
    {
        config(['queue.default' => 'database']);
        Cache::forget('vox.scheduler.heartbeat');
        Mail::fake();
        $this->proposer();
        Mail::assertSent(VoxMail::class, fn ($m) => $m->hasTo('awa@example.com'));
        Mail::assertSent(VoxMail::class, fn ($m) => str_starts_with($m->mailSubject, 'Nouvelle proposition') && $m->hasReplyTo('awa@example.com'));
        Mail::assertNothingQueued();
    }

    public function test_avec_la_tache_planifiee_les_envois_passent_par_la_file(): void
    {
        config(['queue.default' => 'database']);
        Cache::put('vox.scheduler.heartbeat', now()->toIso8601String());
        Mail::fake();
        $this->proposer();
        Mail::assertQueued(VoxMail::class, 2);
        Cache::put('vox.scheduler.heartbeat', now()->subHour()->toIso8601String());
        $this->assertFalse(Notifier::workerAlive(), 'une tâche arrêtée depuis une heure ne compte plus');
    }

    public function test_si_le_serveur_d_envoi_refuse_l_e_mail_est_garde(): void
    {
        config(['queue.default' => 'database', 'mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
        Cache::forget('vox.scheduler.heartbeat');
        $this->proposer();
        $this->assertDatabaseCount('jobs', 2);
    }

    public function test_une_image_impossible_a_convertir_est_gardee_sans_erreur(): void
    {
        Storage::fake('public');
        $this->actingAs($this->membre('Administrateur'));
        foreach (['gif' => 'imagegif', 'png' => 'imagepng'] as $ext => $ecrire) {
            $im = imagecreate(60, 40);
            imagecolorallocate($im, 1, 2, 3);
            $f = tempnam(sys_get_temp_dir(), 'i');
            $ecrire($im, $f);
            $this->post(route('admin.media.store'), ['files' => [new UploadedFile($f, "Capture d’écran (1) & été.$ext", "image/$ext", null, true)]])->assertSessionHasNoErrors()->assertRedirect();
            $this->assertGreaterThan(0, Storage::disk('public')->size(Media::latest('id')->first()->path));
        }
        // Fichier tronqué : accepté ou refusé proprement, jamais d'erreur 500
        file_put_contents($f, substr(file_get_contents($f), 0, 60));
        $this->assertLessThan(500, $this->post(route('admin.media.store'), ['files' => [new UploadedFile($f, 'abime.png', 'image/png', null, true)]])->status());
    }

    public function test_parcours_complet_d_un_compte(): void
    {
        Notification::fake();
        $admin = $this->membre('Administrateur');
        foreach (User::ROLES as $i => $role) {
            $this->actingAs($admin)->post(route('admin.users.invite'), ['name' => "Membre $i", 'email' => "membre$i@example.com", 'role' => $role])->assertSessionHas('ok');
            $u = User::firstWhere('email', "membre$i@example.com");
            $jeton = null;
            Notification::assertSentTo($u, ResetPassword::class, function ($n) use (&$jeton) { $jeton = $n->token; return true; });
            auth()->logout();
            $this->get(route('admin.password.reset', ['token' => $jeton, 'email' => $u->email]))->assertOk();
            $mdp = 'Kx7-'.$i.'-baobab-ligne';
            $this->post(route('admin.password.update'), ['token' => $jeton, 'email' => $u->email, 'password' => $mdp, 'password_confirmation' => $mdp])->assertSessionHasNoErrors()->assertRedirect(route('admin.dashboard'));
            $this->get(route('admin.dashboard'))->assertOk();
            $this->post(route('admin.logout'));
            $this->post(route('admin.login.post'), ['email' => $u->email, 'password' => $mdp])->assertRedirect(route('admin.dashboard'));
            $this->assertAuthenticatedAs($u);
            // Chaque rôle n'ouvre que ses pages
            foreach (['users' => 'admin.users', 'settings' => 'admin.settings', 'ads' => 'admin.ads', 'newsletter' => 'admin.newsletter', 'library' => 'admin.library', 'stats' => 'admin.stats', 'moderate' => 'admin.comments', 'draft' => 'admin.articles.create'] as $droit => $page) {
                $this->assertSame($u->canDo($droit) ? 200 : 403, $this->get(route($page))->status(), "$role sur $page");
            }
            auth()->logout();
        }
    }

    public function test_un_compte_desactive_ne_peut_ni_recevoir_de_lien_ni_revenir(): void
    {
        Notification::fake();
        $u = $this->membre('Journaliste', ['active' => false, 'last_login_at' => now()]);
        $this->post(route('admin.password.email'), ['email' => $u->email])->assertSessionHas('ok');
        Notification::assertNothingSent();
        $jeton = Password::broker('users')->createToken($u);
        $this->post(route('admin.password.update'), ['token' => $jeton, 'email' => $u->email, 'password' => 'Kx7-baobab-ligne', 'password_confirmation' => 'Kx7-baobab-ligne'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $admin = $this->membre('Administrateur');
        $this->actingAs($admin)->put(route('admin.users.update', $u), ['resend' => 1])->assertSessionHas('err');
        $this->put(route('admin.users.update', $u), ['active' => 1])->assertSessionHas('ok');
        $this->travel(2)->minutes(); // un seul lien par minute
        $this->put(route('admin.users.update', $u), ['resend' => 1])->assertSessionHas('ok');
        Notification::assertSentTo($u, ResetPassword::class);
    }

    public function test_changer_d_adresse_demande_le_mot_de_passe(): void
    {
        $u = $this->membre('Journaliste', ['password' => Hash::make('Kx7-baobab-ligne')]);
        $this->actingAs($u)->put(route('admin.profile.update'), ['name' => $u->name, 'email' => 'autre@example.com'])->assertSessionHasErrors('current_password');
        $this->put(route('admin.profile.update'), ['name' => 'Nouveau nom', 'email' => $u->email])->assertSessionHasNoErrors();
        $this->put(route('admin.profile.update'), ['name' => $u->name, 'email' => 'autre@example.com', 'current_password' => 'Kx7-baobab-ligne'])->assertSessionHasNoErrors();
        $this->assertSame('autre@example.com', $u->fresh()->email);
    }

    public function test_deux_homonymes_n_ont_pas_la_meme_fiche_auteur(): void
    {
        Notification::fake();
        $this->actingAs($this->membre('Administrateur'));
        foreach (['a1@example.com', 'a2@example.com'] as $mail) {
            $this->post(route('admin.users.invite'), ['name' => 'Awa Traoré', 'email' => $mail, 'role' => 'Journaliste', 'author' => '1'])->assertSessionHas('ok');
        }
        $this->assertCount(2, User::where('name', 'Awa Traoré')->pluck('author_id')->filter()->unique());
    }

    public function test_aucune_page_avec_session_n_est_gardee_par_le_cache_de_l_hebergeur(): void
    {
        foreach (['/', '/contact', '/proposer'] as $page) {
            $r = $this->get($page)->assertOk()->assertHeader('X-Accel-Expires', '0');
            $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'), $page);
        }
    }
}
