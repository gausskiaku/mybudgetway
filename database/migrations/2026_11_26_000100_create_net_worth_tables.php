<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Net worth: accounts and property valued by hand, one value per month
| (history). Debts I owe are subtracted from the debts module; the net
| worth itself is always computed, never stored.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assets', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('kind', 20); // checking | savings | investment | house | vehicle | other
            $table->text('note')->nullable(); // encrypted
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['workspace_id', 'archived_at']);
        });

        Schema::create('asset_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->date('month'); // first day of the month
            $table->decimal('value', 15, 2);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['asset_id', 'month']);
            $table->index(['workspace_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_values');
        Schema::dropIfExists('assets');
    }
};
