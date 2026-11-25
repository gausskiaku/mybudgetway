<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Excel/CSV imports. A batch keeps the parsed rows (encrypted) between the
 * preview and the confirmation, and the list of what it wrote so the whole
 * import can be undone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_batches', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);              // plan | actual
            $table->string('source', 10);            // xlsx | csv
            $table->string('status', 10)->default('preview'); // preview | done | undone
            $table->longText('payload')->nullable(); // encrypted parsed rows, then the written changes
            $table->json('summary')->nullable();     // counts only (rows, months, categories)
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('applied_at')->nullable();
            $table->timestamp('undone_at')->nullable();
            $table->timestamps();
            $table->index(['workspace_id', 'status']);
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->foreign('import_batch_id')->references('id')->on('import_batches')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropForeign(['import_batch_id']);
        });
        Schema::dropIfExists('import_batches');
    }
};
