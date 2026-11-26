<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Bank reconciliation: "my account shows X". The app balance at that moment
| and the difference are kept for the history; a non-zero difference creates
| a balance adjustment (linked, so deleting it is visible here).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reconciliations', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->date('month'); // first day of the reconciled month
            $table->date('reconciled_on');
            $table->decimal('statement_balance', 15, 2); // what the bank shows
            $table->decimal('app_balance', 15, 2);       // actual balance of the app before the adjustment
            $table->decimal('difference', 15, 2);        // statement − app
            $table->foreignId('balance_adjustment_id')->nullable()->constrained('balance_adjustments')->nullOnDelete();
            $table->foreignId('asset_id')->nullable()->constrained('assets')->nullOnDelete();
            $table->text('note')->nullable(); // encrypted
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['workspace_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reconciliations');
    }
};
