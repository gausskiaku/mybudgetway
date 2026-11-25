<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Round 4:
 *  - scenarios: who applied it and a snapshot of what applying changed
 *    (an applied scenario can never be applied twice);
 *  - contact_messages: messages from the public contact form (kept even if
 *    the email cannot be sent);
 *  - exchange_rates: daily ECB reference rates (via Frankfurter).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scenarios', function (Blueprint $table) {
            $table->foreignId('applied_by')->nullable()->after('applied_at')->constrained('users')->nullOnDelete();
            $table->json('applied_summary')->nullable()->after('applied_by');
        });

        Schema::create('contact_messages', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('name', 80);
            $table->string('email', 255);
            $table->string('subject', 120);
            $table->text('message'); // encrypted
            $table->string('locale', 5)->default('fr');
            $table->string('ip_hash', 64)->nullable();
            $table->boolean('mailed')->default(false);
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();
            $table->index(['handled_at', 'created_at']);
        });

        Schema::create('exchange_rates', function (Blueprint $table) {
            $table->id();
            $table->string('base', 3);
            $table->string('quote', 3);
            $table->decimal('rate', 18, 8);
            $table->date('rate_date');
            $table->string('source', 20)->default('ecb');
            $table->timestamps();
            $table->unique(['base', 'quote', 'rate_date']);
            $table->index(['base', 'quote']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exchange_rates');
        Schema::dropIfExists('contact_messages');
        Schema::table('scenarios', function (Blueprint $table) {
            $table->dropConstrainedForeignId('applied_by');
            $table->dropColumn('applied_summary');
        });
    }
};
