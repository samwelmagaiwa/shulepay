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
    // Settings live in config/private_files.php (driven by PRIVATE_FILES_* in .env), not here.

    /** The disk private uploads use. The public disk is refused even if configured: it would undo the point. */
    public static function disk(): string
    {
        $disk = (string) config('private_files.disk', 'local');

        return $disk === 'public' || $disk === '' ? 'local' : $disk;
    }

    /** @return list<string> folders held privately; anything else (school logos, branding) stays public */
    public static function folders(): array
    {
        return config('private_files.folders', []);
    }

    /** How long a link handed to the browser keeps working, in minutes. */
    public static function linkMinutes(): int
    {
        return (int) config('private_files.link_minutes', 60);
    }

    /** How long the browser may keep an opened file, in seconds: never past the link's own lifetime. */
    public static function browserCacheSeconds(): int
    {
        return min((int) config('private_files.browser_cache_seconds', 600), self::linkMinutes() * 60);
    }

    public static function store(UploadedFile $file, string $folder): string
    {
        return $file->store($folder, self::disk());
    }

    /** A relative signed link (no host in the signature, so it survives the proxies in front of the app). */
    public static function url(?string $path): ?string
    {
        if (! $path || ! self::isAllowed($path)) {
            return null;
        }

        return URL::temporarySignedRoute('private-files.show', now()->addMinutes(self::linkMinutes()), ['path' => $path], absolute: false);
    }

    /** Remove a file wherever it is: an upload from before the move may still sit on the public disk. */
    public static function delete(?string $path): void
    {
        if (! $path) {
            return;
        }
        Storage::disk(self::disk())->delete($path);
        Storage::disk('public')->delete($path);
    }

    /** The disk that holds the file now, or null. */
    public static function diskFor(string $path): ?string
    {
        foreach ([self::disk(), 'public'] as $disk) {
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

        return in_array($folder, self::folders(), true) && substr_count($path, '/') >= 1;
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
        $private = Storage::disk(self::disk());
        $result = ['moved' => 0, 'skipped' => 0, 'failed' => []];

        foreach (self::folders() as $folder) {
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
