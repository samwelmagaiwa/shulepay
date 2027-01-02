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

    /** A pixel is ink when it is this much darker than the paper around it (out of 255, about a quarter). */
    private const INK = 62;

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
     * Keep only the ink of a signature photographed with a phone. The paper's brightness is measured region by
     * region, so shadows, uneven light and off-white paper come out clear; whatever surrounds the sheet, and specks,
     * are dropped. The empty margin is cut off and the strokes are redrawn in one dark colour.
     */
    private static function clean(UploadedFile $file): string
    {
        $sheet = self::read($file);
        $width = imagesx($sheet);
        $height = imagesy($sheet);

        [$paper, $offPaper] = self::paper($sheet);

        // How much darker each pixel is than the paper around it, from 0 to 255.
        $contrast = str_repeat("\0", $width * $height);
        $mask = str_repeat("\0", $width * $height);
        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $i = $y * $width + $x;
                if ($offPaper[$i] !== "\0") {
                    continue;
                }
                $local = max(1, imagecolorat($paper, $x, $y) & 255);
                $value = (int) max(0, min(255, ($local - self::brightness(imagecolorat($sheet, $x, $y))) * 255 / $local));
                $contrast[$i] = chr($value);
                if ($value >= self::INK) {
                    $mask[$i] = "\1";
                }
            }
        }

        [$kept, $box, $pixels] = self::strokes($mask, $width, $height);
        // A blank sheet, or a picture of something else (a page of writing, a face), is not a signature.
        if ($pixels < $width * $height * 0.0008 || $pixels > $width * $height * 0.2 || count($kept) > 150) {
            self::reject();
        }

        return self::draw($contrast, $kept, $box, $width, $height);
    }

    /** The upload, flattened onto white and no larger than needed. */
    private static function read(UploadedFile $file): \GdImage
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

        return $sheet;
    }

    /**
     * The brightness of the bare paper at every point, and which points are not paper at all (a table, a dark edge).
     * The picture is read in small squares: most of each square is paper, so its lighter pixels give the paper there.
     *
     * @return array{0: \GdImage, 1: string}
     */
    private static function paper(\GdImage $sheet): array
    {
        $width = imagesx($sheet);
        $height = imagesy($sheet);
        $side = max(8, intdiv(max($width, $height), 32));
        $columns = (int) ceil($width / $side);
        $rows = (int) ceil($height / $side);

        $light = [];
        for ($row = 0; $row < $rows; $row++) {
            for ($column = 0; $column < $columns; $column++) {
                $values = [];
                for ($y = $row * $side; $y < min($height, ($row + 1) * $side); $y += 2) {
                    for ($x = $column * $side; $x < min($width, ($column + 1) * $side); $x += 2) {
                        $values[] = self::brightness(imagecolorat($sheet, $x, $y));
                    }
                }
                sort($values);
                $light[$row][$column] = $values[(int) ((count($values) - 1) * 0.85)] ?? 255;
            }
        }
        $all = array_merge(...$light);
        sort($all);
        $typical = $all[(int) ((count($all) - 1) * 0.75)];
        // A picture this dark cannot be read.
        if ($typical < 80) {
            self::reject();
        }

        $grid = imagecreatetruecolor($columns, $rows);
        $outside = [];
        for ($row = 0; $row < $rows; $row++) {
            for ($column = 0; $column < $columns; $column++) {
                if ($light[$row][$column] < $typical * 0.5) {
                    // Its neighbours too: the edge between the sheet and what it lies on is not ink.
                    for ($dy = -1; $dy <= 1; $dy++) {
                        for ($dx = -1; $dx <= 1; $dx++) {
                            $outside[($row + $dy).':'.($column + $dx)] = true;
                        }
                    }
                }
                // A square full of ink takes the paper brightness of the squares next to it.
                $near = 0;
                for ($dy = -1; $dy <= 1; $dy++) {
                    for ($dx = -1; $dx <= 1; $dx++) {
                        $near = max($near, $light[$row + $dy][$column + $dx] ?? 0);
                    }
                }
                $value = $light[$row][$column] < $near * 0.75 ? $near : $light[$row][$column];
                imagesetpixel($grid, $column, $row, $value << 16 | $value << 8 | $value);
            }
        }

        // Stretched back over the picture, the squares blend into a smooth picture of the light.
        $paper = imagecreatetruecolor($columns * $side, $rows * $side);
        imagecopyresampled($paper, $grid, 0, 0, 0, 0, $columns * $side, $rows * $side, $columns, $rows);

        $offPaper = str_repeat("\0", $width * $height);
        foreach (array_keys($outside) as $key) {
            [$row, $column] = array_map('intval', explode(':', $key));
            for ($y = max(0, $row * $side); $y < min($height, ($row + 1) * $side); $y++) {
                for ($x = max(0, $column * $side); $x < min($width, ($column + 1) * $side); $x++) {
                    $offPaper[$y * $width + $x] = "\1";
                }
            }
        }

        return [$paper, $offPaper];
    }

    /**
     * The pen strokes: joined-up groups of dark pixels, without specks and without whatever lies along the edge of
     * the picture.
     *
     * @return array{0: list<list<int>>, 1: array{int, int, int, int}, 2: int} the groups, their frame and pixel count
     */
    private static function strokes(string $mask, int $width, int $height): array
    {
        $smallest = max(12, (int) ($width * $height * 0.00004));
        $edgeLimit = (int) (min($width, $height) * 0.12);
        $kept = [];
        [$left, $top, $right, $bottom, $total] = [$width, $height, -1, -1, 0];

        for ($start = 0; $start < $width * $height; $start++) {
            if ($mask[$start] !== "\1") {
                continue;
            }
            $mask[$start] = "\0";
            $stack = [$start];
            $group = [];
            $onEdge = 0;
            while ($stack) {
                $i = array_pop($stack);
                $group[] = $i;
                $x = $i % $width;
                $y = intdiv($i, $width);
                $onEdge += (int) ($x === 0 || $y === 0 || $x === $width - 1 || $y === $height - 1);
                for ($dy = -1; $dy <= 1; $dy++) {
                    for ($dx = -1; $dx <= 1; $dx++) {
                        $nx = $x + $dx;
                        $ny = $y + $dy;
                        if ($nx >= 0 && $ny >= 0 && $nx < $width && $ny < $height && $mask[$ny * $width + $nx] === "\1") {
                            $mask[$ny * $width + $nx] = "\0";
                            $stack[] = $ny * $width + $nx;
                        }
                    }
                }
            }
            if (count($group) < $smallest || $onEdge > $edgeLimit) {
                continue;
            }
            $kept[] = $group;
            $total += count($group);
            foreach ($group as $i) {
                [$x, $y] = [$i % $width, intdiv($i, $width)];
                [$left, $top, $right, $bottom] = [min($left, $x), min($top, $y), max($right, $x), max($bottom, $y)];
            }
        }

        return [$kept, [$left, $top, $right, $bottom], $total];
    }

    /** A transparent picture of the strokes alone, cut to their frame and sized for the card. */
    private static function draw(string $contrast, array $kept, array $box, int $width, int $height): string
    {
        // Only the strokes and the soft pixels right beside them are carried over.
        $ink = imagecreatetruecolor($width, $height);
        foreach ($kept as $group) {
            foreach ($group as $i) {
                [$x, $y] = [$i % $width, intdiv($i, $width)];
                for ($ny = max(0, $y - 1); $ny <= min($height - 1, $y + 1); $ny++) {
                    for ($nx = max(0, $x - 1); $nx <= min($width - 1, $x + 1); $nx++) {
                        $value = ord($contrast[$ny * $width + $nx]);
                        imagesetpixel($ink, $nx, $ny, $value << 16 | $value << 8 | $value);
                    }
                }
            }
        }

        [$left, $top, $right, $bottom] = $box;
        $margin = 4;
        [$left, $top] = [max(0, $left - $margin), max(0, $top - $margin)];
        [$inkWidth, $inkHeight] = [min($width, $right + $margin + 1) - $left, min($height, $bottom + $margin + 1) - $top];
        $fit = min(self::WIDTH / $inkWidth, self::HEIGHT / $inkHeight, 1);
        $outWidth = max(1, (int) round($inkWidth * $fit));
        $outHeight = max(1, (int) round($inkHeight * $fit));
        $crop = imagecreatetruecolor($outWidth, $outHeight);
        imagecopyresampled($crop, $ink, 0, 0, $left, $top, $outWidth, $outHeight, $inkWidth, $inkHeight);

        $signature = imagecreatetruecolor($outWidth, $outHeight);
        imagealphablending($signature, false);
        imagesavealpha($signature, true);
        for ($y = 0; $y < $outHeight; $y++) {
            for ($x = 0; $x < $outWidth; $x++) {
                // GD alpha: 0 is solid, 127 is clear. The fade keeps the edges of the strokes smooth.
                $strength = max(0, min(1, ((imagecolorat($crop, $x, $y) & 255) - self::INK * 0.45) / (self::INK * 0.75)));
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
