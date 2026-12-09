<?php

/*
|--------------------------------------------------------------------------
| Private uploads
|--------------------------------------------------------------------------
|
| Student photos, supplier bills and documents, and asset photos are kept off the public disk and reached only
| through short-lived signed links (App\Support\PrivateFiles, GET /api/files/{path}).
|
| Every value here can be changed in the server's .env without touching code. Then recreate the backend
| container (docker compose -f docker-compose.prod.yml up -d backend): the container rebuilds its config cache
| when it starts. A plain `restart` keeps the old environment.
|
*/

$csv = fn (?string $value, array $default): array => $value === null || trim($value) === ''
    ? $default
    : array_values(array_filter(array_map(fn ($v) => trim($v, " \t/"), explode(',', $value))));

return [

    // Disk the private uploads are written to and served from. It must be a non-public disk.
    'disk' => env('PRIVATE_FILES_DISK', 'local'),

    // Top-level folders that are private and get signed links. Logos and branding are not listed on purpose: the
    // login page shows them before anybody signs in. Removing a folder here stops links being issued for it (its
    // files are NOT made public again); adding one only matters for code that stores into that folder.
    'folders' => $csv(env('PRIVATE_FILES_FOLDERS'), ['student-photos', 'supplier-bills', 'supplier-documents', 'assets']),

    // How long a link handed to the browser keeps working, in minutes (1 minute to 24 hours).
    'link_minutes' => max(1, min(1440, (int) env('PRIVATE_FILES_LINK_MINUTES', 60))),

    // How long the browser may keep a file it has opened, in seconds. Never longer than the link itself lives.
    'browser_cache_seconds' => max(0, (int) env('PRIVATE_FILES_BROWSER_CACHE_SECONDS', 600)),

    // File requests allowed per minute from one address (a page of student photos is one request per photo).
    'requests_per_minute' => max(10, (int) env('PRIVATE_FILES_REQUESTS_PER_MINUTE', 300)),

];
