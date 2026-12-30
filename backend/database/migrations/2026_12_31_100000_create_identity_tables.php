<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Identity & ID card module. One identity per person (linked to the student or employee record, never a copy
 * of it) and any number of cards over time. Every row carries its school_id; a person who moves between the
 * schools is registered once in each. Holder ids carry no foreign key so that card history survives a
 * removed record. Creates four new tables and touches nothing else.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('identities')) {
            Schema::create('identities', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('school_id')->nullable()->index();
                $table->string('category', 20)->index();
                $table->unsignedBigInteger('student_id')->nullable();
                $table->unsignedBigInteger('employee_id')->nullable();
                // Only for people with no student or employee record (contracted workers and guards).
                $table->string('full_name', 160)->nullable();
                $table->string('number', 40)->nullable()->unique();
                // Card details the student / employee record does not hold, or that differ for the card.
                $table->string('designation', 100)->nullable();
                $table->string('unit', 100)->nullable();
                $table->string('blood_group', 8)->nullable();
                $table->string('house', 40)->nullable();
                $table->string('emergency_name', 120)->nullable();
                $table->string('emergency_phone', 20)->nullable();
                $table->string('photo_path', 255)->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
                $table->unique(['school_id', 'student_id']);
                $table->unique(['school_id', 'employee_id']);
            });
        }

        if (! Schema::hasTable('identity_cards')) {
            Schema::create('identity_cards', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('school_id')->nullable()->index();
                $table->foreignId('identity_id')->constrained()->restrictOnDelete();
                $table->string('serial_number', 40)->unique();
                $table->string('status', 20)->default('draft')->index();
                $table->string('previous_status', 20)->nullable();
                $table->date('valid_from');
                $table->date('valid_until')->index();
                // What the approver saw, and therefore what is printed.
                $table->json('snapshot')->nullable();
                $table->string('photo_path', 255)->nullable();
                $table->char('token_hash', 64)->nullable()->unique();
                $table->text('token_encrypted')->nullable();
                $table->unsignedBigInteger('replaces_card_id')->nullable();
                $table->string('reason', 255)->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->timestamp('printed_at')->nullable();
                $table->timestamp('activated_at')->nullable();
                $table->unsignedInteger('print_count')->default(0);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
                $table->index(['identity_id', 'status']);
            });
        }

        if (! Schema::hasTable('identity_templates')) {
            Schema::create('identity_templates', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('school_id')->nullable()->index();
                $table->string('name', 60);
                $table->string('orientation', 10);
                $table->string('design', 20);
                $table->json('options');
                $table->boolean('is_default')->default(false);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('identity_events')) {
            Schema::create('identity_events', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('school_id')->nullable()->index();
                $table->unsignedBigInteger('identity_id')->nullable()->index();
                $table->unsignedBigInteger('identity_card_id')->nullable()->index();
                $table->string('action', 30)->index();
                $table->string('from_status', 20)->nullable();
                $table->string('to_status', 20)->nullable();
                $table->string('note', 255)->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('user_name', 120)->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->timestamp('created_at')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('identity_events');
        Schema::dropIfExists('identity_templates');
        Schema::dropIfExists('identity_cards');
        Schema::dropIfExists('identities');
    }
};
