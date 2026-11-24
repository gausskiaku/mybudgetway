<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Financial schema. Every financial table carries workspace_id (FK + index).
 * Money: DECIMAL(15,2). Months: DATE, first day of the month.
 * No totals are stored; the engine computes everything.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->cascadeOnDelete();
            $table->string('kind', 10)->default('expense'); // expense | income
            $table->string('name', 60);
            $table->text('description')->nullable(); // encrypted
            $table->string('icon', 30)->default('wallet');
            $table->string('color', 7)->default('#39B982');
            $table->boolean('is_essential')->default(false);
            $table->decimal('annual_target', 15, 2)->nullable();
            $table->unsignedTinyInteger('warn_pct')->nullable();
            $table->unsignedSmallInteger('exceed_pct')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->index(['workspace_id', 'kind', 'archived_at']);
        });

        Schema::create('income_sources', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->foreignId('member_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 60);
            $table->string('frequency', 15)->default('monthly'); // informative, rules generate entries
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->index(['workspace_id', 'active']);
        });

        Schema::create('goals', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->text('description')->nullable(); // encrypted
            $table->decimal('target_amount', 15, 2);
            $table->date('target_date')->nullable();
            $table->unsignedTinyInteger('priority')->default(2); // 1 high, 2 normal, 3 low
            $table->string('image_path')->nullable();
            $table->string('status', 10)->default('active'); // active | paused | completed
            $table->decimal('monthly_amount', 15, 2)->nullable();
            $table->timestamps();
            $table->index(['workspace_id', 'status']);
        });

        Schema::create('recurring_rules', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10); // income | expense | savings
            $table->foreignId('category_id')->nullable()->constrained('categories')->cascadeOnDelete();
            $table->foreignId('income_source_id')->nullable()->constrained('income_sources')->cascadeOnDelete();
            $table->foreignId('goal_id')->nullable()->constrained('goals')->cascadeOnDelete();
            $table->foreignId('member_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('label', 80)->nullable();
            $table->decimal('amount', 15, 2);
            $table->string('frequency', 15); // weekly | biweekly | twice_monthly | monthly | quarterly | annual
            $table->unsignedTinyInteger('interval')->default(1);
            $table->date('anchor_date');
            $table->date('end_date')->nullable();
            $table->timestamp('paused_at')->nullable();
            $table->date('generated_through')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['workspace_id', 'paused_at']);
        });

        Schema::create('plan_entries', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->date('month');
            $table->string('kind', 10); // income | expense | savings
            $table->foreignId('category_id')->nullable()->constrained('categories')->cascadeOnDelete();
            $table->foreignId('income_source_id')->nullable()->constrained('income_sources')->cascadeOnDelete();
            $table->foreignId('goal_id')->nullable()->constrained('goals')->cascadeOnDelete();
            $table->foreignId('member_id')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('amount', 15, 2);
            $table->date('expected_date')->nullable();
            $table->foreignId('recurring_rule_id')->nullable()->constrained('recurring_rules')->nullOnDelete();
            $table->unsignedTinyInteger('occurrence')->default(0);
            $table->string('status', 10)->default('expected'); // expected | received | cancelled (income)
            // Deterministic identity of the line, so generation is idempotent:
            // kind:target:member:source:occurrence
            $table->string('line_key', 120);
            $table->timestamps();
            $table->unique(['workspace_id', 'month', 'line_key']);
            $table->index(['workspace_id', 'month', 'kind']);
        });

        Schema::create('plan_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_entry_id')->nullable()->constrained('plan_entries')->nullOnDelete();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->date('month');
            $table->string('line_key', 120);
            $table->decimal('old_amount', 15, 2)->nullable();
            $table->decimal('new_amount', 15, 2)->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source', 10)->default('manual'); // manual | recurring | copy | scenario | import
            $table->unsignedBigInteger('scenario_id')->nullable()->index();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['workspace_id', 'month', 'line_key']);
        });

        Schema::create('balance_adjustments', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->date('month');
            $table->decimal('amount', 15, 2);
            $table->text('reason'); // encrypted
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['workspace_id', 'month']);
        });

        Schema::create('month_closures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->date('month');
            $table->timestamp('closed_at');
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unique(['workspace_id', 'month']);
        });

        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10); // income | expense
            $table->decimal('amount', 15, 2);
            $table->date('occurred_on');
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->foreignId('member_id')->nullable()->constrained('users')->nullOnDelete(); // null = shared
            $table->string('description', 140)->nullable();
            $table->string('merchant', 80)->nullable();
            $table->string('payment_method', 20)->nullable();
            $table->text('notes')->nullable(); // encrypted
            $table->foreignId('plan_entry_id')->nullable()->constrained('plan_entries')->nullOnDelete();
            $table->foreignId('recurring_rule_id')->nullable()->constrained('recurring_rules')->nullOnDelete();
            $table->unsignedBigInteger('import_batch_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['workspace_id', 'occurred_on']);
            $table->index(['workspace_id', 'type', 'occurred_on']);
            $table->index(['workspace_id', 'category_id']);
        });

        Schema::create('merchant_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('merchant_key', 80);
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
            $table->unsignedInteger('hits')->default(1);
            $table->timestamps();
            $table->unique(['workspace_id', 'merchant_key']);
        });

        Schema::create('goal_items', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('goal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->decimal('planned_amount', 15, 2)->default(0);
            $table->decimal('paid_amount', 15, 2)->default(0);
            $table->foreignId('paid_by_member_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 10)->default('planned'); // planned | paid
            $table->timestamps();
        });

        Schema::create('goal_funding_sources', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('goal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->decimal('amount', 15, 2);
            $table->string('status', 10)->default('possible'); // confirmed | possible
            $table->timestamps();
        });

        Schema::create('goal_movements', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('goal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('type', 12); // initial | contribution | withdrawal
            $table->decimal('amount', 15, 2); // always positive
            $table->date('occurred_on');
            $table->foreignId('member_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable(); // encrypted
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['workspace_id', 'occurred_on']);
        });

        Schema::create('scenarios', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->text('description')->nullable(); // encrypted
            $table->date('start_month');
            $table->unsignedTinyInteger('horizon_months')->default(12);
            $table->string('status', 10)->default('draft'); // draft | applied
            $table->timestamp('applied_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('scenario_changes', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('scenario_id')->constrained()->cascadeOnDelete();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('target_type', 15); // category | income_source | goal | new_expense | new_income
            $table->unsignedBigInteger('target_id')->nullable();
            $table->string('new_line_name', 60)->nullable();
            $table->string('mode', 10); // set | add | percent
            $table->decimal('amount', 15, 2);
            $table->date('start_month');
            $table->date('end_month')->nullable();
            $table->boolean('one_time')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['scenario_changes', 'scenarios', 'goal_movements', 'goal_funding_sources', 'goal_items',
            'merchant_rules', 'transactions', 'month_closures', 'balance_adjustments', 'plan_revisions',
            'plan_entries', 'recurring_rules', 'goals', 'income_sources', 'categories'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
