<?php

namespace App\Services\Desk;

use App\Models\AiUsage;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/** Appels à l'API Claude : réponse structurée, recherche web, suivi du coût et plafond mensuel. */
class Claude
{
    public const MODELS = [
        'claude-sonnet-5-5' => 'Sonnet 5.5 · équilibré (conseillé)',
        'claude-opus-5-5' => 'Opus 5.5 · plus fin, deux fois plus cher',
        'claude-haiku-5-5' => 'Haiku 5.5 · rapide et très économique',
    ];
    private const URL = 'https://api.anthropic.com/v1';
    private const SEARCH_PRICE = 0.01; // dollars par recherche web

    /** Clé enregistrée dans l'admin (chiffrée), sinon celle du fichier .env. */
    public static function key(): ?string
    {
        if (filled($stored = setting('desk_key'))) {
            try {
                return Crypt::decryptString($stored);
            } catch (Throwable) {
                // clé d'application changée : la clé doit être saisie de nouveau
            }
        }

        return config('services.claude.key') ?: null;
    }

    public static function model(): string
    {
        $m = (string) setting('desk_model');

        return isset(self::MODELS[$m]) ? $m : 'claude-sonnet-5-5';
    }

    public function ready(): bool
    {
        return filled(self::key());
    }

    /** Vérifie la clé sans rien dépenser. */
    public function test(): void
    {
        $res = $this->send(fn ($h) => $h->timeout(15)->get(self::URL.'/models/'.self::model()));
        $this->check($res);
    }

    /** Réponse structurée selon un schéma JSON. */
    public function json(string $task, string $system, string $prompt, array $schema, int $maxTokens = 12000): array
    {
        $this->reserve(mb_strlen($system.$prompt) / 2, $maxTokens);
        $res = $this->send(fn ($h) => $h->post(self::URL.'/messages', [
            'model' => self::model(), 'max_tokens' => $maxTokens, 'system' => $system,
            'messages' => [['role' => 'user', 'content' => $prompt]],
            'output_config' => ['format' => ['type' => 'json_schema', 'schema' => $schema]],
        ]));
        $this->check($res);
        $this->spend($task, $res);
        $data = json_decode(collect($res->json('content'))->where('type', 'text')->pluck('text')->implode(''), true);
        if ($res->json('stop_reason') !== 'end_turn' || ! is_array($data)) {
            Log::warning('Desk VOX, réponse inexploitable : '.$res->json('stop_reason'));
            throw new RuntimeException($res->json('stop_reason') === 'refusal' ? 'L’IA a refusé de traiter ce sujet.' : 'La réponse de l’IA est inexploitable.');
        }

        return $data;
    }

    /**
     * Recherche web : l'IA lit les pages et rend des notes.
     *
     * @return array{text:string, pages:array<int,array{url:string,title:string,text:string}>}
     */
    public function research(string $task, string $system, string $prompt, int $searches = 3, int $fetches = 5): array
    {
        $messages = [['role' => 'user', 'content' => $prompt]];
        $text = '';
        $pages = [];
        for ($turn = 0; $turn < 4; $turn++) {
            $this->reserve(mb_strlen($system.$prompt) / 2 + 120000, 8000);
            $res = $this->send(fn ($h) => $h->post(self::URL.'/messages', [
                'model' => self::model(), 'max_tokens' => 8000, 'system' => $system, 'messages' => $messages,
                'tools' => [
                    ['type' => 'web_search_20250305', 'name' => 'web_search', 'max_uses' => $searches],
                    ['type' => 'web_fetch_20250910', 'name' => 'web_fetch', 'max_uses' => $fetches, 'max_content_tokens' => 6000],
                ],
            ]));
            $this->check($res);
            $this->spend($task, $res);
            foreach ($res->json('content') ?? [] as $b) {
                $c = $b['content'] ?? null;
                if ($b['type'] === 'text') {
                    $text .= $b['text'];
                } elseif ($b['type'] === 'web_search_tool_result' && is_array($c) && array_is_list($c)) {
                    foreach ($c as $r) {
                        $pages[$r['url']] ??= ['url' => $r['url'], 'title' => (string) ($r['title'] ?? ''), 'text' => ''];
                    }
                } elseif ($b['type'] === 'web_fetch_tool_result' && ($c['type'] ?? '') === 'web_fetch_result') {
                    $src = $c['content']['source'] ?? [];
                    $pages[$c['url']] = ['url' => $c['url'], 'title' => (string) ($c['content']['title'] ?? $pages[$c['url']]['title'] ?? ''), 'text' => ($src['type'] ?? '') === 'text' ? mb_substr((string) $src['data'], 0, 30000) : ''];
                }
            }
            if ($res->json('stop_reason') !== 'pause_turn') {
                break;
            }
            // Le message est renvoyé tel quel (décodé en objets pour ne pas altérer les objets vides)
            $messages[] = ['role' => 'assistant', 'content' => json_decode($res->body())->content];
        }
        if (! in_array($res->json('stop_reason'), ['end_turn'], true) || blank($text)) {
            throw new RuntimeException($res->json('stop_reason') === 'refusal' ? 'L’IA a refusé de traiter ce sujet.' : 'La recherche n’a pas abouti.');
        }

        return ['text' => trim($text), 'pages' => array_values($pages)];
    }

