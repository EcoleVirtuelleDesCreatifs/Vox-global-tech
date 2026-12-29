<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Bibliothèque : vraie image de couverture pour chaque publication. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('publications', fn (Blueprint $t) => $t->foreignId('cover_id')->nullable()->constrained('media')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('publications', fn (Blueprint $t) => $t->dropConstrainedForeignId('cover_id'));
    }
};
