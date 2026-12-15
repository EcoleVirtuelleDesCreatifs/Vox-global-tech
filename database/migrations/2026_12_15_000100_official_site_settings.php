<?php

use App\Models\Setting;
use App\Support\Settings;
use Illuminate\Database\Migrations\Migration;

/** Site officiel : IndexNow actif, adresse e-mail unique, hébergeur complet (modifiables dans Réglages). */
return new class extends Migration
{
    public function up(): void
    {
        if (Setting::where('key', 'indexnow')->exists()) {
            app(Settings::class)->set(['indexnow' => true]);
        }
        if (Setting::where('key', 'email_redaction')->first()?->value === 'redaction@voxtechglobal.com') {
            app(Settings::class)->set(['email_redaction' => Settings::DEFAULTS['email_redaction']]);
        }
        Setting::where('key', 'email_partners')->delete();
        app(Settings::class)->flush();
        $old = Setting::where('key', 'legal_host')->first();
        if ($old && $old->value === 'LWS (Ligne Web Services), www.lws.fr') {
            app(Settings::class)->set(['legal_host' => Settings::DEFAULTS['legal_host']]);
        }
    }

    public function down(): void {}
};
