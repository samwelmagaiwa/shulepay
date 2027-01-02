<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Employee;
use App\Models\Enrollment;
use App\Models\Identity;
use App\Models\IdentityCard;
use App\Models\IdentityEvent;
use App\Models\IdentityTemplate;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\SchoolNotification;
use App\Models\Student;
use App\Models\User;
use App\Support\IdentityPermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * The Identity & ID Card module with two schools in one database: auto-capture from student and staff
 * records, the card life cycle, who may do what, that one school never reaches the other's people or
 * cards, what a QR code reveals, and hostile input.
 */
class IdentityModuleTest extends TestCase
{
    use RefreshDatabase;

    private School $primary;

    private School $secondary;

    /** @var array<int, array{year: AcademicYear, class: SchoolClass}> */
    private array $setup = [];

    /** @var array<string, User> */
    private array $users = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        $this->withoutMiddleware(ThrottleRequests::class);
        foreach (['superadmin', 'owner', 'accountant', 'head_teacher', 'headmaster', 'academic_pri', 'academic_sec', 'teacher_pri', 'teacher_sec', 'teacher', 'parent'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        IdentityPermissions::grant();

        $this->primary = School::create(['name' => 'Alpha', 'code' => 'ALP', 'slug' => 'alpha', 'level' => 'primary', 'is_active' => true]);
        $this->secondary = School::create(['name' => 'Sigma', 'code' => 'SIG', 'slug' => 'sigma', 'level' => 'secondary', 'is_active' => true]);
        foreach ([$this->primary, $this->secondary] as $school) {
            $this->setup[$school->id] = [
                'year' => AcademicYear::create(['school_id' => $school->id, 'name' => '2027', 'start_date' => now()->subMonth(), 'end_date' => now()->addMonths($school->id === $this->primary->id ? 10 : 8), 'is_current' => true]),
                'class' => SchoolClass::create(['school_id' => $school->id, 'name' => $school->is($this->primary) ? 'Standard 4' : 'Form One', 'stream' => 'A', 'sort_order' => 1]),
            ];
        }

        foreach (['superadmin', 'owner', 'accountant', 'head_teacher', 'academic_pri', 'teacher_pri', 'teacher', 'parent'] as $role) {
            $this->users[$role] = User::factory()->create(['school_id' => $this->primary->id, 'name' => ucfirst($role)]);
            $this->users[$role]->assignRole($role);
        }
        $this->users['other_owner'] = User::factory()->create(['school_id' => $this->secondary->id]);
        $this->users['other_owner']->assignRole('owner');
    }

    private function call_(string $who, string $method, string $uri, array $data = [], School|string|null $school = null): TestResponse
    {
        $this->app['auth']->forgetGuards();
        app()->forgetInstance('active_school');
        $school ??= $who === 'other_owner' ? $this->secondary : $this->primary;

        $this->flushHeaders()
            ->withToken($this->users[$who]->createToken('t')->plainTextToken)
            ->withHeaders(['X-School-Id' => $school instanceof School ? (string) $school->id : $school, 'Accept' => 'application/json']);

        return isset($data['photo'])
            ? $this->post('/api/identity/'.$uri, $data)
            : $this->json($method, '/api/identity/'.$uri, $data);
    }

    private function student(?School $school = null, bool $photo = true, string $status = 'active', string $disk = 'local'): Student
    {
        $school ??= $this->primary;
        $path = $photo ? UploadedFile::fake()->image('face.jpg', 400, 500)->store('student-photos', $disk) : null;
        $student = Student::create(['first_name' => 'Asha', 'last_name' => 'Juma', 'date_of_birth' => '2015-03-04', 'blood_group' => 'O+', 'status' => $status, 'photo' => $path]);
        $this->enroll($student, $school);

        return $student;
    }

    private function enroll(Student $student, School $school, string $status = 'active'): Enrollment
    {
        return Enrollment::create([
            'student_id' => $student->id, 'school_id' => $school->id,
            'school_class_id' => $this->setup[$school->id]['class']->id, 'academic_year_id' => $this->setup[$school->id]['year']->id,
            'admission_number' => $school->code.'-'.$student->id, 'status' => $status, 'admitted_at' => now(),
        ]);
    }

    private function employee(School $school, string $name = 'Juma Mlinzi', string $number = 'EMP-1'): Employee
    {
        return Employee::create(['school_id' => $school->id, 'staff_number' => $number, 'full_name' => $name, 'role' => 'Security Guard', 'basic_salary_cents' => 0, 'hire_date' => now(), 'status' => 'active']);
    }

    private function register(Student $student, string $who = 'owner', ?School $school = null): array
    {
        return $this->call_($who, 'POST', 'people', ['category' => 'student', 'student_id' => $student->id], $school)->assertCreated()->json();
    }

    private function step(string $who, string $action, int $cardId, ?string $note = null): TestResponse
    {
        $group = in_array($action, ['submit', 'activate', 'lost'], true) ? 'cards' : 'approvals';

        return $this->call_($who, 'POST', "{$group}/{$action}", ['ids' => [$cardId], 'note' => $note]);
    }

    private function printCard(int $cardId, string $who = 'owner'): TestResponse
    {
        return $this->call_($who, 'POST', 'cards/print', ['ids' => [$cardId]]);
    }

    private function card(int $id): IdentityCard
    {
        return IdentityCard::allSchools()->findOrFail($id);
    }

    private function verify(string $path, ?string $token = null, ?string $slug = null): TestResponse
    {
        $this->app['auth']->forgetGuards();
        app()->forgetInstance('active_school');
        [, , $ownSlug, $real] = explode('/', $path);

        return $this->flushHeaders()->getJson('/api/id-verify/'.($slug ?? $ownSlug).'/'.($token ?? $real));
    }

    /** A card taken all the way to active: [identity, card id, verify path]. */
    private function activeCard(Student $student): array
    {
        $identity = $this->register($student);
        $card = $identity['card']['id'];
        $this->step('owner', 'submit', $card);
        $this->step('owner', 'approve', $card);
        $path = $this->printCard($card)->json('cards.0.verify_path');
        $this->step('owner', 'activate', $card);

        return [$identity, $card, $path];
    }

    public function test_the_card_life_cycle_from_registration_to_replacement(): void
    {
        $student = $this->student();

        // Auto-capture: nothing but the student's id was sent.
        $identity = $this->register($student);
        $this->assertSame('Asha Juma', $identity['full_name']);
        $this->assertSame('ALP-'.$student->id, $identity['number']);
        $this->assertSame('Standard 4 A', $identity['unit']);
        $this->assertSame('O+', $identity['profile']['blood_group']);
        $this->assertSame('2027', $identity['profile']['academic_year']);
        $this->assertStringStartsWith('data:image/', $identity['photo'], 'the private student photo reaches the card');
        $card = $identity['card'];
        $this->assertSame('draft', $card['status']);
        $this->assertSame($this->setup[$this->primary->id]['year']->end_date->toDateString(), substr($card['valid_until'], 0, 10), "this school's year, not the other's");
        foreach (['token_hash', 'token_encrypted', 'photo_path'] as $secret) {
            $this->assertArrayNotHasKey($secret, $card);
        }
        $this->assertSame($this->primary->id, (int) $this->card($card['id'])->school_id);
        $this->assertStringStartsWith('ALP-', $card['serial_number']);

        // One identity per person, one open card per identity.
        $this->call_('owner', 'POST', 'people', ['category' => 'student', 'student_id' => $student->id])->assertStatus(422);
        $this->call_('owner', 'POST', "people/{$identity['id']}/cards")->assertStatus(422);

        // A draft cannot be printed, and a preview never carries the QR secret.
        $this->assertSame([], $this->printCard($card['id'])->assertOk()->json('cards'));
        $this->assertNull($this->call_('owner', 'GET', "people/{$identity['id']}/preview")->assertOk()->json('card.verify_path'));

        $this->assertSame([$card['id']], $this->step('owner', 'submit', $card['id'])->assertOk()->json('done'));
        $this->assertSame([], $this->step('owner', 'activate', $card['id'])->json('done'), 'cannot skip approval');
        $this->step('head_teacher', 'approve', $card['id'])->assertOk()->assertJsonPath('done', [$card['id']]);

        $printed = $this->printCard($card['id'])->assertOk();
        $path = $printed->json('cards.0.verify_path');
        $this->assertMatchesRegularExpression('#^/verify/alpha/[a-f0-9]{40}$#', $path);
        $this->assertStringContainsString('no-store', $printed->headers->get('Cache-Control'));

        $this->step('owner', 'activate', $card['id'])->assertJsonPath('done', [$card['id']]);
        $this->verify($path)->assertOk()->assertJson(['valid' => true, 'full_name' => 'Asha Juma', 'number' => 'ALP-'.$student->id]);
        $this->verify($path, str_repeat('a', 40))->assertNotFound()->assertJsonMissing(['full_name' => 'Asha Juma']);
        $this->verify($path, "' OR 1=1 --")->assertNotFound();
        $this->verify($path, slug: 'sigma')->assertNotFound()->assertJsonMissing(['full_name' => 'Asha Juma']);

        // Suspended: invalid and silent about the person; reactivated: valid again.
        $this->call_('owner', 'POST', 'approvals/suspend', ['ids' => [$card['id']]])->assertStatus(422);
        $this->step('owner', 'suspend', $card['id'], 'Disciplinary');
        $this->assertArrayNotHasKey('full_name', $this->verify($path)->assertOk()->assertJsonPath('valid', false)->json());
        $this->step('owner', 'reactivate', $card['id']);
        $this->verify($path)->assertJsonPath('valid', true);

        // Lost, then replaced: the same person, a new card, the old one kept and dead.
        $this->step('accountant', 'lost', $card['id'], 'Lost on the bus')->assertJsonPath('done', [$card['id']]);
        $this->verify($path)->assertJsonPath('valid', false)->assertJsonPath('status', 'lost');
        $new = $this->call_('owner', 'POST', "cards/{$card['id']}/replace", ['reason' => 'lost'])->assertCreated()->json();
        $this->assertNotSame($card['serial_number'], $new['serial_number']);
        $after = $this->call_('owner', 'GET', "people/{$identity['id']}")->json();
        $this->assertCount(2, $after['cards']);
        $this->assertSame('replaced', $after['cards'][1]['status']);
        $this->assertSame(1, Identity::allSchools()->count());
        $this->verify($path)->assertJsonPath('status', 'replaced');
        $this->assertContains('replaced', array_column($after['events'], 'action'));
    }

    public function test_a_card_registered_as_the_school_year_ends_is_not_already_expiring(): void
    {
        $this->setup[$this->primary->id]['year']->update(['end_date' => now()->addDays(3)]);

        $identity = $this->register($this->student());

        $this->assertSame(now()->addYear()->toDateString(), substr($identity['card']['valid_until'], 0, 10));
    }

    public function test_the_card_can_be_previewed_before_registering_without_saving_anything(): void
    {
        $mine = $this->student();
        $theirs = $this->student($this->secondary);

        $draft = $this->call_('owner', 'GET', "draft?category=student&student_id={$mine->id}")->assertOk();
        $this->assertSame('Asha Juma', $draft->json('card.full_name'));
        $this->assertStringStartsWith('data:image/', $draft->json('card.photo'));
        $this->assertNull($draft->json('card.verify_path'));
        $this->assertNotEmpty($draft->json('card.valid_until'));
        $this->assertSame(0, Identity::allSchools()->count());

        // Another school's pupil cannot be previewed, and neither can nonsense or an outsider to the module.
        $this->call_('owner', 'GET', "draft?category=student&student_id={$theirs->id}")->assertNotFound();
        $this->call_('owner', 'GET', 'draft?category=nobody')->assertStatus(422);
        $this->call_('head_teacher', 'GET', "draft?category=student&student_id={$mine->id}")->assertForbidden();
    }

    public function test_a_draft_left_past_its_date_is_redated_when_submitted(): void
    {
        $identity = $this->register($this->student());
        $card = $identity['card']['id'];
        $this->card($card)->update(['valid_until' => now()->subDay()]);

        $this->assertSame([$card], $this->step('owner', 'submit', $card)->json('done'));
        $this->assertTrue($this->card($card)->valid_until->isFuture());
        $this->assertSame([$card], $this->step('owner', 'approve', $card)->json('done'));
    }

    public function test_only_the_right_roles_can_look_prepare_and_approve(): void
    {
        $identity = $this->register($this->student());
        $card = $identity['card']['id'];
        $this->step('owner', 'submit', $card);

        foreach (['teacher_pri', 'teacher', 'parent'] as $outsider) {
            $this->call_($outsider, 'GET', 'people')->assertForbidden();
            $this->call_($outsider, 'GET', "people/{$identity['id']}")->assertForbidden();
            $this->call_($outsider, 'GET', 'candidates?type=student')->assertForbidden();
            $this->call_($outsider, 'POST', 'cards/print', ['ids' => [$card]])->assertForbidden();
        }

        // The accountant prepares cards but cannot approve them; a head of school approves but does not prepare.
        $this->step('accountant', 'approve', $card)->assertForbidden();
        $this->step('accountant', 'revoke', $card, 'x')->assertForbidden();
        $this->call_('accountant', 'POST', 'templates', [])->assertForbidden();
        $this->call_('head_teacher', 'POST', 'people', ['category' => 'security', 'full_name' => 'X'])->assertForbidden();
        $this->call_('head_teacher', 'POST', 'cards/print', ['ids' => [$card]])->assertForbidden();
        $this->call_('accountant', 'POST', 'cards/approve', ['ids' => [$card]])->assertNotFound();
        $this->assertSame('pending_approval', $this->card($card)->status);

        $this->app['auth']->forgetGuards();
        app()->forgetInstance('active_school');
        $this->flushHeaders()->getJson('/api/identity/people')->assertUnauthorized();
    }

    public function test_one_school_never_reaches_the_other_schools_people_or_cards(): void
    {
        $theirStudent = $this->student($this->secondary);
        $theirStaff = $this->employee($this->secondary, 'Staff Sigma', 'SIG-1');
        $mine = $this->register($this->student());
        $theirs = $this->register($theirStudent, 'other_owner');
        $theirCard = $theirs['card']['id'];
        $this->call_('other_owner', 'GET', 'templates')->assertOk();
        $theirTemplate = IdentityTemplate::allSchools()->where('school_id', $this->secondary->id)->firstOrFail();

        // The primary school's owner has no access to the secondary one at all.
        $this->call_('owner', 'GET', 'people', school: $this->secondary)->assertForbidden();
        // And from their own school, the other school's records do not exist.
        $this->call_('owner', 'GET', "people/{$theirs['id']}")->assertNotFound();
        $this->call_('owner', 'GET', "people/{$theirs['id']}/preview")->assertNotFound();
        $this->call_('owner', 'POST', "people/{$theirs['id']}", ['house' => 'Red'])->assertNotFound();
        $this->call_('owner', 'POST', "people/{$theirs['id']}/cards")->assertNotFound();
        $this->call_('owner', 'POST', "cards/{$theirCard}/replace", ['reason' => 'lost'])->assertNotFound();
        $this->call_('owner', 'PUT', "templates/{$theirTemplate->id}", [])->assertNotFound();
        $this->call_('owner', 'DELETE', "templates/{$theirTemplate->id}")->assertNotFound();
        foreach (['cards/submit', 'approvals/approve', 'cards/print'] as $uri) {
            $result = $this->call_('owner', 'POST', $uri, ['ids' => [$theirCard]])->assertOk()->json();
            $this->assertSame([], $result['done'] ?? $result['cards']);
        }
        $this->assertSame('draft', $this->card($theirCard)->status);

        $this->assertSame(1, $this->call_('owner', 'GET', 'people')->json('meta.total'));
        $this->assertSame(1, $this->call_('owner', 'GET', 'dashboard')->json('total'));
        $this->assertNotContains($theirs['card']['serial_number'], array_column($this->call_('owner', 'GET', 'audit')->json('data'), 'serial'));
        $this->assertSame($mine['id'], $this->call_('owner', 'GET', 'people')->json('data.0.id'));

        // Their pupils and staff cannot be picked, registered or bulk-registered from here.
        $this->assertNotContains($theirStudent->id, array_column($this->call_('owner', 'GET', 'candidates?type=student')->json('data'), 'id'));
        $this->assertSame([], $this->call_('owner', 'GET', 'candidates?type=staff')->json('data'));
        $this->call_('owner', 'POST', 'people', ['category' => 'student', 'student_id' => $this->student($this->secondary)->id])->assertStatus(422);
        $this->call_('owner', 'POST', 'people', ['category' => 'security', 'employee_id' => $theirStaff->id])->assertStatus(422);
        $this->call_('owner', 'POST', 'people/bulk', ['type' => 'student'])->assertOk()->assertJson(['created' => 0]);
        $this->call_('owner', 'POST', 'people/bulk', ['type' => 'staff'])->assertOk()->assertJson(['created' => 0]);
        $this->call_('owner', 'POST', 'people', ['category' => 'security', 'full_name' => 'X', 'school_id' => $this->secondary->id])->assertCreated();
        $this->assertSame($this->primary->id, (int) Identity::allSchools()->where('full_name', 'X')->value('school_id'), 'a school_id in the body is ignored');

        // A superadmin must pick a school, then works only inside it.
        $this->call_('superadmin', 'GET', 'people', school: 'all')->assertStatus(422);
        $this->call_('superadmin', 'GET', "people/{$theirs['id']}", school: $this->primary)->assertNotFound();
        $this->call_('superadmin', 'GET', "people/{$theirs['id']}", school: $this->secondary)->assertOk()->assertJsonPath('number', 'SIG-'.$theirStudent->id);
    }

    public function test_what_was_approved_is_what_gets_printed_and_a_leaver_is_no_longer_valid(): void
    {
        $student = $this->student();
        $identity = $this->register($student);
        $card = $identity['card']['id'];
        $this->step('owner', 'submit', $card);
        $this->step('owner', 'approve', $card);

        // Editing the record afterwards does not change the approved card.
        $student->update(['first_name' => 'Mallory']);
        $printed = $this->printCard($card)->json('cards.0');
        $this->assertSame('Asha Juma', $printed['full_name']);

        // Moved to the other school: the old school's card stops being valid.
        Enrollment::where('student_id', $student->id)->update(['status' => 'transferred']);
        $this->enroll($student, $this->secondary);
        $this->verify($printed['verify_path'])->assertJson(['valid' => false, 'status' => 'holder_inactive'])->assertJsonMissing(['full_name' => 'Asha Juma']);
        $this->assertSame([], $this->step('owner', 'activate', $card)->json('done'));

        // ...and the new school registers the same pupil for itself.
        $second = $this->register($student, 'other_owner');
        $this->assertSame('SIG-'.$student->id, $second['number']);

        // An expired card is shown as expired and may be followed by a new one.
        Enrollment::where('student_id', $student->id)->where('school_id', $this->primary->id)->update(['status' => 'active']);
        $this->card($card)->update(['valid_until' => now()->subDay()]);
        $this->verify($printed['verify_path'])->assertJsonPath('status', 'expired');
        $this->assertSame(1, $this->call_('owner', 'GET', 'dashboard')->json('cards.expired'));
        $this->assertSame([], $this->printCard($card)->json('cards'));
        $this->call_('owner', 'POST', "people/{$identity['id']}/cards")->assertCreated();
    }

    public function test_sponsored_pupils_are_included_and_leavers_are_not(): void
    {
        $sponsored = $this->student(status: DB::getDriverName() === 'sqlite' ? 'active' : 'sponsored', disk: 'public'); // SQLite keeps the first, shorter status list
        $gone = $this->student(status: 'transferred');

        $ids = array_column($this->call_('owner', 'GET', 'candidates?type=student')->assertOk()->json('data'), 'id');
        $this->assertContains($sponsored->id, $ids);
        $this->assertNotContains($gone->id, $ids);
        $this->call_('owner', 'POST', 'people', ['category' => 'student', 'student_id' => $gone->id])->assertStatus(422);

        // A photo saved before photos were private (still on the public disk) is found too.
        $identity = $this->register($sponsored);
        $this->assertStringStartsWith('data:image/', $identity['photo']);
    }

    public function test_staff_are_captured_from_their_records_and_bulk_work_reports_what_it_skips(): void
    {
        $this->student(photo: false);
        $this->student();
        $this->employee($this->primary);

        $candidates = $this->call_('owner', 'GET', 'candidates?type=staff')->assertOk()->json('data');
        $this->assertSame('security', $candidates[0]['category']);
        $this->assertSame('EMP-1', $candidates[0]['number']);
        $this->assertArrayNotHasKey('basic_salary_cents', $candidates[0]);

        $this->call_('owner', 'POST', 'people/bulk', ['type' => 'student'])->assertOk()->assertJson(['created' => 2, 'remaining' => 0]);
        $this->call_('owner', 'POST', 'people/bulk', ['type' => 'student'])->assertOk()->assertJson(['created' => 0]);
        $this->call_('owner', 'POST', 'people/bulk', ['type' => 'staff'])->assertOk()->assertJson(['created' => 1]);

        $ids = IdentityCard::allSchools()->pluck('id')->all();
        $result = $this->call_('owner', 'POST', 'cards/submit', ['ids' => $ids])->assertOk()->json();
        $this->assertCount(1, $result['done']);
        $this->assertCount(2, $result['skipped'], 'no photo, no card');

        // The directory finds people by name and number, and filters by category, class and status.
        $class = $this->setup[$this->primary->id]['class']->id;
        $this->assertSame(1, $this->call_('owner', 'GET', 'people?search=Mlinzi')->json('meta.total'));
        $this->assertSame(2, $this->call_('owner', 'GET', 'people?category=student&search=ALP')->json('meta.total'));
        $this->assertSame(2, $this->call_('owner', 'GET', "people?school_class_id={$class}")->json('meta.total'));
        $this->assertSame(1, $this->call_('owner', 'GET', 'people?status=pending_approval')->json('meta.total'));
        $this->assertSame(1, $this->call_('owner', 'GET', 'people?category=staff')->json('meta.total'));

        $this->call_('owner', 'GET', 'reports')->assertOk();
        $this->assertGreaterThan(0, $this->call_('head_teacher', 'GET', 'audit')->assertOk()->json('meta.total'));
        $this->assertSame(0, IdentityEvent::allSchools()->where('school_id', '!=', $this->primary->id)->count());
    }

    public function test_hostile_input_is_refused(): void
    {
        // A script pretending to be a picture, and an SVG.
        foreach ([UploadedFile::fake()->createWithContent('x.jpg', '<?php system($_GET["c"]);'), UploadedFile::fake()->createWithContent('x.svg', '<svg onload=alert(1)/>')] as $file) {
            $this->call_('owner', 'POST', 'people', ['category' => 'security', 'full_name' => 'Guard', 'photo' => $file])->assertStatus(422);
        }
        $this->assertSame([], Storage::disk('local')->allFiles());

        // Staff categories need a staff record; a student id must exist.
        $this->call_('owner', 'POST', 'people', ['category' => 'teaching', 'full_name' => 'Fake Teacher'])->assertStatus(422);
        $this->call_('owner', 'POST', 'people', ['category' => 'student', 'student_id' => 999999])->assertStatus(422);

        $guard = $this->call_('owner', 'POST', 'people', ['category' => 'security', 'full_name' => 'Outside Guard', 'photo' => UploadedFile::fake()->image('g.png', 900, 900)])->assertCreated()->json();
        $this->assertStringStartsWith('EXT-', $guard['number']);
        $this->assertStringStartsWith('data:image/jpeg', $guard['photo'], 're-encoded');
        $this->call_('owner', 'POST', "people/{$guard['id']}", ['category' => 'student'])->assertStatus(422);

        // The uploaded photo is private: the signed file route does not serve its folder.
        $path = Identity::allSchools()->findOrFail($guard['id'])->photo_path;
        $this->assertStringStartsWith("identity-photos/{$this->primary->id}/", $path);
        Storage::disk('local')->assertExists($path);
        $this->get('/api/files/'.$path)->assertStatus(403);

        // Template colours end up in style attributes.
        $template = $this->call_('owner', 'GET', 'templates')->assertOk()->json('data.0');
        $template['options']['colors']['student'] = 'red;background:url(//evil)';
        $this->call_('owner', 'PUT', "templates/{$template['id']}", $template)->assertStatus(422);
        $template['options']['colors']['student'] = '#112233';
        $template['options']['header_color'] = 'url(//evil)';
        $this->call_('owner', 'PUT', "templates/{$template['id']}", $template)->assertStatus(422);
        $designs = array_column($this->call_('owner', 'GET', 'templates')->json('data'), 'design');
        $this->assertSame([], array_diff(['campus', 'prestige', 'horizon', 'academy', 'spectrum', 'emerald', 'sunset'], $designs));
        $this->call_('owner', 'DELETE', "templates/{$template['id']}")->assertStatus(422);
    }

    public function test_the_academic_office_runs_the_whole_module_without_an_administrator(): void
    {
        $card = $this->register($this->student(), 'academic_pri')['card']['id'];
        $this->step('academic_pri', 'submit', $card)->assertJsonPath('done', [$card]);
        $this->step('academic_pri', 'approve', $card)->assertOk()->assertJsonPath('done', [$card]);
        $this->call_('academic_pri', 'POST', 'cards/print', ['ids' => [$card]])->assertOk()->assertJsonCount(1, 'cards');
        $this->step('academic_pri', 'activate', $card)->assertJsonPath('done', [$card]);
        $this->step('academic_pri', 'suspend', $card, 'Check')->assertJsonPath('done', [$card]);
        $this->step('academic_pri', 'reactivate', $card)->assertJsonPath('done', [$card]);
        $this->step('academic_pri', 'revoke', $card, 'Left school')->assertJsonPath('done', [$card]);

        $template = $this->call_('academic_pri', 'GET', 'templates')->assertOk()->json('data.0');
        $this->call_('academic_pri', 'PUT', "templates/{$template['id']}", $template)->assertOk();

        // The signature stays the head of school's own.
        $this->call_('academic_pri', 'GET', 'signature')->assertForbidden();
        $this->step('academic_pri', 'sign', $card)->assertForbidden();
    }

    public function test_the_access_screen_ticks_match_the_roles_and_can_take_access_away(): void
    {
        $ticks = fn (string $role) => Role::findByName($role, 'web')->permissions->pluck('name')->sort()->values()->all();
        $this->assertSame(['identity.approve', 'identity.manage', 'identity.view'], $ticks('academic_pri'));
        $this->assertSame(['identity.manage', 'identity.view'], array_values(array_intersect($ticks('accountant'), IdentityPermissions::ALL)));
        $this->assertSame(['identity.approve', 'identity.view'], array_values(array_intersect($ticks('head_teacher'), IdentityPermissions::ALL)));

        $card = $this->register($this->student())['card']['id'];
        $this->step('academic_pri', 'submit', $card);
        Role::findByName('academic_pri', 'web')->revokePermissionTo('identity.approve');
        $this->step('academic_pri', 'approve', $card)->assertForbidden();
        $this->call_('academic_pri', 'GET', 'people')->assertOk();
        // The head of school, with approval ticked, can still save a signature and approve.
        $this->call_('head_teacher', 'POST', 'signature', ['signature' => $this->signatureSheet()])->assertOk();
        $this->step('head_teacher', 'approve', $card)->assertOk()->assertJsonPath('done', [$card]);
    }

    /** A signature written on a sheet of off-white paper, as a phone would photograph it. */
    private function signatureSheet(bool $blank = false): UploadedFile
    {
        $sheet = imagecreatetruecolor(800, 400);
        imagefill($sheet, 0, 0, imagecolorallocate($sheet, 236, 232, 224));
        if (! $blank) {
            imagesetthickness($sheet, 7);
            $ink = imagecolorallocate($sheet, 35, 35, 60);
            imageline($sheet, 200, 260, 300, 140, $ink);
            imageline($sheet, 300, 140, 380, 270, $ink);
            imageline($sheet, 380, 270, 600, 180, $ink);
        }
        ob_start();
        imagejpeg($sheet, null, 90);

        return UploadedFile::fake()->createWithContent('signature.jpg', (string) ob_get_clean());
    }

    private function stored(callable $read): mixed
    {
        return $read();
    }

    public function test_a_head_of_school_signs_cards_and_each_side_is_told(): void
    {
        $notices = fn (string $type, string $role) => $this->stored(fn () => SchoolNotification::where('type', $type)->where('recipient_role', $role)->count());
        $signatureOf = fn (int $id) => $this->stored(fn () => IdentityCard::findOrFail($id)->snapshot['signature'] ?? null);
        $new = fn () => $this->register($this->student())['card']['id'];

        // Only a head of school has a signature here.
        foreach (['owner', 'academic_pri', 'accountant'] as $who) {
            $this->call_($who, 'GET', 'signature')->assertForbidden();
            $this->call_($who, 'POST', 'signature', ['signature' => $this->signatureSheet()])->assertForbidden();
        }
        $this->call_('head_teacher', 'GET', 'signature')->assertOk()->assertJsonPath('signature', null);
        $this->call_('head_teacher', 'POST', 'signature', ['signature' => $this->signatureSheet(blank: true)])->assertStatus(422)->assertJsonValidationErrors('signature');

        // Submitting tells the head of school. Approved before a signature is saved: no signature on the card.
        $early = $new();
        $this->step('academic_pri', 'submit', $early)->assertJsonPath('done', [$early]);
        $this->assertSame(1, $notices('identity_pending', 'head_teacher'));
        $this->step('head_teacher', 'approve', $early)->assertJsonPath('done', [$early]);
        $this->assertNull($signatureOf($early));
        $this->assertSame(1, $notices('identity_approved', 'academic_pri'), 'the academic office is told');
        $this->step('head_teacher', 'sign', $early)->assertJsonPath('done', [])->assertJsonPath('skipped.0.reason', __('messages.identity_no_signature'));

        // The paper is removed: what is kept is ink on a clear background.
        $saved = $this->call_('head_teacher', 'POST', 'signature', ['signature' => $this->signatureSheet()])->assertOk()->json('signature');
        $this->assertStringStartsWith('data:image/png;base64,', $saved);
        $image = imagecreatefromstring(base64_decode(substr($saved, 22)));
        $this->assertLessThanOrEqual(600, imagesx($image));
        $alphas = [];
        for ($x = 0; $x < imagesx($image); $x++) {
            for ($y = 0; $y < imagesy($image); $y++) {
                $alphas[] = (imagecolorat($image, $x, $y) >> 24) & 127;
            }
        }
        $this->assertSame(127, max($alphas), 'paper is transparent');
        $this->assertLessThan(20, min($alphas), 'ink is solid');

        // An earlier card can now be signed, once; managers cannot do it for the head.
        $this->call_('academic_pri', 'POST', 'approvals/sign', ['ids' => [$early]])->assertForbidden();
        $this->step('owner', 'sign', $early)->assertForbidden();
        $this->step('head_teacher', 'sign', $early)->assertJsonPath('done', [$early]);
        $this->step('head_teacher', 'sign', $early)->assertJsonPath('skipped.0.reason', __('messages.identity_already_signed'));
        $printed = $this->printCard($early)->assertOk();
        $this->assertStringStartsWith('data:image/png', $printed->json('cards.0.signature'));

        // From now on approving signs; somebody else approving never puts the head's signature on a card.
        $signed = $new();
        $this->step('academic_pri', 'submit', $signed);
        $this->step('head_teacher', 'approve', $signed);
        $this->assertNotNull($signatureOf($signed));
        $unsigned = $new();
        $this->step('academic_pri', 'submit', $unsigned);
        $this->step('owner', 'approve', $unsigned);
        $this->assertNull($signatureOf($unsigned));
        $this->assertNull($this->printCard($unsigned)->json('cards.0.signature'));

        // Removing the saved signature leaves signed cards as they were.
        $this->call_('head_teacher', 'DELETE', 'signature')->assertOk()->assertJsonPath('signature', null);
        $this->assertStringStartsWith('data:image/png', $this->printCard($signed)->json('cards.0.signature'));
    }
}
