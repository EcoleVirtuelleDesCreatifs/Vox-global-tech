<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTodayTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_dashboard_lists_only_articles_live_today(): void
    {
        $this->travelTo(now()->setTime(15, 0));
        Article::query()->update(['status' => 'publié', 'published_at' => now()->subDays(3)]);
        $this->actingAs(User::where('role', 'Administrateur')->first());
        $this->get('/admin')->assertOk()->assertSee('Aucun article publié aujourd’hui');

        [$live, $later, $draft, $yesterday] = Article::limit(4)->get()->all();
        $live->update(['published_at' => today()]);
        $later->update(['status' => 'programmé', 'published_at' => now()->addHours(2)]);
        $draft->update(['status' => 'brouillon', 'published_at' => now()->subHour()]);
        $yesterday->update(['published_at' => today()->subMinute()]);
        $this->get('/admin')->assertOk()->assertDontSee('Aucun article publié aujourd’hui')
            ->assertViewHas('todayArticles', fn ($l) => $l->pluck('id')->all() === [$live->id])->assertViewHas('todayCount', 1);
    }
}
