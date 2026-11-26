<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Exchange rate of an allowance with 10 decimals: a weak currency (1 USD =
| 2 850 CDF, so 1 CDF = 0.0003508772 USD) converts exactly to the cent.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('allowance_links', function (Blueprint $table) {
            $table->decimal('exchange_rate', 20, 10)->default(1)->change();
        });
    }

    public function down(): void
    {
        Schema::table('allowance_links', function (Blueprint $table) {
            $table->decimal('exchange_rate', 18, 6)->default(1)->change();
        });
    }
};
