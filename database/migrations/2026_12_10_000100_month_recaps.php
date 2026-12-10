<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Month-end recap: when a month is closed, every member of the space gets an
| email with the month's figures and a detailed PDF. Each person can turn it
| off in Settings (users.monthly_recap), or get it without the PDF
| attached (users.monthly_recap_pdf: the PDF stays in the app). month_recaps remembers which months
| were already sent, so a month closed again after a reopen says "updated".
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('monthly_recap')->default(true)->after('planning_view');
            $table->boolean('monthly_recap_pdf')->default(true)->after('monthly_recap');
        });

        Schema::create('month_recaps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->date('month');
            $table->unsignedSmallInteger('sends')->default(0);
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamps();
            $table->unique(['workspace_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('month_recaps');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['monthly_recap', 'monthly_recap_pdf']);
        });
    }
};
