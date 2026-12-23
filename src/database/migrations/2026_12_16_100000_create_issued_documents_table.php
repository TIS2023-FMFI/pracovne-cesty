<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Every document made for a trip, kept as it was (2B.6, O18). Nothing is ever deleted from it (O38). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('issued_documents', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_trip_id')->constrained('business_trips');
            $table->unsignedSmallInteger('document_type');
            $table->string('file_name', 255);
            $table->string('content_type', 100);
            $table->string('stored_path', 255);
            $table->foreignId('issued_by')->constrained('users');
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('issued_documents');
    }
};
