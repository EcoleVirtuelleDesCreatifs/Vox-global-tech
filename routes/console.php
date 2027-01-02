<?php

use App\Http\Controllers\Admin\ArticleController;
use App\Mail\VoxMail;
use App\Models\ActivityLog;
use App\Models\Article;
use App\Models\BotVisit;
use App\Models\Campaign;
use App\Models\Comment;
use App\Models\Lead;
use App\Models\PageView;
use App\Models\SearchLog;
use App\Models\Submission;
use App\Models\Subscriber;
use App\Services\Analytics;
use App\Services\Diagnostic;
use App\Services\Notifier;
use App\Support\SiteCache;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Commandes VOX TECH GLOBAL
|--------------------------------------------------------------------------
| Une seule tâche cron suffit en production :
|   * * * * * cd /chemin/du/site && php artisan schedule:run >> /dev/null 2>&1
*/

Artisan::command('vox:admin', function () {
    $email = trim((string) $this->ask('Adresse e-mail du nouvel administrateur'));
    if (! filter_var($email, FILTER_VALIDATE_EMAIL) || \App\Models\User::where('email', $email)->exists()) {
        $this->error('Adresse invalide ou compte déjà existant. Aucun compte modifié.');

        return 1;
    }
    $name = trim((string) $this->ask('Nom affiché', 'Administration VOX TECH GLOBAL'));
    $password = $this->secret('Mot de passe (8 caractères minimum, avec lettres et chiffres)');
    $validator = validator(['name' => $name, 'password' => $password], [
        'name' => ['required', 'string', 'max:80'],
        'password' => ['required', \Illuminate\Validation\Rules\Password::min(8)->letters()->numbers(), \App\Support\LeakedPassword::rule()],
    ]);
    if ($validator->fails()) {
        $this->error('Nom invalide ou mot de passe insuffisamment robuste. Aucun compte créé.');

        return 1;
    }
    if ($password !== $this->secret('Confirmez le mot de passe')) {
        $this->error('Les mots de passe ne correspondent pas. Aucun compte créé.');

        return 1;
    }
    \App\Models\User::create(['name' => $name, 'email' => $email, 'password' => $password,
        'role' => 'Administrateur', 'active' => true, 'email_verified_at' => now()]);
    $this->info('Compte administrateur créé. Connectez-vous sur /admin.');

    return 0;
})->purpose('Crée un administrateur avec saisie masquée du mot de passe, sans modifier les comptes existants');

Artisan::command('vox:mot-de-passe', function () {
    $email = trim((string) $this->ask('Adresse e-mail du compte'));
    $user = \App\Models\User::where('email', $email)->first();
    if (! $user) {
        $this->error('Aucun compte avec cette adresse. Comptes administrateurs : '.\App\Models\User::where('role', 'Administrateur')->pluck('email')->implode(', '));

        return 1;
    }
    $password = $this->secret('Nouveau mot de passe (8 caractères minimum, avec lettres et chiffres)');
    $validator = validator(['password' => $password], ['password' => ['required', \Illuminate\Validation\Rules\Password::min(8)->letters()->numbers(), \App\Support\LeakedPassword::rule()]]);
    if ($validator->fails() || $password !== $this->secret('Confirmez le mot de passe')) {
        $this->error($validator->errors()->first() ?: 'Les mots de passe ne correspondent pas.');

        return 1;
    }
    $user->forceFill(['password' => $password, 'remember_token' => \Illuminate\Support\Str::random(60)])->save();
    $user->closeSessions();
    $this->info('Mot de passe changé pour '.$email.'. Toutes ses sessions ouvertes sont fermées.');

    return 0;
})->purpose('Change le mot de passe d’un compte existant et ferme ses sessions');

Artisan::command('vox:publish-scheduled', function () {
    $due = Article::where('status', 'programmé')->where('published_at', '<=', now())->get();
    foreach ($due as $a) {
        $a->update(['status' => 'publié']);
        ArticleController::afterPublish($a);
        ActivityLog::record('a mis en ligne l’article programmé « '.$a->title.' »');
    }
    if ($due->count()) {
        SiteCache::flush();
    }
    $this->info($due->count().' article(s) programmé(s) mis en ligne.');
})->purpose('Met en ligne les articles programmés arrivés à échéance (IndexNow + e-mail à l’auteur)');

