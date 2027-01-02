<?php

use App\Support\IdentityPermissions;
use Illuminate\Database\Migrations\Migration;

/** The access screen shows what each role can do in the identity module. */
return new class extends Migration
{
    public function up(): void
    {
        IdentityPermissions::grant();
    }

    public function down(): void
    {
        // Left in place: the school may since have changed these ticks itself.
    }
};
