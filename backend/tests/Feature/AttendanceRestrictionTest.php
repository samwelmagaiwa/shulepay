<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** The superadmin can switch attendance off for a role (or one user) on the access screen, with no code change. */
class AttendanceRestrictionTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['accountant', 'owner', 'superadmin', 'teacher_pri'] as $r) {
            Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }
        Permission::firstOrCreate(['name' => 'attendance.view_restricted', 'guard_name' => 'web']);
        $this->school = School::create(['name' => 'Msingi', 'code' => 'MSG', 'slug' => 'msingi', 'level' => 'primary']);
    }

    private function as(string $role): User
    {
        $u = User::factory()->create(['school_id' => $this->school->id]);
        $u->assignRole($role);
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('active_school');
        $this->withToken($u->createToken('t')->plainTextToken);

        return $u;
    }

    private function history(string $role)
    {
        $this->as($role);

        return $this->getJson('/api/attendance/history');
    }

    public function test_an_accountant_sees_attendance_history_until_it_is_restricted(): void
    {
        $this->assertNotSame(403, $this->history('accountant')->status());
    }

    public function test_restricting_the_accountant_role_closes_every_attendance_endpoint(): void
    {
        Role::findByName('accountant')->givePermissionTo('attendance.view_restricted');

        $this->history('accountant')->assertForbidden()->assertJsonPath('message', __('messages.access_restricted'));
        foreach (['attendance/history/pupils', 'attendance/history/absentees'] as $url) {
            $this->as('accountant');
            $this->getJson("/api/{$url}")->assertForbidden();
        }
    }

    public function test_the_restriction_follows_the_role_only(): void
    {
        Role::findByName('accountant')->givePermissionTo('attendance.view_restricted');

        $this->assertNotSame(403, $this->history('owner')->status());
        $this->assertNotSame(403, $this->history('teacher_pri')->status());
    }

    public function test_one_user_can_be_restricted_without_the_rest_of_their_role(): void
    {
        $blocked = $this->as('accountant');
        $blocked->givePermissionTo('attendance.view_restricted');
        $blockedToken = $blocked->createToken('b')->plainTextToken;

        $this->app['auth']->forgetGuards();
        $this->withToken($blockedToken)->getJson('/api/attendance/history')->assertForbidden();
        $this->assertNotSame(403, $this->history('accountant')->status());
    }

    public function test_the_register_and_marking_are_closed_to_a_restricted_teacher(): void
    {
        Role::findByName('teacher_pri')->givePermissionTo('attendance.view_restricted');

        $this->as('teacher_pri');
        $this->getJson('/api/attendance/register')->assertForbidden();
        $this->postJson('/api/attendance/bulk-mark', [])->assertForbidden();
    }

    public function test_a_superadmin_is_never_restricted(): void
    {
        $su = $this->as('superadmin');
        $su->givePermissionTo('attendance.view_restricted');

        // the same user who holds the restriction
        $this->assertNotSame(403, $this->getJson('/api/attendance/history')->status());
    }

    public function test_the_access_screen_lists_the_restriction_under_attendance(): void
    {
        $this->as('superadmin');
        $r = $this->getJson('/api/superadmin/roles')->assertOk();

        $this->assertContains('attendance.view_restricted', $r->json('all_permissions.Attendance'));
    }
}
