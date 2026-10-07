<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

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

    public function getUrlAttribute(): ?string
    {
        return $this->announcement_file
            ? Storage::disk('public')->url($this->announcement_file)
            : null;
    }

    public function getExtensionAttribute(): string
    {
        return strtolower(pathinfo($this->announcement_file ?? '', PATHINFO_EXTENSION));
    }
}