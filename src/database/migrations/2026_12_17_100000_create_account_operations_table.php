<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Every change of the link between an account and Pritomnost, with what is needed to take it back. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_operations', static function (Blueprint $table) {
            $table->id();
            $table->string('type', 30);
            // Null: the operation is about many accounts at once
            $table->foreignId('account_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->json('details');
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('undone_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_operations');
    }
};
