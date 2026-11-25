<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The name under which the traveller uploaded the attachment (Peter, 25. 11. 2026). Attachments stored earlier
 * have none, and the previous version of the application keeps working on the same database.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_trips', static function (Blueprint $table) {
            $table->string('upload_original_name', 255)->nullable()->after('upload_name');
        });
    }

    public function down(): void
    {
        Schema::table('business_trips', static function (Blueprint $table) {
            $table->dropColumn('upload_original_name');
        });
    }
};
