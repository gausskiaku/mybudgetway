<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Round 4 (owner feedback and planner review):
 *  - income_sources.archived_from: hidden from planning from that month on;
 *  - recurring_rules.auto_pay + plan_entries.auto_recorded_at + transactions.is_auto:
 *    fixed bills recorded automatically on their date (once per entry);
 *  - users.tx_per_page: remembered page size of the transaction list;
 *  - goals.type (standard | emergency) and goals.cover_months (emergency fund);
 *  - categories.due_month: month of a big yearly bill (sinking fund).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('income_sources', function (Blueprint $table) {
            $table->date('archived_from')->nullable();
        });
        Schema::table('recurring_rules', function (Blueprint $table) {
            $table->boolean('auto_pay')->default(false);
        });
        Schema::table('plan_entries', function (Blueprint $table) {
            $table->timestamp('auto_recorded_at')->nullable();
        });
        Schema::table('transactions', function (Blueprint $table) {
            $table->boolean('is_auto')->default(false);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedSmallInteger('tx_per_page')->nullable();
        });
        Schema::table('goals', function (Blueprint $table) {
            $table->string('type', 12)->default('standard');
            $table->unsignedTinyInteger('cover_months')->nullable();
        });
        Schema::table('categories', function (Blueprint $table) {
            $table->unsignedTinyInteger('due_month')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('categories', fn (Blueprint $t) => $t->dropColumn('due_month'));
        Schema::table('goals', fn (Blueprint $t) => $t->dropColumn(['type', 'cover_months']));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('tx_per_page'));
        Schema::table('transactions', fn (Blueprint $t) => $t->dropColumn('is_auto'));
        Schema::table('plan_entries', fn (Blueprint $t) => $t->dropColumn('auto_recorded_at'));
        Schema::table('recurring_rules', fn (Blueprint $t) => $t->dropColumn('auto_pay'));
        Schema::table('income_sources', fn (Blueprint $t) => $t->dropColumn('archived_from'));
    }
};
