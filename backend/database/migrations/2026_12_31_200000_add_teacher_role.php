<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * The plain "teacher" role: a subject teacher without a title, limited to the classes and
 * subjects assigned in teacher_assignments. Adds one role; nothing existing is changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $role = Role::firstOrCreate(['name' => 'teacher', 'guard_name' => 'web']);
        $role->givePermissionTo(Permission::firstOrCreate(['name' => 'dashboard.view', 'guard_name' => 'web']));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** Kept on rollback: removing the role would silently strip it from the people who hold it. */
    public function down(): void {}
};
