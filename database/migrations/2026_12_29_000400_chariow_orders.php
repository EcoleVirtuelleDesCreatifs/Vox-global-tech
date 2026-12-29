<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Vente en ligne : produit Chariow de chaque publication et commandes payées sur le guichet. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('publications', fn (Blueprint $t) => $t->string('chariow_product', 120)->nullable());
        Schema::create('orders', function (Blueprint $t) {
            $t->id();
            $t->string('token', 40)->unique();
            $t->foreignId('publication_id')->nullable()->constrained()->nullOnDelete();
            $t->string('title');
            $t->string('sale_id', 80)->nullable()->unique();
            $t->string('status', 20)->default('en attente')->index();
            $t->string('first_name', 80);
            $t->string('last_name', 80);
            $t->string('email', 160)->index();
            $t->string('phone', 30);
            $t->string('country', 2);
            $t->decimal('amount', 12, 2)->nullable();
            $t->string('currency', 3)->nullable();
            $t->text('checkout_url')->nullable();
            $t->boolean('embedded')->default(false);
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
        Schema::table('publications', fn (Blueprint $t) => $t->dropColumn('chariow_product'));
    }
};
