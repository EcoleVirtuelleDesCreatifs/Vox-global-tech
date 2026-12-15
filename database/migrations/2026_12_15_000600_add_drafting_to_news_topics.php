<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Desk VOX : rédaction des brouillons, contrôle des faits et relecture. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('news_topics', function (Blueprint $t) {
            $t->string('draft_state', 20)->nullable()->index();
            $t->unsignedTinyInteger('draft_tries')->default(0);
            $t->string('draft_error', 250)->nullable();
            $t->json('notes')->nullable();
            $t->json('checks')->nullable();
            $t->longText('draft_text')->nullable();
            $t->longText('final_text')->nullable();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('news_topics', function (Blueprint $t) {
            $t->dropConstrainedForeignId('reviewed_by');
            $t->dropIndex(['draft_state']);
            $t->dropColumn(['draft_state', 'draft_tries', 'draft_error', 'notes', 'checks', 'draft_text', 'final_text', 'reviewed_at']);
        });
    }
};
