<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspaces', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('name', 80);
            $table->string('type', 12)->default('personal'); // personal|household|trip|property|other
            $table->string('color', 7)->default('#39B982');
            $table->char('currency', 3)->default('CAD');
            $table->date('start_month');
            $table->decimal('opening_balance', 15, 2)->default(0);
            $table->unsignedTinyInteger('warn_pct')->default(80);
            $table->unsignedSmallInteger('exceed_pct')->default(100);
            $table->boolean('members_can_edit_plan')->default(true);
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreign('last_workspace_id')->references('id')->on('workspaces')->nullOnDelete();
        });

        Schema::create('workspace_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 10)->default('member'); // owner|admin|member
            $table->timestamp('joined_at')->nullable();
            $table->timestamps();
            $table->unique(['workspace_id', 'user_id']);
        });

        Schema::create('invitations', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('role', 10)->default('member');
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['workspace_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invitations');
        Schema::dropIfExists('workspace_members');
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['last_workspace_id']);
        });
        Schema::dropIfExists('workspaces');
    }
};
