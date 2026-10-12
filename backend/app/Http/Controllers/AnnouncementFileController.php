<?php

namespace App\Http\Controllers;

use App\Models\AnnouncementFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves announcement attachments from private storage.
 * The "signed" middleware on the route has already checked the link's signature and expiry.
 */
class AnnouncementFileController extends Controller
{
    public function show(AnnouncementFile $announcement_file): Response
    {
        // The announcement was deleted (archived): its attachments are no longer served
        abort_if($announcement_file->announcement === null, 404);

        $path = $announcement_file->announcement_file;

        // Private disk first; the public disk is a fallback for files that were uploaded by an older version
        // and have not been moved yet (run: php artisan migrate).
        foreach (['local', 'public'] as $disk) {
            if (Storage::disk($disk)->exists($path)) {
                return Storage::disk($disk)->response(
                    $path,
                    $announcement_file->file_name ?? basename($path),
                    [
                        'X-Content-Type-Options' => 'nosniff',
                        'Cache-Control' => 'private, no-store',
                    ]
                );
            }
        }

        abort(404);
    }
}