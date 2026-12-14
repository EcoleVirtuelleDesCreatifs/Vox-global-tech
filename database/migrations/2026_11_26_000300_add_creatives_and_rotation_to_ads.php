<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ad_slots', function (Blueprint $t) {
            $t->unsignedSmallInteger('rotation_seconds')->default(8);
            $t->string('rotation_order', 12)->default('aleatoire');
            $t->unsignedTinyInteger('max_ads')->default(6);
        });

        Schema::table('campaigns', function (Blueprint $t) {
            $t->string('advertiser_email')->nullable()->after('advertiser');
            $t->string('format', 10)->default('texte')->after('slot');
            $t->string('image_path')->nullable()->after('format');
            $t->string('image_mobile_path')->nullable()->after('image_path');
            $t->unsignedSmallInteger('image_width')->nullable()->after('image_mobile_path');
            $t->unsignedSmallInteger('image_height')->nullable()->after('image_width');
            $t->string('alt', 200)->nullable()->after('image_height');
            $t->unsignedTinyInteger('weight')->default(5)->after('alt');
            $t->unsignedBigInteger('max_impressions')->nullable()->after('budget');
        });
    }

    public function down(): void
    {
        Schema::table('campaigns', fn (Blueprint $t) => $t->dropColumn(['advertiser_email', 'format', 'image_path', 'image_mobile_path', 'image_width', 'image_height', 'alt', 'weight', 'max_impressions']));
        Schema::table('ad_slots', fn (Blueprint $t) => $t->dropColumn(['rotation_seconds', 'rotation_order', 'max_ads']));
    }
};
