<?php

namespace Tests\Feature;

use App\Models\Article;
use Tests\TestCase;

class ArticleEditorTest extends TestCase
{
    public function test_editor_has_formatting_and_preview_controls(): void
    {
        $this->actingAs($this->admin())->get(route('admin.articles.create'))->assertOk()
            ->assertSee('data-writing-editor', false)->assertSee('data-write-command="table"', false)
            ->assertSee('data-write-command="restore"', false)->assertSee('editor.js');
    }

    public function test_preview_renders_markdown_without_executable_html(): void
    {
        $response = $this->actingAs($this->admin())->postJson(route('admin.articles.preview'), [
            'text' => "Un **texte clair**.\n\n- Premier point\n- Deuxième point\n\n<script>alert(1)</script>\n\n[lien](javascript:alert%281%29)",
        ])->assertOk();
        $html = $response->json('html');
        $this->assertStringContainsString('<strong>texte clair</strong>', $html);
        $this->assertStringContainsString('<ul>', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('href="javascript:', $html);
    }

    public function test_preview_is_restricted_and_input_is_bounded(): void
    {
        $this->postJson(route('admin.articles.preview'), ['text' => 'Texte'])->assertUnauthorized();
        $this->actingAs($this->userWithRole('Commercial'))->postJson(route('admin.articles.preview'), ['text' => 'Texte'])->assertForbidden();
        $this->actingAs($this->admin())->postJson(route('admin.articles.preview'), ['text' => str_repeat('a', 100001)])->assertUnprocessable();
    }

    public function test_lists_survive_editing_and_render_on_the_public_article(): void
    {
        $text = "## À retenir\n\nUn **texte simple** pour les lecteurs.\n\n- Premier point\n- Deuxième point";
        $article = Article::published()->firstOrFail();
        $article->update(['body' => Article::textToBody($text)]);
        $this->assertSame($text, $article->bodyToText());
        $this->get($article->url())->assertOk()->assertSee('<strong>texte simple</strong>', false)->assertSee('<ul>', false);
    }

    public function test_contact_and_legal_pages_do_not_display_the_address(): void
    {
        $this->get(route('contact'))->assertOk()->assertDontSee('<dt>Adresse</dt>', false)->assertDontSee('Abidjan, Côte d’Ivoire');
        $this->get(route('mentions'))->assertOk()->assertDontSee('Adresse :')->assertDontSee('Abidjan, Côte d’Ivoire');
    }
}