Artisan::command('vox:campaigns', function () {
    $today = now()->startOfDay();
    // Alerte 3 jours avant la fin
    $ending = Campaign::with('adSlot')->where('active', true)->whereNull('expiry_notified_at')
        ->whereDate('ends_on', '>=', $today)->whereDate('ends_on', '<=', $today->copy()->addDays(3))->get();
    foreach ($ending as $c) {
        $stats = [['Emplacement', $c->adSlot?->name ?? $c->slot], ['Impressions', nf($c->impressions)], ['Clics', nf($c->clicks)], ['CTR', str_replace('.', ',', (string) $c->ctr()).' %'], ['Budget', fcfa($c->budget)]];
        Notifier::send(Notifier::staff('email_partners', ['Administrateur', 'Commercial']), new VoxMail(
            'Fin de campagne le '.$c->ends_on->format('d/m') .' · '.$c->advertiser,
            'Une campagne publicitaire se termine bientôt',
            ['La campagne de **'.e($c->advertiser).'** sur l’emplacement « '.e($c->adSlot?->name ?? $c->slot).' » se termine le **'.$c->ends_on->format('d/m/Y').'**.', 'C’est le bon moment pour proposer un renouvellement à l’annonceur.'],
            ['label' => 'Gérer les publicités', 'url' => route('admin.ads')], [], $stats,
        ));
        if ($c->advertiser_email) {
            Notifier::send($c->advertiser_email, new VoxMail(
                'Votre campagne se termine le '.$c->ends_on->format('d/m/Y'),
                'Votre campagne arrive à son terme',
                ['Bonjour,', 'Votre campagne **'.e($c->title).'** sur '.e(setting('name')).' se termine le **'.$c->ends_on->format('d/m/Y').'**. Voici son bilan provisoire.'],
                null, ['Pour prolonger la diffusion ou préparer une nouvelle campagne, répondez simplement à cet e-mail.'], $stats,
                setting('email_partners') ?: null, setting('name'),
            ));
        }
        $c->forceFill(['expiry_notified_at' => now()])->save();
    }
    // Désactivation des campagnes échues
    $expired = Campaign::where('active', true)->whereDate('ends_on', '<', $today)->update(['active' => false]);
    if ($expired) {
        SiteCache::flush();
        ActivityLog::record('a mis en pause '.$expired.' campagne(s) arrivée(s) à échéance');
    }
    $this->info($ending->count().' alerte(s), '.$expired.' campagne(s) désactivée(s).');
})->purpose('Alerte la régie avant la fin des campagnes et désactive les campagnes échues');

Artisan::command('vox:weekly-report {--force : Envoyer même si le réglage est désactivé}', function (Analytics $an) {
    if (! setting('weekly_report') && ! $this->option('force')) {
        return $this->info('Rapport hebdomadaire désactivé dans les réglages.');
    }
    $s = $an->summary(7);
    $top = $an->topArticles(7, 5);
    $ai = array_sum(array_column($an->bots(7, 'ai'), 'n'));
    $d = fn ($v) => $v === null ? '' : ' ('.($v >= 0 ? '+' : '').$v.' %)';
    $lines = ['Voici l’audience de '.setting('name').' sur les 7 derniers jours.'];
    if ($top->count()) {
        $lines[] = '**Articles les plus lus :**';
        foreach ($top as $i => $t) {
            $lines[] = ($i + 1).'. '.e($t['article']->title).' — '.nf($t['n']).' lectures';
        }
    }
    $sent = Notifier::send(Notifier::staff('email_redaction', ['Administrateur', 'Rédacteur en chef']), new VoxMail(
        'Rapport d’audience hebdomadaire · '.setting('name'), 'Votre semaine en chiffres', $lines,
        ['label' => 'Ouvrir les statistiques', 'url' => route('admin.stats')], [],
        [['Visites', nf($s['visits']).$d($s['delta_visits'])], ['Visiteurs uniques', nf($s['uniques']).$d($s['delta_uniques'])],
            ['Pages vues', nf($s['pages']).$d($s['delta_pages'])], ['Taux de rebond', $s['bounce'].' %'],
            ['Passages de robots IA', nf($ai)], ['Nouveaux abonnés', nf(Subscriber::active()->where('confirmed_at', '>=', now()->subDays(7))->count())],
            ['Commentaires à modérer', nf(Comment::where('status', 'en attente')->count())], ['Propositions à traiter', nf(Submission::where('status', 'Nouvelle')->count())]],
    ));
    $this->info($sent ? 'Rapport envoyé.' : 'Aucun destinataire ou envoi impossible.');
})->purpose('Envoie le rapport d’audience hebdomadaire à la rédaction');

Artisan::command('vox:indexnow', function (\App\Services\IndexNow $in) {
    $urls = Article::published()->latestFirst()->limit(9000)->get()->map(fn ($a) => $a->url())->prepend(route('home'))->all();
    $this->line($in->submit($urls) ? count($urls).' adresses transmises à Bing, Yandex et aux moteurs partenaires.' : 'Envoi impossible : vérifiez que IndexNow est activé dans Réglages › Référencement.');
})->purpose('Transmet toutes les pages publiées aux moteurs compatibles IndexNow');

