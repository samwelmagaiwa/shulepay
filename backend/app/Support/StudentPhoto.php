<?php

namespace App\Support;

use App\Models\Student;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Stores pupils' photographs. Every upload is decoded and re-encoded, which turns a camera picture upright,
 * keeps it small and drops metadata (such as the GPS position) and anything hidden in the file.
 */
class StudentPhoto
{
    /** Largest file a user may choose, 2 MB; the browser checks the same figure (utils/photo.js). */
    public const RULE = 'nullable|file|mimes:jpg,jpeg,png,webp|max:2048';

    private const MAX_PIXELS = 25_000_000;

    private const MAX_SIDE = 1200;

    /** @return array<string, string> what the user reads when the file is refused */
    public static function messages(): array
    {
        return [
            'photo.max' => __('messages.photo_too_large'),
            'photo.uploaded' => __('messages.photo_too_large'),
            'photo.mimes' => __('messages.photo_wrong_type'),
            'photo.file' => __('messages.photo_wrong_type'),
        ];
    }

    public static function store(UploadedFile $file): string
    {
        $bytes = (string) $file->get();
        $size = @getimagesizefromstring($bytes);

        // Checked before decoding: a tiny file can declare an image that exhausts memory.
        if (! $size || $size[0] * $size[1] > self::MAX_PIXELS || ! in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            self::reject();
        }
        $source = @imagecreatefromstring($bytes) ?: self::reject();
        if ($size[2] === IMAGETYPE_JPEG) {
            $source = self::upright($source, (string) $file->getRealPath());
        }

        [$width, $height] = [imagesx($source), imagesy($source)];
        $scale = min(1, self::MAX_SIDE / max($width, $height));
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));
        $target = imagecreatetruecolor($targetWidth, $targetHeight);
        imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

        ob_start();
        imagejpeg($target, null, 90);
        $path = 'student-photos/'.Str::random(40).'.jpg';
        if (! Storage::disk(PrivateFiles::disk())->put($path, (string) ob_get_clean())) {
            self::reject();
        }

        return $path;
    }

    /** Remove a replaced photograph once the change is saved, unless another record still uses it. */
    public static function forget(?string $path): void
    {
        if (! $path) {
            return;
        }
        DB::afterCommit(function () use ($path) {
            if (Student::withTrashed()->where('photo', $path)->doesntExist()) {
                PrivateFiles::delete($path);
            }
        });
    }

    /** Phones store the picture as the sensor saw it and note the rotation beside it. */
    private static function upright(\GdImage $image, string $file): \GdImage
    {
        $exif = function_exists('exif_read_data') ? (@exif_read_data($file) ?: []) : [];

        return match ((int) ($exif['Orientation'] ?? 1)) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };
    }

    private static function reject(): never
    {
        throw ValidationException::withMessages(['photo' => __('messages.identity_photo_invalid')]);
    }
}
