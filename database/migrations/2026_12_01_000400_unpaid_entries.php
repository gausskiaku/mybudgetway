<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A fixed expense that could not be paid on its date: it stays owed until it
 * is paid (settled by a transaction) or dropped.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plan_entries', function (Blueprint $table) {
            $table->timestamp('unpaid_at')->nullable()->index();
            $table->foreignId('settled_by')->nullable()->constrained('transactions')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('plan_entries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('settled_by');
            $table->dropColumn('unpaid_at');
        });
    }
};
