<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A fuel expense says which vehicle took the fuel, so the Transport > Fuel tab can show, per plate number,
 * when it was refuelled, what it cost and how many days a fill lasted. Same file for central and tenant.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('expenses', 'vehicle_id')) {
            Schema::table('expenses', function (Blueprint $table) {
                $table->unsignedBigInteger('vehicle_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('expenses', 'vehicle_id')) {
            Schema::table('expenses', function (Blueprint $table) {
                $table->dropIndex(['vehicle_id']);
                $table->dropColumn('vehicle_id');
            });
        }
    }
};
