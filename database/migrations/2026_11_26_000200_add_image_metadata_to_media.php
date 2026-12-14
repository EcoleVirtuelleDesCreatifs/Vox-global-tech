<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media', function (Blueprint $table) {
            $table->string('credit')->nullable();
            $table->string('source_url', 500)->nullable();
            $table->string('license')->nullable();
            $table->string('caption', 500)->nullable();
            $table->json('variants')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('media', fn (Blueprint $table) => $table->dropColumn(['credit', 'source_url', 'license', 'caption', 'variants']));
    }
};
