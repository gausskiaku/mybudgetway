<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Sharing household spending: the rule of the space (equal, percent,
| income, fixed), one value per member, who paid each transaction and the
| settlements recorded between members.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspaces', function (Blueprint $table) {
            $table->string('split_mode', 10)->nullable()->after('members_can_edit_plan'); // equal | percent | income | fixed
        });

        Schema::create('split_shares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // The rule in force from this month on (a change never rewrites earlier months).
            $table->date('from_month');
            $table->string('mode', 10); // equal | percent | income | fixed
            $table->decimal('value', 15, 2)->nullable(); // percent, monthly income or fixed contribution
            $table->timestamps();
            $table->unique(['workspace_id', 'user_id', 'from_month']);
        });

        Schema::table('transactions', function (Blueprint $table) {
            // Who really paid (null: the joint account).
            $table->foreignId('paid_by')->nullable()->after('member_id')->constrained('users')->nullOnDelete();
        });

        Schema::create('household_settlements', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->date('month'); // month settled (first day)
            $table->foreignId('from_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('to_user_id')->constrained('users')->cascadeOnDelete();
            $table->decimal('amount', 15, 2);
            $table->date('settled_on');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['workspace_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('household_settlements');
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('paid_by');
        });
        Schema::dropIfExists('split_shares');
        Schema::table('workspaces', function (Blueprint $table) {
            $table->dropColumn('split_mode');
        });
    }
};
