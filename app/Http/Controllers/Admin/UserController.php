<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Article;
use App\Models\Author;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Throwable;

class UserController extends Controller
{
    public function index()
    {
        $users = User::with('author')->orderByDesc('active')->orderBy('name')->get();
        $counts = Article::selectRaw('author_id, COUNT(*) as n')->groupBy('author_id')->pluck('n', 'author_id');

        return view('admin.users', ['users' => $users, 'counts' => $counts, 'authors' => Author::orderBy('name')->get()]);
    }

    /** Envoie le lien de choix du mot de passe ; un incident SMTP est journalisé, jamais affiché en erreur 500. */
    protected function sendLink(User $user): string
    {
        try {
            return Password::broker(User::passwordBroker($user))->sendResetLink(['email' => $user->email]);
        } catch (Throwable $e) {
            Log::error('Invitation impossible : '.$e->getMessage(), ['user' => $user->id]);
            Password::broker(User::passwordBroker($user))->deleteToken($user); // sans cela, la nouvelle tentative serait refusée pendant une minute

            return 'mail.failed';
        }
    }

    public function invite(Request $r)
    {
        $d = $r->validate(['name' => 'required|string|max:100', 'email' => 'required|email|unique:users,email', 'role' => ['required', Rule::in(User::ROLES)],
            'author' => 'nullable|boolean'], ['email.unique' => 'Un compte existe déjà avec cette adresse.']);
        $authorId = null;
        if ($r->boolean('author') && in_array($d['role'], ['Administrateur', 'Rédacteur en chef', 'Journaliste', 'Contributeur'], true)) {
            // Homonyme d'un collègue : sa fiche, donc ses articles, ne sont pas partagées
            $slug = $base = Str::slug($d['name']) ?: 'auteur';
            for ($i = 2; User::whereHas('author', fn ($q) => $q->where('slug', $slug))->exists(); $i++) $slug = $base.'-'.$i;
            $authorId = Author::firstOrCreate(['slug' => $slug], ['name' => $d['name'], 'role' => $d['role'], 'bio' => ''])->id;
        }
        $u = User::create($d + ['password' => Str::random(40), 'active' => true, 'author_id' => $authorId]);
        $status = $this->sendLink($u);
        ActivityLog::record('a invité '.$u->name.' ('.$u->role.')');

        return $status === Password::RESET_LINK_SENT
            ? back()->with('ok', 'Invitation envoyée à '.$u->email.'.')
            : back()->with('err', 'Compte créé, mais l’e-mail d’invitation n’a pas pu partir. Vérifiez les réglages SMTP (Diagnostic), puis cliquez sur « Renvoyer l’invitation ».');
    }

    public function update(Request $r, User $user)
    {
        $d = $r->validate(['role' => ['nullable', Rule::in(User::ROLES)], 'active' => 'nullable|boolean', 'author_id' => 'nullable|exists:authors,id', 'resend' => 'nullable|boolean']);
        if ($user->is($r->user()) && (($d['role'] ?? $user->role) !== 'Administrateur' || $r->has('active') && ! $r->boolean('active'))) {
            return back()->with('err', 'Vous ne pouvez pas retirer vos propres droits d’administrateur.');
        }
        if ($r->boolean('resend')) {
            if (! $user->active) return back()->with('err', 'Ce compte est désactivé : réactivez-le avant d’envoyer un lien.');
            return match ($this->sendLink($user)) {
                Password::RESET_LINK_SENT => back()->with('ok', 'Nouveau lien envoyé à '.$user->email.'.'),
                Password::RESET_THROTTLED => back()->with('err', 'Un lien vient déjà d’être envoyé à '.$user->email.'. Patientez une minute.'),
                default => back()->with('err', 'L’e-mail n’a pas pu partir. Vérifiez les réglages SMTP (Diagnostic).'),
            };
        }
        if (isset($d['role']) && $d['role'] !== $user->role) ActivityLog::record('a changé le rôle de '.$user->name.' en '.$d['role']);
        if ($r->has('active') && $r->boolean('active') !== $user->active) ActivityLog::record(($r->boolean('active') ? 'a réactivé ' : 'a désactivé ').$user->name);
        $changes = array_filter(['role' => $d['role'] ?? null]);
        if ($r->has('author_id')) $changes['author_id'] = $d['author_id'] ?? null; // « — » retire la fiche auteur
        if ($r->has('active')) $changes['active'] = $r->boolean('active');
        $user->update($changes);

        return back()->with('ok', 'Utilisateur mis à jour.');
    }

    public function destroy(Request $r, User $user)
    {
        if ($user->is($r->user())) return back()->with('err', 'Vous ne pouvez pas supprimer votre propre compte.');
        if ($user->role === 'Administrateur' && User::where('role', 'Administrateur')->where('active', true)->count() <= 1) {
            return back()->with('err', 'Il doit rester au moins un administrateur actif.');
        }
        $user->delete();
        ActivityLog::record('a supprimé le compte de '.$user->name);

        return back()->with('ok', 'Compte supprimé.');
    }

    public function profile(Request $r)
    {
        return view('admin.profile', ['u' => $r->user()->load('author')]);
    }

    public function updateProfile(Request $r)
    {
        $u = $r->user();
        $d = $r->validate(['name' => 'required|string|max:100', 'email' => ['required', 'email', Rule::unique('users')->ignore($u->id)],
            'bio' => 'nullable|string|max:600', 'same_as' => 'nullable|string|max:800',
            'current_password' => [Rule::requiredIf(fn () => $r->filled('password') || mb_strtolower((string) $r->input('email')) !== mb_strtolower($u->email)), 'nullable', 'current_password'],
            'password' => ['nullable', 'confirmed', PasswordRule::min(8)->letters()->numbers(), \App\Support\LeakedPassword::rule()]],
            ['current_password.required' => 'Saisissez votre mot de passe actuel pour changer d’adresse e-mail ou de mot de passe.', 'current_password.current_password' => 'Mot de passe actuel incorrect.', 'password.confirmed' => 'La confirmation ne correspond pas.', 'password.min' => '8 caractères minimum.']);
        $u->fill(['name' => $d['name'], 'email' => $d['email']]);
        if (! empty($d['password'])) $u->forceFill(['password' => $d['password'], 'remember_token' => Str::random(60)]);
        $u->save();
        if (! empty($d['password'])) $u->closeSessions($r->session()->getId());
        if ($u->author) {
            $u->author->update(['bio' => $d['bio'] ?? $u->author->bio, 'name' => $d['name'],
                'same_as' => array_values(array_filter(array_map('trim', preg_split('/\R/', (string) ($d['same_as'] ?? '')))))]);
        }
        ActivityLog::record('a mis à jour son profil'.(! empty($d['password']) ? ' et son mot de passe' : ''));
        if (! empty($d['password'])) {
            \App\Services\Notifier::send($u->email, new \App\Mail\VoxMail('Votre mot de passe a été modifié', 'Mot de passe modifié',
                ['Bonjour '.e($u->name).',', 'Le mot de passe de votre compte '.e(setting('name')).' vient d’être modifié.', 'Si vous n’êtes pas à l’origine de ce changement, réinitialisez-le immédiatement et prévenez un administrateur.'],
                ['label' => 'Réinitialiser mon mot de passe', 'url' => route('admin.password.request')], [],
                [['Date', now()->format('d/m/Y à H:i')], ['Adresse IP', (string) $r->ip()]]));
        }

        return back()->with('ok', 'Profil enregistré.');
    }
}
