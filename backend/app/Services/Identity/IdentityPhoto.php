<?php

namespace App\Services\Identity;

use App\Support\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Card photographs, kept on the private disk and only ever sent inside an authorised response.
 * Every upload is decoded and re-encoded, which drops metadata (GPS position) and anything hidden in the file.
 */
class IdentityPhoto
{
    private const MAX_PIXELS = 25_000_000;

    private const WIDTH = 480;

    private const HEIGHT = 600;

    public static function store(UploadedFile $file): string
    {
        $bytes = (string) $file->get();
        $size = @getimagesizefromstring($bytes);

        // Checked before decoding: a tiny file can declare an image that exhausts memory.
        if (! $size || $size[0] * $size[1] > self::MAX_PIXELS || ! in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            self::reject();
        }
        $source = @imagecreatefromstring($bytes) ?: self::reject();

        // Centre-crop to the card's 4:5 portrait frame.
        [$width, $height] = [imagesx($source), imagesy($source)];
        $cropWidth = (int) min($width, $height * self::WIDTH / self::HEIGHT);
        $cropHeight = (int) min($height, $width * self::HEIGHT / self::WIDTH);
        $target = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255));
        imagecopyresampled($target, $source, 0, 0, intdiv($width - $cropWidth, 2), intdiv($height - $cropHeight, 2), self::WIDTH, self::HEIGHT, $cropWidth, $cropHeight);

        ob_start();
        imagejpeg($target, null, 86);
        $path = self::folder().'/'.Str::random(40).'.jpg';
        Storage::disk('local')->put($path, (string) ob_get_clean());

        return $path;
    }

    /** A card keeps its own copy, so a later upload cannot change what was approved. */
    public static function copyForCard(string $disk, string $path): ?string
    {
        $bytes = self::read($disk, $path);
        if ($bytes === null) {
            return null;
        }
        $copy = self::folder().'/cards/'.Str::random(40).'.'.(pathinfo($path, PATHINFO_EXTENSION) ?: 'jpg');
        Storage::disk('local')->put($copy, $bytes);

        return $copy;
    }

    public static function dataUri(string $disk, ?string $path): ?string
    {
        $bytes = $path ? self::read($disk, $path) : null;
        $mime = $bytes ? (getimagesizefromstring($bytes)['mime'] ?? null) : null;

        return $mime ? "data:{$mime};base64,".base64_encode($bytes) : null;
    }

    public static function delete(?string $path): void
    {
        if ($path) {
            Storage::disk('local')->delete($path);
        }
    }

    private static function read(string $disk, string $path): ?string
    {
        return ! str_contains($path, '..') && Storage::disk($disk)->exists($path) ? Storage::disk($disk)->get($path) : null;
    }

    private static function folder(): string
    {
        return 'identity-photos/'.(Tenant::school()?->id ?? 'central');
    }

    private static function reject(): never
    {
        throw ValidationException::withMessages(['photo' => __('messages.identity_photo_invalid')]);
    }
}
