<?php

namespace App\Support;

use App\Models\SystemSetting;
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
    // Settings: config/private_files.php (PRIVATE_FILES_* in .env) gives the defaults; what the superadmin saves on
    // the Session Timeout page (system_settings key "private_files") overrides them from the next request on.

    public const SETTINGS_KEY = 'private_files';

    /** Allowed range of each setting the superadmin can change: [min, max]. */
    public const BOUNDS = [
        'link_minutes' => [1, 1440],
        'browser_cache_seconds' => [0, 86400],
        'requests_per_minute' => [10, 2000],
    ];

    /** @var array<string, mixed>|null the settings, read at most every 30 seconds (queue workers run for days) */
    private static ?array $settings = null;

    private static int $settingsReadAt = 0;

    /**
     * The settings in force: the saved ones over the .env defaults. A saved value that is missing or out of range
     * falls back to the default rather than breaking every photo on the site.
     *
     * @return array{enabled: bool, link_minutes: int, browser_cache_seconds: int, requests_per_minute: int}
     */
    public static function settings(): array
    {
        if (self::$settings !== null && time() - self::$settingsReadAt < 30) {
            return self::$settings;
        }

        $defaults = [
            'enabled' => true,
            'link_minutes' => (int) config('private_files.link_minutes', 60),
            'browser_cache_seconds' => (int) config('private_files.browser_cache_seconds', 600),
            'requests_per_minute' => (int) config('private_files.requests_per_minute', 300),
        ];
        $saved = SystemSetting::get(self::SETTINGS_KEY, []);
        $saved = is_array($saved) ? $saved : [];

        $settings = ['enabled' => array_key_exists('enabled', $saved) ? (bool) $saved['enabled'] : $defaults['enabled']];
        foreach (self::BOUNDS as $key => [$min, $max]) {
            $value = isset($saved[$key]) && is_numeric($saved[$key]) ? (int) $saved[$key] : $defaults[$key];
            $settings[$key] = $value >= $min && $value <= $max ? $value : $defaults[$key];
        }

        self::$settingsReadAt = time();

        return self::$settings = $settings;
    }

    /** Save the superadmin's settings; they are used from the very next request. */
    public static function saveSettings(array $settings): void
    {
        SystemSetting::set(self::SETTINGS_KEY, array_intersect_key($settings, array_flip(['enabled', ...array_keys(self::BOUNDS)])));
        self::$settings = null;
    }

    /** Forget the settings read in this request (tests, and right after a save). */
    public static function flushSettings(): void
    {
        self::$settings = null;
    }

    /**
     * Whether links expire. When the superadmin switches this off, links still need their signature (files never
     * become public) but they no longer expire, until it is switched on again.
     */
    public static function expiryEnabled(): bool
    {
        return self::settings()['enabled'];
    }

    public static function requestsPerMinute(): int
    {
        return self::settings()['requests_per_minute'];
    }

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
        return self::settings()['link_minutes'];
    }

    /** How long the browser may keep an opened file, in seconds: never past the link's own lifetime. */
    public static function browserCacheSeconds(): int
    {
        $seconds = self::settings()['browser_cache_seconds'];

        return self::expiryEnabled() ? min($seconds, self::linkMinutes() * 60) : $seconds;
    }

    public static function store(UploadedFile $file, string $folder): string
    {
        return $file->store($folder, self::disk());
    }

    /**
     * A relative signed link (no host in the signature, so it survives the proxies in front of the app) that opens
     * only for the signed-in person it was made for; null for a visitor.
     */
    public static function url(?string $path): ?string
    {
        $viewer = auth()->id();
        if (! $viewer || ! $path || ! self::isAllowed($path)) {
            return null;
        }
        $parameters = ['path' => $path, 'by' => $viewer];

        if (! self::expiryEnabled()) {
            return URL::signedRoute('private-files.show', $parameters, absolute: false);
        }

        return URL::temporarySignedRoute('private-files.show', now()->addMinutes(self::linkMinutes()), $parameters, absolute: false);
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
