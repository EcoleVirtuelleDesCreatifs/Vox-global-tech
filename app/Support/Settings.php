<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/** Réglages éditables depuis l'admin, avec valeurs par défaut et cache. */
class Settings
{
    public const DEFAULTS = [
        'name' => 'VOX TECH GLOBAL',
        'tagline' => 'La voix des talents, des innovations, des technologies et des actualités des small business émergents.',
        'per_page' => 12,
        'maintenance' => false,
        'seo_title' => 'VOX TECH GLOBAL : actualité tech et startups en Afrique',
        'seo_description' => 'Le média qui découvre et fait rayonner les talents, startups et innovations technologiques du monde, avec une attention particulière à l’Afrique.',
        'social' => ['facebook' => '', 'instagram' => '', 'linkedin' => '', 'tiktok' => '', 'youtube' => '', 'x' => ''],
        'comments_on' => true,
        'moderate' => true,
        'ads_on' => true,
        'ads_house' => false,        // « Votre publicité ici » dans les emplacements libres
        'ai_crawlers' => true,       // GEO : autoriser GPTBot, ClaudeBot, PerplexityBot…
        'indexnow' => true,          // ping Bing/Yandex/IndexNow à la publication
        'indexnow_key' => null,
        'google_verification' => '',
        'bing_verification' => '',
        'email_redaction' => 'contact@voxtechglobal.com',
        'phone' => '',
        'address' => 'Abidjan, Côte d’Ivoire',
        'legal_entity' => '',        // ex. « EVC SARL, RCCM CI-ABJ-… »
        'legal_director' => '',      // directeur·rice de la publication
        'legal_press' => '',         // récépissé de déclaration de publication, n° ANP…
        'legal_data' => '',          // référence de la déclaration ARTCI
        'legal_host' => 'LWS (Ligne Web Services), SAS, RCS Paris B 851 993 683, 10 rue Penthièvre, 75008 Paris, France, www.lws.fr',
        'notify_comments' => true,
        'notify_forms' => true,
        'weekly_report' => true,
        'xpaye_on' => false,         // guichet XPaye : Mobile Money et carte
        'xpaye_key' => '',           // clé secrète, chiffrée ; son préfixe choisit test ou réel
        'xpaye_secret' => '',        // secret des notifications, chiffré
        'chariow_on' => false,       // guichet de paiement de la bibliothèque
        'chariow_key' => '',         // clé API, chiffrée
        'chariow_secret' => '',      // secret des notifications de vente, chiffré
        'desk_on' => true,           // Desk VOX : veille et sujets du matin
        'desk_mail' => true,
        'desk_count' => 8,           // sujets proposés par édition
        'desk_budget' => 30,         // plafond mensuel de dépense IA, en dollars
        'desk_provider' => 'gemini', // moteur de rédaction : gemini, mistral, local (gratuits) ou claude (payant)
        'desk_key' => '',            // clé du moteur, chiffrée avec la clé de l'application
        'desk_url' => '',            // moteur « local » : adresse du serveur compatible
        'desk_local_model' => '',
        'desk_model' => 'claude-sonnet-5-5',
        'desk_hours' => [7, 12, 17], // heures des éditions de la veille
        'desk_week' => ['Startups et financements', 'Innovation africaine', 'Portrait d’un talent', 'Décryptage d’une actualité mondiale vue d’Afrique', 'Formations, métiers et opportunités', 'Le meilleur de la semaine', 'Le meilleur de la semaine'],
        'desk_words' => 600,
        'desk_searches' => 3,        // recherches web par article
        'desk_slots' => '09:00, 13:00, 18:00',
        'desk_author' => null,       // signature des brouillons (rédaction par défaut)
        'desk_style' => "- Une information claire dès la première phrase, puis des phrases courtes et concrètes.\n- Des chiffres toujours attribués à leur source.\n- Un passage qui explique ce que l’information change pour l’Afrique, quand les faits le permettent.\n- Un ton sobre et humain : pas de superlatifs, pas de formules creuses, pas de promesses.\n- Les mots techniques sont expliqués en quelques mots.\n- Des intertitres informatifs tous les deux ou trois paragraphes.",
        'desk_learned' => '',        // règles tirées des corrections de la rédaction
    ];

    protected ?array $cache = null;

    public function all(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }
        $stored = [];
        try {
            $stored = Cache::rememberForever('vox.settings', function () {
                return Schema::hasTable('settings') ? Setting::pluck('value', 'key')->all() : [];
            });
        } catch (Throwable) {
            $stored = [];
        }

        $all = array_replace(self::DEFAULTS, $stored);
        $all['email_partners'] = $all['email_redaction']; // une seule adresse sur tout le site

        return $this->cache = $all;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->all();
        if (str_contains($key, '.')) {
            return data_get($all, $key, $default);
        }

        return $all[$key] ?? $default;
    }

    public function set(array $values): void
    {
        foreach ($values as $key => $value) {
            Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        }
        $this->flush();
    }

    public function flush(): void
    {
        Cache::forget('vox.settings');
        $this->cache = null;
    }
}