    /** @return array{0:float,1:float} dollars par million de tokens lus et écrits */
    private function prices(): array
    {
        return config('services.claude.prices')[self::model()] ?? [10, 50];
    }

    /** Estimation prudente avant chaque appel : le plafond ne doit pas être dépassé. */
    private function reserve(float $in, int $out): void
    {
        if (! $this->ready()) {
            throw new RuntimeException('Aucune clé API Claude n’est enregistrée.');
        }
        [$pi, $po] = $this->prices();
        if (AiUsage::monthCost() + ($in * $pi + $out * $po) / 1e6 > (float) setting('desk_budget')) {
            throw new RuntimeException('Le plafond de dépense du mois est atteint.');
        }
    }

    private function send(callable $call): Response
    {
        try {
            return $call(Http::timeout(280)->connectTimeout(10)->withHeaders([
                'x-api-key' => (string) self::key(), 'anthropic-version' => config('services.claude.version'),
            ]));
        } catch (Throwable $e) {
            Log::warning('Desk VOX, API injoignable : '.$e->getMessage());
            throw new RuntimeException('L’API Claude est injoignable depuis le serveur.');
        }
    }

    private function check(Response $res): void
    {
        if ($res->successful()) {
            return;
        }
        $msg = mb_substr((string) $res->json('error.message'), 0, 300);
        Log::warning('Desk VOX, API '.$res->status().' : '.$msg);
        throw new RuntimeException(match (true) {
            in_array($res->status(), [401, 403], true) => 'La clé API Claude est refusée.',
            $res->status() === 429 => 'Trop de demandes à l’API Claude : réessayez dans quelques minutes.',
            $res->status() >= 500 => 'L’API Claude est momentanément indisponible.',
            str_contains($msg, 'not enabled') => 'La recherche web est désactivée sur votre compte Claude (Settings › Capabilities).',
            stripos($msg, 'credit') !== false => 'Le crédit de votre compte Claude est épuisé.',
            default => 'L’API Claude a refusé la demande (code '.$res->status().').',
        });
    }

    private function spend(string $task, Response $res): void
    {
        [$pi, $po] = $this->prices();
        $in = (int) $res->json('usage.input_tokens') + (int) $res->json('usage.cache_creation_input_tokens') + (int) $res->json('usage.cache_read_input_tokens');
        $out = (int) $res->json('usage.output_tokens');
        AiUsage::create(['task' => $task, 'model' => self::model(), 'input_tokens' => $in, 'output_tokens' => $out,
            'cost' => ($in * $pi + $out * $po) / 1e6 + (int) $res->json('usage.server_tool_use.web_search_requests') * self::SEARCH_PRICE]);
    }
}
