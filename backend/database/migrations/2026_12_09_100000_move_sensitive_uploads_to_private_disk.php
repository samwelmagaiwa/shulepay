<?php

use App\Support\PrivateFiles;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;

/**
 * Student photos, supplier bills and documents, and asset photos were stored on the public disk, which nginx
 * serves to anyone holding the link. Move the files already uploaded to the private disk; from now on they are
 * reached only through short-lived signed links. No database row changes: the stored paths stay the same.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The test suite migrates a fresh database for every test: it must not move files on the developer's disk.
        if (app()->runningUnitTests()) {
            return;
        }

        $result = PrivateFiles::moveFromPublic();

        Log::warning('Private uploads moved off the public disk', [
            'moved' => $result['moved'],
            'skipped' => $result['skipped'],
            'failed' => $result['failed'],
        ]);
    }

    public function down(): void
    {
        // Files are left where they are: PrivateFileController serves from either disk, and putting them back on
        // the public disk would expose them again.
    }
};
