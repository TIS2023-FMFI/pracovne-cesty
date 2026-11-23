<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Organisation details printed on the documents, kept by the secretariat (release 1.6). A new table only;
 * a value that was never set falls back to the one the templates had built in (App\Support\DocumentSettings).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_settings', static function (Blueprint $table) {
            $table->id();
            $table->string('key', 50)->unique();
            $table->string('value', 255);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_settings');
    }
};
