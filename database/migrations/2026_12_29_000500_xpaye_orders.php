<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Guichet XPaye : livraison par le site (fichier ou livre imprimé), commandes de test à part. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('publications', fn (Blueprint $t) => $t->string('delivery', 10)->default('fichier'));
        Schema::table('orders', function (Blueprint $t) {
            $t->string('provider', 10)->default('chariow')->index();
            $t->boolean('test')->default(false);
            $t->string('format', 10)->nullable();
            $t->string('address', 300)->nullable();
            $t->unsignedSmallInteger('downloads')->default(0);
            $t->timestamp('sent_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $t) {
            $t->dropIndex(['provider']);
            $t->dropColumn(['provider', 'test', 'format', 'address', 'downloads', 'sent_at']);
        });
        Schema::table('publications', fn (Blueprint $t) => $t->dropColumn('delivery'));
    }
};
