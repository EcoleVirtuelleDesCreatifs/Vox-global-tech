<?php

namespace Tests\Feature;

use App\Models\{Article, Author, Campaign, Dossier, PageView, Rubrique, Subscriber};
use Database\Seeders\EditorialSeeder;
use Tests\TestCase;

class EditorialSeederTest extends TestCase
{
    protected bool $seed = false;

    public function test_admin_command_rejects_invalid_email_without_creating_an_account(): void
    {
        $count = \App\Models\User::count();
        $this->artisan('vox:admin')->expectsQuestion('Adresse e-mail du nouvel administrateur', 'invalide')->assertExitCode(1);
        $this->assertSame($count, \App\Models\User::count());
    }

    public function test_admin_command_creates_an_account_with_a_hashed_password(): void
    {
        $this->artisan('vox:admin')
            ->expectsQuestion('Adresse e-mail du nouvel administrateur', 'editorial-test@example.org')
            ->expectsQuestion('Nom affiché', 'Équipe de test')
            ->expectsQuestion('Mot de passe (12 caractères minimum, majuscule, minuscule, chiffre et symbole)', 'Test-Only!2026-Password')
            ->expectsQuestion('Confirmez le mot de passe', 'Test-Only!2026-Password')
            ->assertExitCode(0);
        $user = \App\Models\User::where('email', 'editorial-test@example.org')->sole();
        $this->assertSame('Administrateur', $user->role);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('Test-Only!2026-Password', $user->password));
    }

    public function test_editorial_import_is_repeatable_and_contains_only_sourced_content(): void
    {
        $before = [Article::count(), Author::count(), Campaign::count(), Subscriber::count(), PageView::count()];
        $this->seed(EditorialSeeder::class);
        $author = Author::where('slug', 'redaction-vox-tech-global')->sole();
        $article = $author->articles()->firstOrFail();
        $article->update(['title' => 'Titre modifié par la rédaction']);
        $this->seed(EditorialSeeder::class);

        $this->assertSame($before[0] + 10, Article::count());
        $this->assertSame(6, Rubrique::count());
        $this->assertSame($before[1] + 1, Author::count());
        $this->assertSame(10, Dossier::where('slug', 'ia-africaine-usages-competences-2026')->sole()->articles()->count());
        $this->assertSame('Titre modifié par la rédaction', $article->fresh()->title);
        $this->assertSame($before[2], Campaign::count());
        $this->assertSame($before[3], Subscriber::count());
        $this->assertSame($before[4], PageView::count());

        foreach ($author->articles as $item) {
            $this->assertNotEmpty($item->sources);
            $this->assertStringContainsString('https://', $item->sources[0]);
            $this->assertTrue($item->isLive());
            $this->assertGreaterThanOrEqual(150, $item->wordCount());
            $this->assertSame(0, $item->views);
            $this->get($item->url())->assertOk()->assertSee($item->title);
        }
        $this->get('/')->assertOk();
    }
}
