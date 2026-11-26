<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Debts between people: money I owe someone (i_owe) and money someone owes
| me (owed_to_me), with partial repayments. The remaining balance and the
| "overdue" state are always computed, never stored.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('debts', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('direction', 12); // i_owe | owed_to_me
            $table->string('person_name', 120);
            $table->decimal('amount', 15, 2); // original amount, always positive
            $table->date('started_on');
            $table->date('due_date')->nullable();
            // true: the money went through my account on started_on (borrowed or lent now);
            // false: debt that existed before, the balance is not touched.
            $table->boolean('affects_balance')->default(true);
            $table->string('status', 10)->default('open'); // open | settled | cancelled
            $table->timestamp('settled_at')->nullable();
            $table->text('note')->nullable(); // encrypted
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['workspace_id', 'status']);
            $table->index(['workspace_id', 'started_on']);
        });

        Schema::create('debt_payments', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('debt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 15, 2); // always positive
            $table->date('paid_on');
            $table->text('note')->nullable(); // encrypted
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['workspace_id', 'paid_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('debt_payments');
        Schema::dropIfExists('debts');
    }
};
