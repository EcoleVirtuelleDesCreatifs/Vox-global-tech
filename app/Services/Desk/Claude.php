<?php

namespace App\Services\Desk;

use App\Models\AiUsage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/** Appels à l'API Claude, avec réponse structurée, suivi du coût et plafond mensuel. */
class Claude
{
    public function ready(): bool
    {
        return filled(config('services.claude.key'));
    }

    public function json(string $task, string $system, string $prompt, array $schema, int $maxTokens = 12000): array
    {
        if (! $this->ready()) {
            throw new RuntimeException('Aucune clé API Claude n’est enregistrée.');
        }
        $model = (string) config('services.claude.model');
        [$in, $out] = config('services.claude.prices')[$model] ?? [10, 50];
        // Estimation prudente avant l'appel : le plafond ne doit jamais être dépassé
        $worst = (mb_strlen($system.$prompt) / 2 * $in + $maxTokens * $out) / 1e6;
        if (AiUsage::monthCost() + $worst > (float) setting('desk_budget')) {
            throw new RuntimeException('Le plafond de dépense du mois est atteint.');
        }
        try {
            $res = Http::timeout(170)->connectTimeout(10)->withHeaders([
                'x-api-key' => config('services.claude.key'),
                'anthropic-version' => config('services.claude.version'),
            ])->post('https://api.anthropic.com/v1/messages', [
                'model' => $model, 'max_tokens' => $maxTokens, 'system' => $system,
                'messages' => [['role' => 'user', 'content' => $prompt]],
                'output_config' => ['format' => ['type' => 'json_schema', 'schema' => $schema]],
            ]);
        } catch (Throwable $e) {
            Log::warning('Desk VOX, API injoignable : '.$e->getMessage());
            throw new RuntimeException('L’API Claude est injoignable depuis le serveur.');
        }
        if (! $res->successful()) {
            Log::warning('Desk VOX, API '.$res->status().' : '.mb_substr((string) $res->json('error.message'), 0, 300));
            throw new RuntimeException(match (true) {
                $res->status() === 401 => 'La clé API Claude est refusée.',
                $res->status() === 429 => 'Trop de demandes à l’API Claude : réessayez dans quelques minutes.',
                $res->status() >= 500 => 'L’API Claude est momentanément indisponible.',
                default => 'L’API Claude a refusé la demande (code '.$res->status().'). Vérifiez votre crédit sur platform.claude.com.',
            });
        }
        $tin = (int) $res->json('usage.input_tokens') + (int) $res->json('usage.cache_creation_input_tokens') + (int) $res->json('usage.cache_read_input_tokens');
        $tout = (int) $res->json('usage.output_tokens');
        AiUsage::create(['task' => $task, 'model' => $model, 'input_tokens' => $tin, 'output_tokens' => $tout, 'cost' => ($tin * $in + $tout * $out) / 1e6]);

        $text = collect($res->json('content'))->where('type', 'text')->pluck('text')->implode('');
        $data = json_decode($text, true);
        if ($res->json('stop_reason') !== 'end_turn' || ! is_array($data)) {
            Log::warning('Desk VOX, réponse inexploitable : '.$res->json('stop_reason'));
            throw new RuntimeException('La réponse de l’IA est inexploitable.');
        }

        return $data;
    }
}
