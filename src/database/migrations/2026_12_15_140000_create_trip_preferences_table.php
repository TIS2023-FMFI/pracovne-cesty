<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What a person wants prefilled in their new trips (2B.4); every value may stay empty. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trip_preferences', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('place_start', 200)->nullable();
            $table->string('place_end', 200)->nullable();
            $table->string('time_start', 5)->nullable();
            $table->string('time_end', 5)->nullable();
            $table->foreignId('transport_id')->nullable()->constrained('transports')->nullOnDelete();
            $table->foreignId('spp_symbol_id')->nullable()->constrained('spp_symbols')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_preferences');
    }
};
