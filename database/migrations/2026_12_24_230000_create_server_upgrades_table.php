<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A server on its way to a bigger plan. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('server_upgrades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('from_plan_id')->nullable();
            $table->unsignedBigInteger('to_plan_id');
            // As they were when the customer agreed.
            $table->decimal('old_price', 10, 2);
            $table->decimal('new_price', 10, 2);
            $table->string('status')->default('running')->index();
            $table->string('step')->default('waiting');
            // The cloud company's number of what it is doing now.
            $table->string('reference')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('step_at')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('server_upgrades');
    }
};
