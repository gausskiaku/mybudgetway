<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Default categories remember which default they are (system_key), so they
 * display in each viewer's language until renamed. Existing defaults are
 * recognised by their name in French or English.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->string('system_key', 30)->nullable()->after('name');
        });

        $names = [];
        foreach (['fr', 'en'] as $locale) {
            foreach ((array) trans('planning.default_categories', [], $locale) as $key => $name) {
                $names[mb_strtolower($name)] = $key;
            }
        }
        DB::table('categories')->whereNull('parent_id')->orderBy('id')->each(function ($c) use ($names) {
            if (isset($names[mb_strtolower($c->name)])) {
                DB::table('categories')->where('id', $c->id)->update(['system_key' => $names[mb_strtolower($c->name)]]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('system_key');
        });
    }
};
