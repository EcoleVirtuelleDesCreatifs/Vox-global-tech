<?php

namespace App\Services\Desk;

use App\Models\AiUsage;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Moteur de rédaction interchangeable. Trois choix sont gratuits (Gemini, Mistral, ou votre propre serveur),
 * un seul est payant (Claude). La veille, la recherche et les contrôles sont ceux du site.
 */
class Ai
{
    public const PROVIDERS = [
        'gemini' => ['label' => 'Google Gemini · gratuit (conseillé)', 'free' => true, 'url' => 'https://generativelanguage.googleapis.com/v1beta/openai',
            'models' => ['gemini-3.8-flash', 'gemini-3.5-flash-lite', 'gemini-flash-lite-latest'], 'site' => 'https://aistudio.google.com/apikey', 'name' => 'Google Gemini'],
        'mistral' => ['label' => 'Mistral · gratuit', 'free' => true, 'url' => 'https://api.mistral.ai/v1',
            'models' => ['mistral-large-latest', 'mistral-small-latest'], 'site' => 'https://console.mistral.ai/', 'name' => 'Mistral'],
        'local' => ['label' => 'Votre propre serveur (Ollama) · gratuit', 'free' => true, 'url' => null, 'models' => [], 'site' => 'https://ollama.com/', 'name' => 'votre serveur'],
        'claude' => ['label' => 'Claude · payant', 'free' => false, 'url' => self::URL, 'models' => [], 'site' => 'https://platform.claude.com/', 'name' => 'Claude'],
    ];
    public const MODELS = [
        'claude-sonnet-5-5' => 'Sonnet 5.5 · équilibré (conseillé)',
        'claude-opus-5-5' => 'Opus 5.5 · plus fin, deux fois plus cher',
        'claude-haiku-5-5' => 'Haiku 5.5 · rapide et très économique',
    ];
    private const URL = 'https://api.anthropic.com/v1';
    private const GOOGLE = 'https://generativelanguage.googleapis.com/v1beta';
    private const SEARCH_PRICE = 0.01; // dollars par recherche web

    public static function provider(): string
    {
        $p = (string) setting('desk_provider');

        return isset(self::PROVIDERS[$p]) ? $p : 'gemini';
    }

    public static function info(): array
    {
        return self::PROVIDERS[self::provider()];
    }

    public static function free(): bool
    {
        return self::info()['free'];
    }

    /** Clé enregistrée dans l'admin, chiffrée. */
    public static function key(): ?string
    {
        if (filled($stored = setting('desk_key'))) {
            try {
                return Crypt::decryptString($stored);
            } catch (Throwable) {
                // clé d'application changée : la clé doit être saisie de nouveau
            }
        }

        return self::provider() === 'claude' ? (config('services.claude.key') ?: null) : null;
    }

    public static function model(): string
    {
        $m = (string) setting('desk_model');

        return isset(self::MODELS[$m]) ? $m : 'claude-sonnet-5-5';
    }

    public function ready(): bool
    {
        return self::provider() === 'local' ? filled(setting('desk_url')) && filled(setting('desk_local_model')) : filled(self::key());
    }

    /** Vérifie l'accès sans rien consommer. */
    public function test(): void
    {
        if (self::provider() === 'claude') {
            $this->check($this->send(fn ($h) => $h->timeout(15)->get(self::URL.'/models/'.self::model())));

            return;
        }
        if (self::provider() === 'gemini') {
            $res = $this->open(fn ($h) => $h->timeout(15)->withHeaders(['x-goog-api-key' => (string) self::key()])->get(self::GOOGLE.'/models', ['pageSize' => 1]), false);
            if ($res->status() !== 401) {
                $this->check($res);

                return;
            }
        }
        $this->check($this->open(fn ($h) => $h->timeout(15)->get($this->base().'/models')));
    }

    private function base(): string
    {
        return rtrim((string) (self::info()['url'] ?? setting('desk_url')), '/');
    }

    private function open(callable $call, bool $bearer = true): Response
    {
        try {
            $h = Http::timeout(self::provider() === 'local' ? 600 : 90)->connectTimeout(10)->acceptJson();

            return $call($bearer && filled(self::key()) ? $h->withToken(self::key()) : $h);
        } catch (Throwable $e) {
            Log::warning('Desk VOX, moteur injoignable : '.$e->getMessage());
            throw new RuntimeException('Le moteur de rédaction ('.self::info()['name'].') est injoignable depuis le serveur.');
        }
    }

