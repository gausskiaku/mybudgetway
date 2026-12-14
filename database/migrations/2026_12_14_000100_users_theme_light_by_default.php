<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| The light theme becomes the app's default, for new accounts and, once,
| for existing ones (the old default was dark). Anyone can switch back
| from the menu in one tap.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('theme', 5)->default('light')->change();
        });

        DB::table('users')->where('theme', 'dark')->update(['theme' => 'light']);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('theme', 5)->default('dark')->change();
        });
    }
};
