<?php

use App\Http\Controllers\AnnouncementFileController;
use Illuminate\Support\Facades\Route;

// Announcement attachments are private files. The API hands out short-lived signed links
// (see AnnouncementFile::getUrlAttribute); a link with a missing, wrong or expired signature gets a 403.
Route::get('announcement-files/{announcement_file}', [AnnouncementFileController::class, 'show'])
    ->whereNumber('announcement_file')
    ->middleware(['signed', 'throttle:120,1'])
    ->name('announcement-files.show');