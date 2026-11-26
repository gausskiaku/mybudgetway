<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Debts as a plan: type, annual interest rate and minimum payment; planned
| recurring repayments ("100 a month to Mum") confirmed into real ones; the
| interest part of each repayment (it does not lower what is left to repay).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('debts', function (Blueprint $table) {
            // personal | bank_loan | credit_card | car_loan | student_loan | mortgage
            $table->string('kind', 20)->default('personal')->after('direction');
            $table->decimal('interest_rate', 7, 4)->nullable()->after('amount'); // annual %, e.g. 19.9900
            $table->decimal('minimum_payment', 15, 2)->nullable()->after('interest_rate');
        });

        Schema::create('debt_schedules', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('debt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 15, 2);
            $table->string('frequency', 10); // weekly | biweekly | monthly | quarterly | yearly
            $table->unsignedTinyInteger('day')->nullable(); // day of the month (monthly, quarterly, yearly)
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->timestamp('paused_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['workspace_id', 'debt_id']);
        });

        Schema::table('debt_payments', function (Blueprint $table) {
            $table->decimal('interest', 15, 2)->default(0)->after('amount'); // part of the amount that is interest
            $table->foreignId('debt_schedule_id')->nullable()->after('debt_id')->constrained('debt_schedules')->nullOnDelete();
            $table->date('scheduled_on')->nullable()->after('paid_on'); // occurrence confirmed by this payment
        });
    }

    public function down(): void
    {
        Schema::table('debt_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('debt_schedule_id');
            $table->dropColumn(['interest', 'scheduled_on']);
        });
        Schema::dropIfExists('debt_schedules');
        Schema::table('debts', function (Blueprint $table) {
            $table->dropColumn(['kind', 'interest_rate', 'minimum_payment']);
        });
    }
};