    /** Moteurs gratuits : même dialogue pour tous. Si un modèle est saturé, le suivant prend le relais. */
    private function openJson(string $task, string $system, string $prompt, array $schema, int $maxTokens): array
    {
        $models = self::provider() === 'local' ? [(string) setting('desk_local_model')] : self::info()['models'];
        // Un modèle saturé il y a peu passe en dernier : inutile de l'attendre à chaque étape
        usort($models, fn ($a, $b) => Cache::has('vox.desk.sature.'.$a) <=> Cache::has('vox.desk.sature.'.$b));
        $res = $down = null;
        foreach ($models as $model) {
            try {
                [$res, $text, $in, $out, $end] = $this->chat($model, $system, $prompt, $task, $schema, $maxTokens, true);
            } catch (RuntimeException $e) {
                $down = $e; // trop lent ou injoignable : le modèle suivant prend le relais
                Cache::put('vox.desk.sature.'.$model, 1, 600);
                continue;
            }
            if (in_array($res->status(), [400, 422], true) && ! str_contains(strtolower($res->body()), 'api key')) {
                // Moteur sans schéma strict : le format est décrit dans la consigne
                [$res, $text, $in, $out, $end] = $this->chat($model, $system."\n\nRéponds uniquement par un objet JSON conforme à ce schéma :\n".json_encode($schema, JSON_UNESCAPED_UNICODE), $prompt, $task, $schema, $maxTokens, false);
            }
            if ($res->successful()) {
                $data = json_decode(trim(preg_replace('/^```(?:json)?|```$/m', '', trim($text))), true);
                AiUsage::create(['task' => $task, 'model' => $model, 'input_tokens' => $in, 'output_tokens' => $out, 'cost' => 0]);
                if (is_array($data) && self::conforms($data, $schema)) {
                    return $data;
                }
                Log::warning('Desk VOX, réponse inexploitable de '.$model.' : '.$end);
                continue;
            }
            if (! in_array($res->status(), [404, 429, 500, 502, 503, 529], true)) {
                break;
            }
            Cache::put('vox.desk.sature.'.$model, 1, 600);
        }
        if (! $res && $down) {
            throw $down;
        }
        if ($res?->successful()) {
            throw new RuntimeException('La réponse de l’IA est inexploitable. Réessayez.');
        }
        if ($res?->status() === 429) {
            throw new RuntimeException('Le quota gratuit est atteint pour le moment. Réessayez plus tard, au plus tard demain matin.');
        }
        $this->check($res);
        throw new RuntimeException('Le moteur de rédaction n’a pas répondu.');
    }

    /** @return array{0:Response,1:string,2:int,3:int,4:string} réponse, texte, tokens lus, tokens écrits, motif de fin */
    private function chat(string $model, string $system, string $prompt, string $task, array $schema, int $max, bool $strict): array
    {
        if (self::provider() === 'gemini') {
            // Accès natif de Google : le seul qui accepte à coup sûr les clés récentes (« AQ. »)
            $res = $this->open(fn ($h) => $h->withHeaders(['x-goog-api-key' => (string) self::key()])->post(self::GOOGLE.'/models/'.$model.':generateContent', [
                'system_instruction' => ['parts' => [['text' => $system]]], 'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
                'generationConfig' => ['maxOutputTokens' => $max, 'responseMimeType' => 'application/json'] + ($strict ? ['responseJsonSchema' => $schema] : [])
                    // Réflexion courte, conseillée par Google pour rédiger ; les modèles « lite » réfléchissent déjà au minimum
                    + ($strict && ! str_contains($model, 'lite') ? ['thinkingConfig' => ['thinkingLevel' => 'low']] : []),
            ]), false);
            if ($res->status() !== 401) {
                return [$res, collect($res->json('candidates.0.content.parts'))->reject(fn ($p) => ! empty($p['thought']))->pluck('text')->implode(''),
                    (int) $res->json('usageMetadata.promptTokenCount'), (int) $res->json('usageMetadata.candidatesTokenCount') + (int) $res->json('usageMetadata.thoughtsTokenCount'), (string) $res->json('candidates.0.finishReason')];
            }
        }
        $res = $this->open(fn ($h) => $h->post($this->base().'/chat/completions', ['model' => $model, 'max_tokens' => $max,
            'response_format' => $strict ? ['type' => 'json_schema', 'json_schema' => ['name' => $task, 'strict' => true, 'schema' => $schema]] : ['type' => 'json_object'],
            'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $prompt]]]));

        return [$res, (string) $res->json('choices.0.message.content'), (int) $res->json('usage.prompt_tokens'), (int) $res->json('usage.completion_tokens'), (string) $res->json('choices.0.finish_reason')];
    }

    /** Contrôle minimal : champs obligatoires et types attendus. */
    private static function conforms(mixed $v, array $s): bool
    {
        return match ($s['type'] ?? null) {
            'object' => is_array($v) && collect($s['required'] ?? [])->every(fn ($k) => array_key_exists($k, $v) && self::conforms($v[$k], $s['properties'][$k])),
            'array' => is_array($v) && array_is_list($v) && collect($v)->every(fn ($x) => self::conforms($x, $s['items'])),
            'string' => is_string($v), 'integer' => is_numeric($v), 'boolean' => is_bool($v),
            default => true,
        };
    }

    /** Réponse structurée selon un schéma JSON. */
    public function json(string $task, string $system, string $prompt, array $schema, int $maxTokens = 12000): array
    {
        if (! $this->ready()) {
            throw new RuntimeException('Aucun moteur de rédaction n’est connecté.');
        }
        if (self::provider() !== 'claude') {
            return $this->openJson($task, $system, $prompt, $schema, $maxTokens);
        }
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
            throw new RuntimeException('Aucun moteur de rédaction n’est connecté.');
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
        $msg = mb_substr((string) (data_get($res->json(), 'error.message') ?? data_get($res->json(), '0.error.message')), 0, 300);
        Log::warning('Desk VOX, API '.$res->status().' : '.$msg);
        throw new RuntimeException(match (true) {
            stripos($msg, 'leaked') !== false => 'Cette clé a été signalée comme divulguée et bloquée. Créez-en une nouvelle et ne la montrez à personne.',
            in_array($res->status(), [401, 403], true) || ($res->status() === 400 && stripos($res->body(), 'api key') !== false) => 'La clé est refusée par '.self::info()['name'].'.',
            $res->status() === 429 => 'Trop de demandes : réessayez dans quelques minutes.',
            $res->status() >= 500 => 'Le moteur de rédaction est momentanément indisponible.',
            str_contains($msg, 'not enabled') => 'La recherche web est désactivée sur votre compte Claude (Settings › Capabilities).',
            stripos($msg, 'credit') !== false => 'Le crédit de votre compte Claude est épuisé.',
            default => 'Le moteur de rédaction a refusé la demande (code '.$res->status().').',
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
