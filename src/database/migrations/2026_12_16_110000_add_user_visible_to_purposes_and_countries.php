<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Purposes and countries can be hidden like the means of transport (2B.5); everything offered so far stays offered. */
return new class extends Migration
{
    private const TABLES = ['trip_purposes', 'countries'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, static function (Blueprint $table) {
                $table->boolean('user_visible')->default(true);
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, static function (Blueprint $table) {
                $table->dropColumn('user_visible');
            });
        }
    }
};
