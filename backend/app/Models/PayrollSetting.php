<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One value of one payroll setting, valid from "effective_from" until a later row of the
 * same key takes over. "value" is stored as text; PayrollSettingDefinitions turns it into
 * the right type (number, text or list).
 *
 * Do not read this table directly in the computation: use App\Services\Payroll\PayrollSettings.
 */
class PayrollSetting extends Model
{
    protected $table = 'payroll_settings';

    protected $fillable = [
        'key',
        'value',
        'effective_from',
        'updated_by',
        'reason',
    ];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date:Y-m-d',
        ];
    }

    public function updater(): BelongsTo
    {
        // withTrashed: the name still shows if the admin's account was archived later
        return $this->belongsTo(User::class, 'updated_by')->withTrashed();
    }
}