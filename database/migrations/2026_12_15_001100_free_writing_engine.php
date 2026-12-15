<?php

use App\Models\Setting;
use App\Support\Settings;
use Illuminate\Database\Migrations\Migration;

/** Le moteur de rédaction par défaut devient gratuit. Une clé Claude déjà enregistrée reste rattachée à Claude. */
return new class extends Migration
{
    public function up(): void
    {
        if (filled(setting('desk_key')) && ! Setting::whereKey('desk_provider')->exists()) {
            app(Settings::class)->set(['desk_provider' => 'claude']);
        }
    }

    public function down(): void {}
};
