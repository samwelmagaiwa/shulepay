<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\PrivateFiles;
use App\Support\SessionCookie;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Sensitive uploads sit on the private disk and are reached only with a short-lived signed link.
 */
class PrivateFilesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        $this->actingAs(User::factory()->create(['is_active' => true]));
    }

    public function test_a_link_opens_only_for_the_signed_in_person_it_was_made_for(): void
    {
        $path = PrivateFiles::store(UploadedFile::fake()->image('kid.jpg'), 'student-photos');
        $url = PrivateFiles::url($path);
        $owner = auth()->user();

        auth()->forgetGuards();
        $this->get($url, ['Accept' => 'application/json'])->assertStatus(401);
        $this->assertNull(PrivateFiles::url($path), 'no address is handed to a visitor');

        $other = User::factory()->create(['is_active' => true]);
        $this->actingAs($other)->get($url, ['Accept' => 'application/json'])->assertStatus(401);
        $this->actingAs($other)->get(str_replace('by='.$owner->id, 'by='.$other->id, $url))->assertForbidden();

        auth()->forgetGuards();
        $this->withUnencryptedCookie(SessionCookie::NAME, $owner->createToken('t')->plainTextToken)->get($url)->assertOk();
    }

    public function test_an_upload_goes_to_the_private_disk(): void
    {
        $path = PrivateFiles::store(UploadedFile::fake()->image('kid.jpg'), 'student-photos');

        Storage::disk('local')->assertExists($path);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_a_signed_link_serves_the_file_and_nothing_else_does(): void
    {
        $path = PrivateFiles::store(UploadedFile::fake()->create('bill.pdf', 20, 'application/pdf'), 'supplier-bills');
        $url = PrivateFiles::url($path);

        $this->assertStringStartsWith('/api/files/supplier-bills/', $url);
        $this->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        // No signature, a tampered one, or another file under the same signature: refused.
        $this->get('/api/files/'.$path)->assertForbidden();
        $this->get($url.'x')->assertForbidden();
        $this->get(str_replace('supplier-bills/', 'supplier-bills/other', $url))->assertForbidden();
    }

    public function test_a_link_stops_working_after_it_expires(): void
    {
        $path = PrivateFiles::store(UploadedFile::fake()->image('a.png'), 'assets');
        $url = PrivateFiles::url($path);

        $this->travel(PrivateFiles::linkMinutes() + 1)->minutes();

        $this->get($url)->assertForbidden();
    }

    public function test_only_the_private_folders_get_links(): void
    {
        $this->assertNull(PrivateFiles::url('logos/school.png'));
        $this->assertNull(PrivateFiles::url('student-photos/../../.env'));
        $this->assertNull(PrivateFiles::url(null));
    }

    public function test_existing_public_files_are_moved_and_still_served(): void
    {
        Storage::disk('public')->put('student-photos/old.jpg', 'jpeg-bytes');
        Storage::disk('public')->put('logos/school.png', 'logo-bytes');

        $result = PrivateFiles::moveFromPublic();

        $this->assertSame(1, $result['moved']);
        $this->assertSame([], $result['failed']);
        Storage::disk('local')->assertExists('student-photos/old.jpg');
        Storage::disk('public')->assertMissing('student-photos/old.jpg');
        Storage::disk('public')->assertExists('logos/school.png');   // logos stay public

        $this->assertSame(0, PrivateFiles::moveFromPublic()['moved']); // running it again changes nothing
        $this->get(PrivateFiles::url('student-photos/old.jpg'))->assertOk();
    }

    public function test_a_file_not_yet_moved_is_still_served(): void
    {
        Storage::disk('public')->put('supplier-documents/legacy.pdf', '%PDF-1.4');

        $this->get(PrivateFiles::url('supplier-documents/legacy.pdf'))->assertOk();
    }

    // ── Settings come from config/private_files.php (PRIVATE_FILES_* in .env) ──

    public function test_the_link_lifetime_is_configurable(): void
    {
        config(['private_files.link_minutes' => 5]);
        $path = PrivateFiles::store(UploadedFile::fake()->image('a.png'), 'assets');
        $url = PrivateFiles::url($path);

        $this->travel(4)->minutes();
        $this->get($url)->assertOk();
        $this->travel(2)->minutes();
        $this->get($url)->assertForbidden();
    }

    public function test_the_private_folders_are_configurable(): void
    {
        config(['private_files.folders' => ['student-photos']]);

        $this->assertNotNull(PrivateFiles::url('student-photos/a.jpg'));
        $this->assertNull(PrivateFiles::url('assets/a.jpg'));
    }

    public function test_the_browser_cache_never_outlives_the_link(): void
    {
        config(['private_files.link_minutes' => 2, 'private_files.browser_cache_seconds' => 3600]);
        $path = PrivateFiles::store(UploadedFile::fake()->image('a.png'), 'assets');

        $this->get(PrivateFiles::url($path))->assertHeader('Cache-Control', 'max-age=120, private');
    }

    public function test_the_public_disk_is_refused_even_if_configured(): void
    {
        config(['private_files.disk' => 'public']);

        $this->assertSame('local', PrivateFiles::disk());
    }
}
