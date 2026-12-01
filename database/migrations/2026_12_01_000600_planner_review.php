<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Who was in a shared space, and when: earlier months are shared between
        // the people of that time. No start: from the beginning of the space.
        Schema::create('member_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('from_month')->nullable();
            $table->date('left_month')->nullable();
            $table->timestamps();
            $table->index(['workspace_id', 'user_id']);
        });
        DB::table('workspace_members')->orderBy('id')->each(fn ($m) => DB::table('member_periods')->insert([
            'workspace_id' => $m->workspace_id, 'user_id' => $m->user_id, 'created_at' => $m->joined_at ?? $m->created_at ?? now(), 'updated_at' => now(),
        ]));

        Schema::table('categories', function (Blueprint $table) {
            // Yearly bill: what it was, from which month ("2026-10": ["1260.00", 12]).
            $table->json('provision_history')->nullable();
        });
        Schema::table('recurring_rules', function (Blueprint $table) {
            $table->unsignedTinyInteger('second_day')->nullable(); // twice a month: the other day
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_periods');
        Schema::table('categories', fn (Blueprint $table) => $table->dropColumn('provision_history'));
        Schema::table('recurring_rules', fn (Blueprint $table) => $table->dropColumn('second_day'));
    }
};
