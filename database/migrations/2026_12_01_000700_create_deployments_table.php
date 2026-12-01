<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per version put online (Admin > Versions). No log text, no personal data.
        Schema::create('deployments', function (Blueprint $table) {
            $table->id();
            $table->string('version', 20);
            $table->char('commit', 40)->nullable();
            $table->boolean('ok');
            $table->boolean('backup_ok');
            $table->unsignedSmallInteger('migrations')->default(0);
            $table->string('failed_step', 40)->nullable();
            $table->timestamp('deployed_at')->index();
            $table->timestamp('checked_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deployments');
    }
};
