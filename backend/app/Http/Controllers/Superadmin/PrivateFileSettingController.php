<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Support\PrivateFiles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET/PUT /api/superadmin/private-file-settings — the superadmin's controls for the signed links to private
 * uploads (student photos, supplier bills and documents, asset photos). Saved values take effect on the next
 * request, override the .env defaults, and can be switched off and on again.
 *
 * Which folders are private and which disk holds them are deliberately not editable here: they stay in
 * config/.env, so nobody can make sensitive files public from a screen.
 */
class PrivateFileSettingController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json($this->payload());
    }

    public function update(Request $request): JsonResponse
    {
        $b = PrivateFiles::BOUNDS;
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'link_minutes' => ['required', 'integer', 'min:'.$b['link_minutes'][0], 'max:'.$b['link_minutes'][1]],
            'browser_cache_seconds' => ['required', 'integer', 'min:'.$b['browser_cache_seconds'][0], 'max:'.$b['browser_cache_seconds'][1]],
            'requests_per_minute' => ['required', 'integer', 'min:'.$b['requests_per_minute'][0], 'max:'.$b['requests_per_minute'][1]],
        ]);
        $data['enabled'] = (bool) $data['enabled'];

        $before = PrivateFiles::settings();
        PrivateFiles::saveSettings($data);

        AuditLogger::log('settings.private_files_updated', $request->user(), [
            'before' => $before,
            'after' => PrivateFiles::settings(),
        ]);

        return response()->json($this->payload());
    }

    private function payload(): array
    {
        $bounds = [];
        foreach (PrivateFiles::BOUNDS as $key => [$min, $max]) {
            $bounds[$key] = ['min' => $min, 'max' => $max];
        }

        return PrivateFiles::settings() + ['bounds' => $bounds];
    }
}
