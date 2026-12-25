<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What a line is made of, to read it in any language. null: an older line, which stays English. */
return new class extends Migration
{
    private const LOGS = ['activities', 'admin_activities'];

    public function up(): void
    {
        foreach (self::LOGS as $log) {
            Schema::table($log, fn (Blueprint $table) => $table->text('parts')->nullable()->after('content'));
        }
    }

    public function down(): void
    {
        foreach (self::LOGS as $log) {
            Schema::table($log, fn (Blueprint $table) => $table->dropColumn('parts'));
        }
    }
};
