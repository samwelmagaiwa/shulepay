<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** An accountant cannot rewrite an approved expense; they ask, and the owner decides. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('expense_change_requests')) {
            return;
        }
        Schema::create('expense_change_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id')->index();
            $table->unsignedBigInteger('expense_id')->index();
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->json('changes');
            $table->json('original');
            $table->text('reason');
            $table->string('status', 16)->default('pending')->index();
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_change_requests');
    }
};
