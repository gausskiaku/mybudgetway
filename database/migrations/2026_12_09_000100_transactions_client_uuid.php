<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Offline mode: an expense typed without a connection is kept on the device
| with an id made there (a UUID) and sent when the connection is back. The id
| is stored with the transaction so that sending it twice (two tabs, a retry
| after a lost answer) never creates it twice.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->char('client_uuid', 36)->nullable()->after('public_id');
            $table->unique(['workspace_id', 'client_uuid']);
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropUnique(['workspace_id', 'client_uuid']);
            $table->dropColumn('client_uuid');
        });
    }
};
