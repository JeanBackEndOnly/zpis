<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Announcement extends Model
{
    protected $table = 'announcement';

    protected $fillable = [
        'employee_id',
        'announcement_title',
        'announcement_description',
    ];

    public function employee_information(): BelongsTo
    {
        // The column is "employee_id", not the guessed "employee_information_id"
        return $this->belongsTo(EmployeeInformation::class, 'employee_id');
    }

    public function announcement_files(): HasMany
    {
        return $this->hasMany(AnnouncementFile::class);
    }
}