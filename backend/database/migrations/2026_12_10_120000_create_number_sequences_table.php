<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Counters for document numbers (receipts first). A row is locked while the next number is taken, so two payments
 * recorded at the same moment get consecutive numbers instead of the same one (and a failed save). Same file for
 * central and tenant.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('number_sequences')) {
            Schema::create('number_sequences', function (Blueprint $table) {
                $table->string('name', 64)->primary();   // e.g. "receipt:2026"
                $table->unsignedBigInteger('last_value')->default(0);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('number_sequences');
    }
};
