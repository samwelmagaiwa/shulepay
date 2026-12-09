<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\User;
use App\Support\PrivateFiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * The superadmin controls the signed links to private uploads from the Session Timeout page.
 */
class PrivateFileSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/superadmin/private-file-settings';

    private const VALID = ['enabled' => true, 'link_minutes' => 30, 'browser_cache_seconds' => 300, 'requests_per_minute' => 200];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
    }

    private function as(string $role): array
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        $school = School::firstOrCreate(['code' => 'PFS'], ['name' => 'Pfs', 'slug' => 'pfs', 'level' => 'primary', 'is_active' => true]);
        $u = User::factory()->create(['school_id' => $school->id]);
        $u->assignRole($role);
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.$u->createToken('t')->plainTextToken];
    }

    public function test_only_the_superadmin_can_read_or_change_them(): void
    {
        foreach (['owner', 'accountant'] as $role) {
            $h = $this->as($role);
            $this->getJson(self::URL, $h)->assertForbidden();
            $this->putJson(self::URL, self::VALID, $h)->assertForbidden();
        }

        $h = $this->as('superadmin');
        $this->getJson(self::URL, $h)->assertOk()
            ->assertJsonPath('enabled', true)
            ->assertJsonPath('link_minutes', 60)
            ->assertJsonPath('bounds.link_minutes.max', 1440);
        $this->putJson(self::URL, self::VALID, $h)->assertOk()->assertJsonPath('link_minutes', 30);
    }

    public function test_saved_values_take_effect_immediately(): void
    {
        $this->putJson(self::URL, ['link_minutes' => 5] + self::VALID, $this->as('superadmin'))->assertOk();

        $url = PrivateFiles::url(PrivateFiles::store(UploadedFile::fake()->image('a.png'), 'assets'));
        $this->travel(4)->minutes();
        $this->get($url)->assertOk();
        $this->travel(2)->minutes();
        $this->get($url)->assertForbidden();
    }

    public function test_switched_off_links_do_not_expire_but_still_need_their_signature(): void
    {
        $h = $this->as('superadmin');
        $this->putJson(self::URL, ['enabled' => false] + self::VALID, $h)->assertOk()->assertJsonPath('enabled', false);

        $path = PrivateFiles::store(UploadedFile::fake()->image('a.png'), 'student-photos');
        $url = PrivateFiles::url($path);
        $this->assertStringNotContainsString('expires=', $url);

        $this->travel(30)->days();
        $this->get($url)->assertOk();
        $this->get('/api/files/'.$path)->assertForbidden();

        // Switched back on: new links expire again.
        $this->putJson(self::URL, self::VALID, $h)->assertOk();
        $this->assertStringContainsString('expires=', PrivateFiles::url($path));
    }

    public function test_out_of_range_values_are_refused(): void
    {
        $h = $this->as('superadmin');

        $this->putJson(self::URL, ['link_minutes' => 0] + self::VALID, $h)->assertUnprocessable();
        $this->putJson(self::URL, ['requests_per_minute' => 1] + self::VALID, $h)->assertUnprocessable();
        $this->putJson(self::URL, ['browser_cache_seconds' => 999999] + self::VALID, $h)->assertUnprocessable();
    }

    public function test_a_broken_saved_value_falls_back_to_the_default(): void
    {
        PrivateFiles::saveSettings(['enabled' => true, 'link_minutes' => 99999]);

        $this->assertSame(60, PrivateFiles::linkMinutes());
    }
}
