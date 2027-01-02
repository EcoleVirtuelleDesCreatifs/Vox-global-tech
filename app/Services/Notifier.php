<?php

namespace App\Services;

use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Envoi centralisé des e-mails, jamais bloquant pour le visiteur (une erreur SMTP est journalisée, pas affichée).
 * La file d'attente n'est utilisée que si la tâche planifiée (cron) tourne vraiment : sinon les e-mails s'y
 * accumuleraient sans jamais partir. Dans ce cas, ils partent juste après la réponse au visiteur.
 */
class Notifier
{
    public static function send(string|array|null $to, Mailable $mail): bool
    {
        $to = array_values(array_filter((array) $to));
        if (! $to) {
            return false;
        }
        try {
            if (config('queue.default') === 'sync') {
                Mail::to($to)->send($mail);
            } elseif (self::workerAlive()) {
                Mail::to($to)->queue($mail);
            } elseif (app()->runningInConsole() && ! app()->runningUnitTests()) {
                self::sendOrQueue($to, $mail);
            } else {
                app()->terminating(fn () => self::sendOrQueue($to, $mail));
            }

            return true;
        } catch (Throwable $e) {
            Log::error('Envoi e-mail impossible : '.$e->getMessage(), ['to' => $to, 'mail' => $mail::class]);

            return false;
        }
    }

    /** La tâche planifiée laisse un témoin chaque minute. */
    public static function workerAlive(): bool
    {
        $seen = Cache::get('vox.scheduler.heartbeat');

        return $seen && Carbon::parse($seen)->gt(now()->subMinutes(10));
    }

    /** Envoi immédiat ; en cas d'incident SMTP, l'e-mail est gardé dans la file au lieu d'être perdu. */
    private static function sendOrQueue(array $to, Mailable $mail): void
    {
        $copy = clone $mail;
        try {
            Mail::to($to)->send($mail);
        } catch (Throwable $e) {
            Log::error('Envoi e-mail impossible, gardé en file d’attente : '.$e->getMessage(), ['mail' => $mail::class]);
            try {
                Mail::to($to)->queue($copy);
            } catch (Throwable $e) {
                Log::error('Mise en file impossible : '.$e->getMessage());
            }
        }
    }

    /** Adresses de la rédaction : réglage + administrateurs actifs. */
    public static function staff(string $setting = 'email_redaction', array $roles = ['Administrateur', 'Rédacteur en chef']): array
    {
        $emails = \App\Models\User::where('active', true)->whereIn('role', $roles)->pluck('email')->all();
        array_unshift($emails, setting($setting));

        return array_values(array_unique(array_filter($emails)));
    }
}