Artisan::command('vox:prune', function () {
    $pv = PageView::where('created_at', '<', now()->subMonths(13))->delete();
    $bv = BotVisit::where('created_at', '<', now()->subMonths(13))->delete();
    $sl = SearchLog::where('created_at', '<', now()->subMonths(13))->delete();
    $ns = Subscriber::whereNull('confirmed_at')->where('created_at', '<', now()->subDays(30))->delete();
    // Messages et propositions : trois ans maximum (politique de confidentialité)
    $ld = Lead::where('created_at', '<', now()->subYears(3))->delete() + Submission::where('created_at', '<', now()->subYears(3))->delete();
    \App\Models\NewsItem::where('created_at', '<', now()->subDays(30))->delete();
    \App\Models\NewsTopic::where('status', '!=', 'retenu')->where('day', '<', today()->subDays(30))->delete();
    \App\Models\AiUsage::where('created_at', '<', now()->subMonths(13))->delete();
    $this->info("Purge : $pv pages vues, $bv passages de robots, $sl recherches, $ns inscriptions jamais confirmées, $ld messages ou propositions de plus de trois ans.");
})->purpose('Purge RGPD : statistiques anciennes et inscriptions non confirmées');

Artisan::command('vox:diagnostic', function (Diagnostic $d) {
    $groups = $d->run();
    foreach ($groups as $title => $checks) {
        $this->line('');
        $this->line('<options=bold>'.$title.'</>');
        foreach ($checks as $c) {
            $icon = ['ok' => '<fg=green>✔</>', 'warn' => '<fg=yellow>!</>', 'fail' => '<fg=red>✘</>'][$c['status']] ?? '·';
            $this->line(" $icon {$c['label']} — {$c['detail']}");
        }
    }
    $this->line('');
    $this->info('Score global : '.$d->score($groups).' / 100');
})->purpose('Diagnostic technique, SEO et GEO du site en ligne de commande');

Artisan::command('vox:veille', function (\App\Services\Desk\FeedReader $feeds) {
    if (! setting('desk_on')) {
        return $this->info('Desk VOX désactivé dans ses réglages.');
    }
    $n = $feeds->collect();
    foreach (\App\Models\NewsSource::where('active', true)->orderBy('name')->get() as $s) {
        $this->line(($s->error ? '<fg=red>✘</> ' : '<fg=green>✔</> ').$s->name.($s->error ? ' : '.$s->error : ''));
    }
    $this->info($n.' nouveau(x) titre(s).');
})->purpose('Desk VOX : lit les sources suivies');

Artisan::command('vox:sujets {--mail : Envoyer aussi l’e-mail du matin}', function (\App\Services\Desk\FeedReader $feeds, \App\Services\Desk\NewsDesk $desk) {
    $lock = Cache::lock('vox.desk', 300);
    if (! $lock->get()) {
        return $this->info('Une préparation est déjà en cours.');
    }
    try {
        $feeds->collect();
        $topics = $desk->propose();
        $sent = $this->option('mail') && $desk->mail($topics);
    } finally {
        Cache::forget('vox.desk.run');
        $lock->release();
    }
    $this->info($topics->count().' sujet(s) proposé(s)'.($sent ? ', e-mail envoyé.' : '.'));
})->purpose('Desk VOX : prépare les sujets du jour');

Artisan::command('vox:rediger {sujet? : Numéro du sujet, sinon tous}', function (\App\Services\Desk\Writer $writer) {
    $start = time();
    $only = $this->argument('sujet');
    // Enchaîne les étapes, puis rend la main : la suite reprend à la minute suivante
    do {
        $done = false;
        foreach (\App\Models\NewsTopic::toDraft()->when($only, fn ($q) => $q->whereKey((int) $only))->get() as $t) {
            if ($writer->advance($t)) {
                $this->line($t->title.' : '.(\App\Models\NewsTopic::STEPS[$t->draft_state] ?? ($t->draft_state === 'pret' ? 'brouillon prêt' : 'échec, '.$t->draft_error)));
                $done = true;
                break; // l'ordre des priorités est recalculé après chaque étape
            }
        }
    } while ($done && time() - $start < 240);
})->purpose('Desk VOX : rédige les sujets retenus');

