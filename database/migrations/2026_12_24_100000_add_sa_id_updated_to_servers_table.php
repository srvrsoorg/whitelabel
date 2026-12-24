<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `sa_server_id` of a server made before v8 is a number of the old ServerAvatar. It is used again only
 * once the new one was found by the server's IP and this says so.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('servers', function (Blueprint $table) {
            $table->boolean('sa_id_updated')->default(false)->after('sa_server_id');
        });
    }

    public function down(): void
    {
        Schema::table('servers', function (Blueprint $table) {
            $table->dropColumn('sa_id_updated');
        });
    }
};
