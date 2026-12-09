<?php

namespace App\Http\Controllers;

use App\Support\PrivateFiles;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET /api/files/{path}?expires=..&signature=.. — serves a private upload to whoever holds a valid signed link.
 * The signature (checked by the route's `signed:relative` middleware) is the authorization: links are only
 * produced by authenticated, school-scoped API responses and stop working after private_files.link_minutes (config).
 * No bearer token is needed, so the links work in <img src> and in a new tab.
 */
class PrivateFileController extends Controller
{
    public function show(string $path): Response
    {
        abort_unless(PrivateFiles::isAllowed($path), 404);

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
