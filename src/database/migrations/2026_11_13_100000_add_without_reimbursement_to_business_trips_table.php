<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A trip is paid from an SPP symbol, or it is "bez náhrady" and needs none (decision of 12. 11. 2026).
 * Only adds a column with a default, so existing trips keep behaving as before and the previous version
 * of the application, which does not know the column, keeps working on the same database.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_trips', static function (Blueprint $table) {
            $table->boolean('without_reimbursement')->default(false)->after('spp_symbol_id_3');
        });
    }

    public function down(): void
    {
        Schema::table('business_trips', static function (Blueprint $table) {
            $table->dropColumn('without_reimbursement');
        });
    }
};
