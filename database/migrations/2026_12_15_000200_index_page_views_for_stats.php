<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('page_views', function (Blueprint $t) {
            $t->index(['created_at', 'session', 'visitor'], 'page_views_stats_index');
        });
    }

    public function down(): void
    {
        Schema::table('page_views', fn (Blueprint $t) => $t->dropIndex('page_views_stats_index'));
    }
};
