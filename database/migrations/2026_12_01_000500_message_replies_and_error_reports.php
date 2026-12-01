<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contact_messages', function (Blueprint $table) {
            $table->text('reply')->nullable(); // encrypted
            $table->timestamp('replied_at')->nullable();
            $table->foreignId('replied_by')->nullable()->constrained('users')->nullOnDelete();
        });

        // Errors met by people, grouped: never an amount, a name nor an address.
        Schema::create('error_reports', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->char('fingerprint', 40)->unique();
            $table->unsignedSmallInteger('status');
            $table->string('kind', 150);
            $table->string('message', 500);
            $table->string('place', 200)->nullable(); // file:line
            $table->string('path', 200);              // without identifiers nor query string
            $table->unsignedInteger('hits')->default(1);
            $table->timestamp('first_at');
            $table->timestamp('last_at')->index();
            $table->timestamp('notified_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('error_reports');
        Schema::table('contact_messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('replied_by');
            $table->dropColumn(['reply', 'replied_at']);
        });
    }
};
