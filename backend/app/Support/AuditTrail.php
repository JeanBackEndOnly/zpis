<?php

namespace App\Support;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * One place to write audit_logs rows (who, what, old value, new value, when, reason).
 * Admin actions on other people's records are flagged as overrides.
 */
class AuditTrail
{
    public static function record(
        Request $request,
        string $module,
        string $action,
        Model $auditable,
        ?array $old = null,
        ?array $new = null,
        ?string $reason = null,
        bool $override = false,
    ): void {
        $actor = $request->user();

        AuditLog::create([
            'user_id'        => $actor?->id,
            'user_role'      => $actor?->user_role,
            'action'         => $action,
            'module'         => $module,
            'auditable_type' => $auditable::class,
            'auditable_id'   => $auditable->getKey(),
            // X3: bank account and government ID numbers never reach the log, whatever the module
            'old_values'     => SensitiveData::redact($old) ?: null,
            'new_values'     => SensitiveData::redact($new) ?: null,
            'reason'         => $reason,
            'is_override'    => $override,
            'ip_address'     => $request->ip(),
        ]);
    }
}