/*
|--------------------------------------------------------------------------
| Planification
|--------------------------------------------------------------------------
*/
// Témoin lu par Admin › Diagnostic pour savoir si le cron fonctionne
Schedule::call(fn () => Cache::put('vox.scheduler.heartbeat', now()->toIso8601String(), now()->addDay()))->everyMinute()->name('vox-heartbeat');
// Verrou de 35 minutes (une newsletter en prend 30 au plus) : si l'hébergeur coupe le processus, les e-mails repartent sans attendre 24 h
Schedule::command('queue:work --stop-when-empty --max-time=55 --tries=3')->everyMinute()->withoutOverlapping(35)->runInBackground();
Schedule::command('vox:publish-scheduled')->everyMinute()->withoutOverlapping(10);
Schedule::command('vox:campaigns')->dailyAt('07:30');
Schedule::command('vox:weekly-report')->weeklyOn(1, '08:00');
// Desk VOX : lecture des sources chaque heure, éditions aux heures choisies, et préparation demandée depuis l'admin
Schedule::command('vox:veille')->hourlyAt(12)->when(fn () => setting('desk_on') && ! in_array(now()->hour, \App\Services\Desk\NewsDesk::hours(), true))->withoutOverlapping(30)->runInBackground();
Schedule::command('vox:sujets --mail')->hourly()->when(fn () => setting('desk_on') && in_array(now()->hour, \App\Services\Desk\NewsDesk::hours(), true))->runInBackground();
Schedule::command('vox:sujets')->everyMinute()->when(fn () => Cache::has('vox.desk.run'))->name('vox-desk-demande')->withoutOverlapping(10)->runInBackground();
Schedule::command('vox:rediger')->everyMinute()->when(fn () => \App\Models\NewsTopic::whereIn('draft_state', array_keys(\App\Models\NewsTopic::STEPS))->exists())->withoutOverlapping(15)->runInBackground();
Schedule::command('vox:prune')->dailyAt('03:15');
Schedule::command('queue:prune-failed --hours=168')->daily();
Schedule::command('auth:clear-resets invitations')->everyFifteenMinutes();

Artisan::command('vox:ventes', function () {
    $open = \App\Models\Order::where('status', 'en attente');
    foreach ((clone $open)->whereNotNull('sale_id')->whereBetween('created_at', [now()->subDays(3), now()->subMinutes(3)])->oldest('updated_at')->limit(30)->get() as $o) {
        $o->sync();
        $o->touch(); // les suivantes passent au prochain tour
    }
    (clone $open)->where('created_at', '<', now()->subDays(3))->update(['status' => 'abandonnée']);
    $this->info('Ventes en attente vérifiées.');
})->purpose('Vérifie les paiements dont la notification n’est pas arrivée');

Schedule::command('vox:ventes')->everyTenMinutes()->withoutOverlapping(10)->when(fn () => \App\Models\Order::where('status', 'en attente')->exists());

Artisan::command('vox:images', function () {
    $disk = \Illuminate\Support\Facades\Storage::disk('public');
    $backup = \Illuminate\Support\Facades\Storage::disk('local');
    $before = $after = $n = 0;
    foreach (\App\Models\Media::where('type', 'Image')->whereNotNull('path')->get() as $m) {
        foreach (array_unique(array_filter([$m->path, ...array_values($m->variants ?? [])])) as $file) {
            $copy = 'images-originales/'.$file;
            if (! preg_match('/\.(webp|jpe?g)$/i', $file) || ! $disk->exists($file) || $disk->size($file) <= 100 * 1024 || $backup->exists($copy)) continue;
            $full = $disk->path($file);
            if (! \App\Services\MediaUploader::fitsInMemory($full) || ! ($im = @imagecreatefromstring($disk->get($file)))) continue;
            if (! $backup->put($copy, $disk->get($file))) continue; // pas de copie, pas de modification
            $old = $disk->size($file);
            imagepalettetotruecolor($im);
            imagealphablending($im, false);
            imagesavealpha($im, true);
            try {
                \App\Services\MediaUploader::encode($im, $full);
            } catch (\Throwable) {
                $disk->put($file, $backup->get($copy));
                continue;
            }
            imagedestroy($im);
            clearstatcache();
            if ($disk->size($file) >= $old) $disk->put($file, $backup->get($copy));
            [$before, $after, $n] = [$before + $old, $after + $disk->size($file), $n + 1];
        }
        if ($disk->exists((string) $m->path)) $m->update(['size' => (int) ceil($disk->size($m->path) / 1024)]);
    }
    $this->info($n.' image(s) allégée(s) : '.round($before / 1024).' Ko → '.round($after / 1024).' Ko. Originaux gardés dans storage/app/private/images-originales.');
})->purpose('Ramène les grandes photos sous 100 Ko, en gardant les originaux');

Artisan::command('vox:sauvegarde', function () {
    $file = 'sauvegardes/articles-'.now()->format('Y-m-d-His').'.json.gz';
    $data = [];
    foreach (['articles', 'media'] as $table) $data[$table] = \Illuminate\Support\Facades\DB::table($table)->orderBy('id')->get();
    if (! \Illuminate\Support\Facades\Storage::disk('local')->put($file, gzencode(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)))) {
        $this->error('Sauvegarde impossible : rien n’a été modifié.');

        return 1;
    }
    $this->info('Sauvegarde de '.count($data['articles']).' articles : storage/app/private/'.$file);

    return 0;
})->purpose('Copie les articles et les fiches des médias dans un fichier privé');
