<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * Uploads that describe people or money (student photos, supplier bills and documents, asset photos) live on the
 * private disk. Nginx serves /storage/ straight from the public disk to anybody with the link, for ever, so these
 * are reached only through a short-lived signed link that the authenticated, school-scoped API hands out.
 */
class PrivateFiles
{
    public const DISK = 'local';

    /** Folders held privately. Anything else (school logos, branding) stays public on purpose. */
    public const FOLDERS = ['student-photos', 'supplier-bills', 'supplier-documents', 'assets'];

    /** How long a link handed to the browser keeps working. */
    public const LINK_MINUTES = 60;

    public static function store(UploadedFile $file, string $folder): string
    {
        return $file->store($folder, self::DISK);
    }

    /** A relative signed link (no host in the signature, so it survives the proxies in front of the app). */
    public static function url(?string $path): ?string
    {
        if (! $path || ! self::isAllowed($path)) {
            return null;
        }

        return URL::temporarySignedRoute('private-files.show', now()->addMinutes(self::LINK_MINUTES), ['path' => $path], absolute: false);
    }

    /** Remove a file wherever it is: an upload from before the move may still sit on the public disk. */
    public static function delete(?string $path): void
    {
        if (! $path) {
            return;
        }
        Storage::disk(self::DISK)->delete($path);
        Storage::disk('public')->delete($path);
    }

    /** The disk that holds the file now, or null. */
    public static function diskFor(string $path): ?string
    {
        foreach ([self::DISK, 'public'] as $disk) {
            if (Storage::disk($disk)->exists($path)) {
                return $disk;
            }
        }

        return null;
    }

    public static function isAllowed(string $path): bool
    {
        if (str_contains($path, '..') || str_contains($path, '\\') || str_starts_with($path, '/')) {
            return false;
        }
        $folder = strtok($path, '/');

        return in_array($folder, self::FOLDERS, true) && substr_count($path, '/') >= 1;
    }

    /**
     * Move every file of the private folders off the public disk. Each file is copied, checked to be the same
     * size on the private disk, and only then removed from the public one, so nothing is lost if it stops half way.
     * Running it again is harmless.
     *
     * @return array{moved: int, skipped: int, failed: list<string>}
     */
    public static function moveFromPublic(): array
    {
        $public = Storage::disk('public');
        $private = Storage::disk(self::DISK);
        $result = ['moved' => 0, 'skipped' => 0, 'failed' => []];

        foreach (self::FOLDERS as $folder) {
            foreach ($public->allFiles($folder) as $path) {
                $size = $public->size($path);
                if (! $private->exists($path) || $private->size($path) !== $size) {
                    $stream = $public->readStream($path);
                    $ok = $stream && $private->writeStream($path, $stream);
                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                    if (! $ok || ! $private->exists($path) || $private->size($path) !== $size) {
                        $result['failed'][] = $path;

                        continue;
                    }
                    $result['moved']++;
                } else {
                    $result['skipped']++;
                }
                $public->delete($path);
            }
        }

        return $result;
    }
}
