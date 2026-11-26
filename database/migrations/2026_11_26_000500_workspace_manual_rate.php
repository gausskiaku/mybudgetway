<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Manual exchange rate of a workspace whose currency has no automatic (ECB)
| rate, e.g. the Congolese franc: 1 unit of manual_rate_currency =
| manual_rate units of the workspace currency, entered on manual_rate_on.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspaces', function (Blueprint $table) {
            $table->decimal('manual_rate', 18, 6)->nullable()->after('currency');
            $table->char('manual_rate_currency', 3)->nullable()->after('manual_rate');
            $table->date('manual_rate_on')->nullable()->after('manual_rate_currency');
        });
    }

    public function down(): void
    {
        Schema::table('workspaces', function (Blueprint $table) {
            $table->dropColumn(['manual_rate', 'manual_rate_currency', 'manual_rate_on']);
        });
    }
};
