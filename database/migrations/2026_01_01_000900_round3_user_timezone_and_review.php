<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - users.timezone: the user's time zone (default from the browser) for
 *   times shown in the activity log.
 * - month_closures.needs_review: an amount was saved in a closed month.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('timezone', 64)->nullable()->after('locale');
        });
        Schema::table('month_closures', function (Blueprint $table) {
            $table->boolean('needs_review')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('month_closures', function (Blueprint $table) {
            $table->dropColumn('needs_review');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('timezone');
        });
    }
};
