<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;

class AnnouncementFile extends Model
{
    protected $table = 'announcement_file';

    protected $fillable = [
        'announcement_id',
        'file_name',
        'announcement_file',
    ];

    protected $appends = ['url', 'extension'];

    public function announcement()
    {
        return $this->belongsTo(Announcement::class);
    }

    /**
     * Attachments are stored on the private disk, so they have no permanent public address.
     * The "url" is a signed link that only works for the next 60 minutes (long enough to
     * read the page, too short to be worth sharing). Reload the page to get fresh links.
     */
    public function getUrlAttribute(): ?string
    {
        if (! $this->exists || ! $this->announcement_file) {
            return null;
        }

        return URL::temporarySignedRoute(
            'announcement-files.show',
            now()->addMinutes(60),
            ['announcement_file' => $this->id]
        );
    }

    public function getExtensionAttribute(): string
    {
        return strtolower(pathinfo($this->announcement_file ?? '', PATHINFO_EXTENSION));
    }
}