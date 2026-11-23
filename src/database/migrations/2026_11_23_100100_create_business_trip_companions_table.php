<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Colleagues travelling along on a trip (wish of the secretariat, 23. 11. 2026); the joint trip of stage 3
 * (package 3.9) builds its group on them. A new table only: nothing existing changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_trip_companions', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_trip_id')->constrained('business_trips')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['business_trip_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_trip_companions');
    }
};
