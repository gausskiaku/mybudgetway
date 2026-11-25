<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Round 5: a yearly bill is provisioned from the month it was set up, never
| retroactively from the start of the space. Existing yearly bills start
| from the current month.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->date('provision_from')->nullable()->after('due_month');
        });
        DB::table('categories')->whereNotNull('due_month')->where('annual_target', '>', 0)
            ->update(['provision_from' => now()->startOfMonth()->toDateString()]);
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('provision_from');
        });
    }
};
