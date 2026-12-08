<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Month-end settlement of a shared budget ("péréquation"):
| - who keeps the family cash box (a member, or the joint account: null)
|   and the strict mode of the space;
| - lines shared in equal parts (personal allowance, charity);
| - the usual payer of a recurring expense;
| - one locked snapshot per closed month (figures of each member), and the
|   money taken out of the cash box (shared by percentages, or to a goal).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspaces', function (Blueprint $table) {
            $table->foreignId('cash_keeper_id')->nullable()->after('split_mode')->constrained('users')->nullOnDelete();
            $table->boolean('settlement_strict')->default(false)->after('cash_keeper_id');
            // Who pays an expense by default: "joint" (the joint account) or "member" (whoever records it).
            $table->string('payer_default', 10)->default('joint')->after('settlement_strict');
        });

        Schema::table('categories', function (Blueprint $table) {
            // Shared in equal parts, each member deemed to pay their part.
            $table->boolean('equal_parts')->default(false)->after('is_essential');
        });

        Schema::table('recurring_rules', function (Blueprint $table) {
            $table->foreignId('paid_by')->nullable()->after('member_id')->constrained('users')->nullOnDelete();
        });

        Schema::create('month_settlements', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->date('month'); // first day
            $table->boolean('strict')->default(false);
            $table->foreignId('keeper_id')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('cash_before', 15, 2);
            $table->decimal('withdrawals', 15, 2);
            $table->decimal('surplus', 15, 2);
            $table->decimal('cash_after', 15, 2);
            $table->decimal('deficit_after', 15, 2);
            $table->json('snapshot'); // the whole report, as computed when closing
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at');
            $table->timestamp('settled_at')->nullable();
            $table->foreignId('settled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['workspace_id', 'month']);
        });

        Schema::create('month_settlement_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('month_settlement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // a deleted account keeps the history
            foreach (['due', 'catch_up', 'paid', 'equal', 'position', 'owed_before', 'repaid', 'owed_after', 'catch_up_next'] as $col) {
                $table->decimal($col, 15, 2);
            }
            $table->unique(['month_settlement_id', 'user_id']);
        });

        Schema::create('cash_withdrawals', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->date('month'); // month whose closing counts it (first day)
            // Handed out when closing that month (from its surplus), or taken during the month.
            $table->boolean('at_closing')->default(false);
            $table->foreignId('month_settlement_id')->nullable()->constrained()->cascadeOnDelete();
            $table->decimal('amount', 15, 2);
            $table->string('label', 120)->nullable();
            $table->foreignId('goal_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('goal_movement_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['workspace_id', 'month']);
        });

        Schema::create('cash_withdrawal_shares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_withdrawal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // a deleted account keeps the history
            $table->decimal('percent', 5, 2);
            $table->decimal('amount', 15, 2);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_withdrawal_shares');
        Schema::dropIfExists('cash_withdrawals');
        Schema::dropIfExists('month_settlement_members');
        Schema::dropIfExists('month_settlements');
        Schema::table('recurring_rules', function (Blueprint $table) {
            $table->dropConstrainedForeignId('paid_by');
        });
        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('equal_parts');
        });
        Schema::table('workspaces', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cash_keeper_id');
            $table->dropColumn(['settlement_strict', 'payer_default']);
        });
    }
};
