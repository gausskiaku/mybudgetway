<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rotating savings circles (tontine, ristourne, susu): everyone pays the same
 * amount at each turn and one person receives the pot.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('circles', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->decimal('contribution', 15, 2);
            $table->decimal('payout', 15, 2);
            $table->string('frequency', 15); // weekly | biweekly | monthly
            $table->date('start_date');
            $table->unsignedSmallInteger('rounds');
            $table->unsignedSmallInteger('my_round');
            $table->boolean('pays_own_round')->default(true);
            $table->string('status', 10)->default('active'); // active | ended
            $table->text('note')->nullable(); // encrypted
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['workspace_id', 'status']);
        });

        Schema::create('circle_movements', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('circle_id')->constrained()->cascadeOnDelete();
            $table->string('type', 15); // contribution | payout
            $table->unsignedSmallInteger('round');
            $table->decimal('amount', 15, 2);
            $table->date('occurred_on');
            // false: paid before using the app (part of the position, not of the balance)
            $table->boolean('counts')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['circle_id', 'type', 'round']);
            $table->index(['workspace_id', 'occurred_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('circle_movements');
        Schema::dropIfExists('circles');
    }
};
