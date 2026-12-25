<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The brand's pictures for the dark theme, and which theme a user has chosen. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            $table->text('logo_dark')->nullable()->after('logo');
            $table->text('icon_dark')->nullable()->after('icon');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->string('theme', 10)->default('system');
        });
    }

    public function down(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            $table->dropColumn(['logo_dark', 'icon_dark']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('theme');
        });
    }
};
