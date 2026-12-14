<?php

namespace Database\Seeders;

use App\Models\{AdSlot, Article, Author, Dossier, Rubrique, Theme};
use App\Support\{Settings, SiteCache};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class EditorialSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $structure = json_decode(file_get_contents(database_path('data/seed.json')), true, 512, JSON_THROW_ON_ERROR);
            foreach ($structure['RUBRIQUES'] as $i => $r) {
                Rubrique::firstOrCreate(['slug' => $r['id']], ['name' => $r['name'], 'pillar' => $r['pillar'], 'promise' => $r['promise'], 'description' => $r['desc'], 'subs' => $r['subs'], 'position' => $i]);
            }
            foreach ($structure['THEMES'] as $t) {
                Theme::firstOrCreate(['slug' => $t['id']], ['name' => $t['name']]);
            }
            foreach ($structure['AD_SLOTS'] as $i => $s) {
                AdSlot::firstOrCreate(['code' => $s['id']], ['name' => $s['name'], 'size' => $s['size'], 'location' => $s['where'], 'position' => $i]);
            }
            $author = Author::firstOrCreate(['slug' => 'redaction-vox-tech-global'], ['name' => 'La rédaction VOX TECH GLOBAL', 'role' => 'Veille et décryptage', 'bio' => 'Synthèses documentaires en français sur les talents, les innovations et les entreprises technologiques, avec une attention particulière à l’Afrique. Les annonces sont attribuées à leurs émetteurs et les sources sont indiquées en fin d’article.']);
            $items = json_decode(file_get_contents(database_path('data/editorial.json')), true, 512, JSON_THROW_ON_ERROR);
            foreach ($items as $item) {
                $body = Article::textToBody($item['text']);
                Article::firstOrCreate(['slug' => $item['slug']], [
                    'title' => $item['title'], 'chapo' => $item['chapo'], 'body' => $body,
                    'rubrique_id' => Rubrique::where('slug', $item['rubrique'])->sole()->id,
                    'theme_id' => Theme::where('slug', $item['theme'])->value('id'),
                    'sub' => $item['sub'], 'author_id' => $author->id, 'region' => 'Afrique',
                    'country' => $item['country'], 'type' => $item['type'] ?? 'article',
                    'nature' => $item['nature'], 'status' => 'publié', 'published_at' => $item['date'].' 09:00:00',
                    'read_time' => Article::estimateReadTime($item['chapo'].' '.$item['text']),
                    'tags' => $item['tags'], 'sources' => $item['sources'], 'views' => 0,
                    'is_featured' => $item['featured'] ?? false, 'is_sponsored' => false,
                    'verdict' => $item['verdict'] ?? null,
                    'seo_description' => $item['chapo'],
                ]);
            }
            \App\Models\Opportunity::firstOrCreate([
                'title' => 'Skilling Africa with Google : ressources de formation numérique',
                'organization' => 'Google',
            ], ['type' => 'Formation', 'location' => 'En ligne · Afrique', 'deadline' => null,
                'url' => 'https://blog.google/intl/en-africa/unlocking-africas-ai-potential-introducing-skilling-africa-with-google/']);
            $dossier = Dossier::firstOrCreate(['slug' => 'ia-africaine-usages-competences-2026'], [
                'title' => 'IA africaine : des usages aux compétences',
                'chapo' => 'Agriculture, santé, langues locales et formation : comprendre les annonces de novembre 2026 et les preuves qui restent à établir.',
                'tone' => 0, 'position' => 0,
            ]);
            $ids = Article::whereIn('slug', array_column($items, 'slug'))->pluck('id')->all();
            $dossier->articles()->syncWithoutDetaching($ids);
            foreach (['maintenance' => false, 'ads_on' => false, 'indexnow' => false, 'weekly_report' => false] as $key => $value) {
                \App\Models\Setting::firstOrCreate(['key' => $key], ['value' => $value]);
            }
        });
        app(Settings::class)->flush();
        SiteCache::flush();
    }
}
