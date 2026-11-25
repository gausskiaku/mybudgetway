<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Round 5: why a contact message was not emailed (shown in the admin inbox
| with a "Retry sending" button).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contact_messages', function (Blueprint $table) {
            $table->string('mail_error', 20)->nullable()->after('mailed');
            $table->string('origin', 10)->default('site')->after('locale');
        });
    }

    public function down(): void
    {
        Schema::table('contact_messages', function (Blueprint $table) {
            $table->dropColumn(['mail_error', 'origin']);
        });
    }
};
