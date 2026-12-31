<?php

namespace App\Http\Controllers;

use App\Support\PrivateFiles;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET /api/files/{path}?by=..&expires=..&signature=.. — serves a private upload.
 * The signature (checked by the route's `signed:relative` middleware) says which file and which person the link was
 * made for; that person also has to be signed in. The browser sends the session cookie by itself, so the links work
 * in <img src> and in a new tab.
 */
class PrivateFileController extends Controller
{
    public function show(string $path): Response
    {
        abort_unless(PrivateFiles::isAllowed($path), 404);
        $viewer = auth('sanctum')->user();
        abort_unless($viewer && (int) $viewer->getAuthIdentifier() === request()->integer('by'), 401);
        abort_unless($viewer->is_active, 403);

        $disk = PrivateFiles::diskFor($path);
        abort_unless($disk, 404);

        $headers = [
            'Cache-Control' => 'private, max-age='.PrivateFiles::browserCacheSeconds(),
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
        ];
        // Opened as a page, an uploaded file runs nothing. (Not for PDFs: Chrome will not show a PDF in a sandbox.)
        if (! str_ends_with(strtolower($path), '.pdf')) {
            $headers['Content-Security-Policy'] = "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox";
        }

        return Storage::disk($disk)->response($path, null, $headers);
    }
}
