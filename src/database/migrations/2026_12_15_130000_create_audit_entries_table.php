<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Who changed what and when (2B.7, O18). Nothing is ever deleted from it (O38). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_entries', static function (Blueprint $table) {
            $table->id();
            $table->morphs('auditable');
            // Null: no logged-in person, i.e. a command, or the account taken over from Pritomnost at login
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 10);
            $table->string('column_name', 64)->nullable();
            $table->text('old_value')->nullable();
            $table->text('new_value')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_entries');
    }
};
