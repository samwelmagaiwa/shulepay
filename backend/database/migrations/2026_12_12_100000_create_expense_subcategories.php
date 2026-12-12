<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Optional second level under an expense category (Food > cooking oil, vegetables, bread...).
 *
 * A separate table, not a parent_id on expense_categories: budgets, reports and the category lists keep working on
 * main categories only, and a category simply has no sub-categories until someone adds some. An expense keeps its
 * main category in category_id and may also name one of its sub-categories.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('expense_subcategories')) {
            Schema::create('expense_subcategories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
                $table->foreignId('category_id')->constrained('expense_categories')->cascadeOnDelete();
                $table->string('name', 150);
                $table->string('description', 500)->nullable();
                $table->timestamps();

                $table->unique(['category_id', 'name']);
            });
        }

        if (! Schema::hasColumn('expenses', 'subcategory_id')) {
            Schema::table('expenses', function (Blueprint $table) {
                $table->unsignedBigInteger('subcategory_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('expenses', 'subcategory_id')) {
            Schema::table('expenses', function (Blueprint $table) {
                $table->dropIndex(['subcategory_id']);
                $table->dropColumn('subcategory_id');
            });
        }
        Schema::dropIfExists('expense_subcategories');
    }
};
