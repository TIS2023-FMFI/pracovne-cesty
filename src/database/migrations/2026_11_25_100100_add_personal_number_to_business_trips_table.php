<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The personal number the secretariat typed for one trip (1.6.7). Empty: the usual number of the traveller.
 * The previous version of the application keeps working on the same database.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_trips', static function (Blueprint $table) {
            $table->string('personal_number', 10)->nullable()->after('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('business_trips', static function (Blueprint $table) {
            $table->dropColumn('personal_number');
        });
    }
};
