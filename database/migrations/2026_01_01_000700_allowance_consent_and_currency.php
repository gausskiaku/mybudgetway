<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Allowance links become proposals that the member accepts from their own
 * account (choosing their personal space and, when currencies differ, an
 * exchange rate). Nothing is written in a personal space before acceptance.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('allowance_links', function (Blueprint $table) {
            $table->string('status', 12)->default('active')->after('member_id'); // pending | active | declined
            $table->foreignId('proposed_by')->nullable()->after('status')->constrained('users')->nullOnDelete();
            $table->timestamp('accepted_at')->nullable()->after('proposed_by');
            $table->decimal('exchange_rate', 18, 6)->default(1)->after('accepted_at'); // 1 household unit = rate personal units
            $table->foreignId('personal_workspace_id')->nullable()->change();
            $table->foreignId('income_source_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('allowance_links', function (Blueprint $table) {
            $table->dropConstrainedForeignId('proposed_by');
            $table->dropColumn(['status', 'accepted_at', 'exchange_rate']);
        });
    }
};
