<?php

namespace App\Services\Identity;

use App\Models\User;
use App\Support\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * A head of school's own signature, printed on the cards that head signs. It is kept on the private disk and only
 * ever sent inside an authorised response. A card keeps its own copy, so changing or removing the signature later
 * does not change cards already signed.
 */
class IdentitySignature
{
    private const MAX_PIXELS = 25_000_000;

    /** The photographed sheet is read at this size at most. */
    private const WORK_SIDE = 900;

    private const WIDTH = 600;

    private const HEIGHT = 240;

    public static function store(User $user, UploadedFile $file): void
    {
        Storage::disk('local')->put(self::path($user), self::clean($file));
    }

    public static function dataUri(User $user): ?string
    {
        return IdentityPhoto::dataUri('local', self::path($user));
    }

    public static function delete(User $user): void
    {
        Storage::disk('local')->delete(self::path($user));
    }

    /** The copy a card carries, or null when this person has saved no signature. */
    public static function copyForCard(User $user): ?string
    {
        $disk = Storage::disk('local');
        if (! $disk->exists(self::path($user))) {
            return null;
        }
        $bytes = (string) $disk->get(self::path($user));
        $copy = self::folder().'/cards/'.sha1($bytes).'.png';
        if (! $disk->exists($copy)) {
            $disk->put($copy, $bytes);
        }

        return $copy;
    }

    /**
     * Keep only the ink: the paper becomes transparent, the empty margin is cut off and the strokes are redrawn in
     * one dark colour, so a signature photographed on a table sits cleanly on the card.
     */
    private static function clean(UploadedFile $file): string
    {
        $bytes = (string) $file->get();
        $size = @getimagesizefromstring($bytes);

        // Checked before decoding: a tiny file can declare an image that exhausts memory.
        if (! $size || $size[0] * $size[1] > self::MAX_PIXELS || ! in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            self::reject();
        }
        $source = @imagecreatefromstring($bytes) ?: self::reject();

        $scale = min(1, self::WORK_SIDE / max(imagesx($source), imagesy($source)));
        $width = max(1, (int) round(imagesx($source) * $scale));
        $height = max(1, (int) round(imagesy($source) * $scale));
        $sheet = imagecreatetruecolor($width, $height);
        // A transparent upload is read as ink on white paper.
        imagefill($sheet, 0, 0, imagecolorallocate($sheet, 255, 255, 255));
        imagecopyresampled($sheet, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));

        // The paper is most of the picture, so its brightness is found among the lighter pixels.
        $levels = array_fill(0, 256, 0);
        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $levels[self::brightness(imagecolorat($sheet, $x, $y))]++;
            }
        }
        $paper = 0;
        for ($seen = 0; $paper < 255 && $seen + $levels[$paper] < $width * $height * 0.7; $paper++) {
            $seen += $levels[$paper];
        }
        $threshold = min($paper - 45, 190);

        [$left, $top, $right, $bottom, $ink] = [$width, $height, -1, -1, 0];
        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                if (self::brightness(imagecolorat($sheet, $x, $y)) < $threshold) {
                    $ink++;
                    [$left, $top, $right, $bottom] = [min($left, $x), min($top, $y), max($right, $x), max($bottom, $y)];
                }
            }
        }
        // A blank sheet, or a picture of something else, is not a signature.
        if ($paper < 90 || $ink < $width * $height * 0.001 || $ink > $width * $height * 0.3) {
            self::reject();
        }

        $inkWidth = $right - $left + 1;
        $inkHeight = $bottom - $top + 1;
        $fit = min(self::WIDTH / $inkWidth, self::HEIGHT / $inkHeight, 1);
        $outWidth = max(1, (int) round($inkWidth * $fit));
        $outHeight = max(1, (int) round($inkHeight * $fit));
        $crop = imagecreatetruecolor($outWidth, $outHeight);
        imagecopyresampled($crop, $sheet, 0, 0, $left, $top, $outWidth, $outHeight, $inkWidth, $inkHeight);

        $signature = imagecreatetruecolor($outWidth, $outHeight);
        imagealphablending($signature, false);
        imagesavealpha($signature, true);
        for ($y = 0; $y < $outHeight; $y++) {
            for ($x = 0; $x < $outWidth; $x++) {
                // GD alpha: 0 is solid, 127 is clear. The fade keeps the edges of the strokes smooth.
                $strength = max(0, min(1, ($paper - 20 - self::brightness(imagecolorat($crop, $x, $y))) / max(1, $paper - 20 - $threshold + 30)));
                imagesetpixel($signature, $x, $y, imagecolorallocatealpha($signature, 16, 26, 64, (int) round(127 * (1 - $strength))));
            }
        }

        ob_start();
        imagepng($signature);

        return (string) ob_get_clean();
    }

    private static function brightness(int $rgb): int
    {
        return intdiv((($rgb >> 16) & 255) * 299 + (($rgb >> 8) & 255) * 587 + ($rgb & 255) * 114, 1000);
    }

    private static function path(User $user): string
    {
        return self::folder().'/'.$user->getKey().'.png';
    }

    private static function folder(): string
    {
        return 'identity-signatures/'.(Tenant::school()?->id ?? 'central');
    }

    private static function reject(): never
    {
        throw ValidationException::withMessages(['signature' => __('messages.identity_signature_invalid')]);
    }
}
