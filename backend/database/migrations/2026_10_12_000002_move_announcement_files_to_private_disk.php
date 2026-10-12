<?php

use App\Models\AnnouncementFile;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    /**
     * Move announcement attachments uploaded by older versions from the public disk
     * (anyone with the URL could open them) to the private disk.
     * The paths stored in the database stay the same, only the disk changes.
     */
    public function up(): void
    {
        $public = Storage::disk('public');
        $private = Storage::disk('local');

        AnnouncementFile::query()->orderBy('id')->each(function (AnnouncementFile $file) use ($public, $private) {
            $path = $file->getRawOriginal('announcement_file');

            if (! $path || ! $public->exists($path)) {
                return;
            }

            if (! $private->exists($path)) {
                $stream = $public->readStream($path);

                if ($stream === false || $private->writeStream($path, $stream) === false) {
                    throw new RuntimeException("Could not move announcement file {$path} to the private disk.");
                }

                if (is_resource($stream)) {
                    fclose($stream);
                }
            }

            // Only remove the public copy after the private copy is in place
            if ($private->exists($path)) {
                $public->delete($path);
            }
        });
    }

    /**
     * Intentionally empty: files are never moved back to the public disk.
     */
    public function down(): void
    {
        //
    }
};