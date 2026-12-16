<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * English (2B.8): the language a person chose (null = never chosen) and the English names of the choices in the
 * trip form. Only the new columns are filled in; a name that is not in the list stays null and shows in Slovak.
 */
return new class extends Migration
{
    private const CODEBOOKS = ['transports', 'trip_purposes', 'countries'];

    public function up(): void
    {
        Schema::table('users', static function (Blueprint $table) {
            $table->string('language', 2)->nullable();
        });

        $english = require database_path('data/english_codebook_names.php');
        foreach (self::CODEBOOKS as $codebook) {
            Schema::table($codebook, static function (Blueprint $table) {
                $table->string('name_en', 100)->nullable();
            });
            foreach ($english[$codebook] as $name => $nameEn) {
                DB::table($codebook)->where('name', $name)->update(['name_en' => $nameEn]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('users', static function (Blueprint $table) {
            $table->dropColumn('language');
        });
        foreach (self::CODEBOOKS as $codebook) {
            Schema::table($codebook, static function (Blueprint $table) {
                $table->dropColumn('name_en');
            });
        }
    }
};
