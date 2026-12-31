<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\User;
use App\Support\StudentPhoto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * A pupil's photograph, from the phone that took it to the file that is kept.
 */
class StudentPhotoTest extends TestCase
{
    use RefreshDatabase;

    private const DISK = 'local';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(self::DISK);
    }

    public function test_a_large_picture_is_stored_small(): void
    {
        $path = StudentPhoto::store(UploadedFile::fake()->image('phone.jpg', 3000, 2000));

        [$width, $height, $type] = getimagesizefromstring(Storage::disk(self::DISK)->get($path));
        $this->assertSame([1200, 800, IMAGETYPE_JPEG], [$width, $height, $type]);
        $this->assertStringStartsWith('student-photos/', $path);
    }

    public function test_the_picture_is_turned_upright_and_the_cameras_notes_are_dropped(): void
    {
        ob_start();
        imagejpeg(imagecreatetruecolor(40, 20));
        $jpeg = (string) ob_get_clean();
        // EXIF segment saying "rotate a quarter turn", as a phone held upright writes it.
        $exif = "Exif\0\0II*\0".pack('V', 8).pack('v', 1).pack('vvVvv', 0x0112, 3, 1, 6, 0).pack('V', 0);
        $jpeg = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);

        $stored = Storage::disk(self::DISK)->get(StudentPhoto::store(UploadedFile::fake()->createWithContent('phone.jpg', $jpeg)));

        [$width, $height] = getimagesizefromstring($stored);
        $this->assertSame([20, 40], [$width, $height]);
        $this->assertStringNotContainsString('Exif', $stored);
    }

    public function test_a_file_that_is_not_a_picture_is_refused(): void
    {
        $this->expectException(ValidationException::class);

        StudentPhoto::store(UploadedFile::fake()->createWithContent('photo.jpg', '<?php echo 1;'));
    }

    public function test_a_photo_is_saved_replaced_and_removed_on_the_student(): void
    {
        Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->syncRoles(['superadmin']);
        $this->actingAs($user);
        $student = Student::create(['first_name' => 'Asha', 'last_name' => 'Juma', 'status' => 'active']);
        $save = fn (array $data) => $this->post("/api/students/{$student->id}/full", $data + ['_method' => 'PUT'], ['Accept' => 'application/json']);

        $save(['photo' => UploadedFile::fake()->image('one.jpg', 2400, 3200)])->assertOk();
        $first = $student->fresh()->photo;
        Storage::disk(self::DISK)->assertExists($first);

        // Saving other details leaves the photo alone.
        $save(['first_name' => 'Aisha'])->assertOk();
        $this->assertSame($first, $student->fresh()->photo);

        $save(['photo' => UploadedFile::fake()->image('two.png', 600, 800)])->assertOk();
        $second = $student->fresh()->photo;
        $this->assertNotSame($first, $second);
        Storage::disk(self::DISK)->assertMissing($first);

        $save(['remove_photo' => 1])->assertOk();
        $this->assertNull($student->fresh()->photo);
        Storage::disk(self::DISK)->assertMissing($second);

        // Over 2 MB or not a photo: refused, with a message that says why.
        $save(['photo' => UploadedFile::fake()->create('huge.jpg', 2049, 'image/jpeg')])
            ->assertStatus(422)->assertJsonPath('errors.photo.0', __('messages.photo_too_large'));
        $save(['photo' => UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf')])
            ->assertStatus(422)->assertJsonPath('errors.photo.0', __('messages.photo_wrong_type'));
        $this->assertNull($student->fresh()->photo);
    }
}
