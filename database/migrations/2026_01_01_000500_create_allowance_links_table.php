<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Household → personal allowance link: a household expense line "personal
 * allowance" for one member mirrors as income in that member's personal
 * workspace (planned and actual).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('allowance_links', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();          // household
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete(); // household allowance category
            $table->foreignId('member_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('personal_workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignId('income_source_id')->constrained('income_sources')->cascadeOnDelete(); // in the personal workspace
            $table->timestamps();
            $table->unique(['workspace_id', 'category_id', 'member_id']);
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->foreignId('linked_transaction_id')->nullable()->after('plan_entry_id')->constrained('transactions')->nullOnDelete();
        });
        Schema::table('plan_entries', function (Blueprint $table) {
            $table->foreignId('linked_entry_id')->nullable()->after('recurring_rule_id')->constrained('plan_entries')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('plan_entries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('linked_entry_id');
        });
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('linked_transaction_id');
        });
        Schema::dropIfExists('allowance_links');
    }
};
