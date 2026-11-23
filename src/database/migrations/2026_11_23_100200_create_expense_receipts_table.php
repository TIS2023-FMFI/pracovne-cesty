<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Receipts for the expenses of a trip (release 1.8, #214). A new table only; the files themselves are kept
 * on the private "uploads" disk, which the nightly backup already covers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_receipts', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_trip_id')->constrained('business_trips')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('original_name', 255);
            $table->string('stored_path', 255);
            $table->unsignedBigInteger('size_bytes');
            $table->foreignId('uploaded_by')->constrained('users');
            $table->timestamps();
            $table->index(['business_trip_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_receipts');
    }
};
