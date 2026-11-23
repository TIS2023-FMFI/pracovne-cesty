<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The institution a trip goes to (Peter, 23. 11. 2026). Required for new trips only, so the column is nullable:
 * older trips have none, and the previous version of the application keeps working on the same database.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_trips', static function (Blueprint $table) {
            $table->string('institution', 200)->nullable()->after('place');
        });
    }

    public function down(): void
    {
        Schema::table('business_trips', static function (Blueprint $table) {
            $table->dropColumn('institution');
        });
    }
};
