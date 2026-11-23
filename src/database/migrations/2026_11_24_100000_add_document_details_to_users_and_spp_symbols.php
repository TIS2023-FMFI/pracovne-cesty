<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Details the new control sheet and payment order print (task 1.6.5): titles after a person's name
 * ("…, PhD.") and the funding source of an SPP symbol (empty = the default from the document settings).
 * Both columns are nullable, so the previous version of the application keeps working on the same database.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', static function (Blueprint $table) {
            $table->string('academic_degrees_after', 30)->nullable()->after('academic_degrees');
        });
        Schema::table('spp_symbols', static function (Blueprint $table) {
            $table->string('source', 10)->nullable()->after('financial_centre');
        });
    }

    public function down(): void
    {
        Schema::table('users', static function (Blueprint $table) {
            $table->dropColumn('academic_degrees_after');
        });
        Schema::table('spp_symbols', static function (Blueprint $table) {
            $table->dropColumn('source');
        });
    }
};
