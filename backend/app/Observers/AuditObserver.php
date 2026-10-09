<?php

namespace App\Observers;

use App\Models\Announcement;
use App\Models\Department;
use App\Models\Position;
use App\Models\UnitSection;
use App\Models\User;
use App\Support\AuditTrail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Writes an audit_logs row whenever one of the watched records is created, changed,
 * archived or restored by a signed-in user:
 *
 *   accounts           -> users (create, edit, role change, archive, restore)
 *   system_management  -> departments, unit sections, positions
 *   announcements      -> announcements
 *
 * Work done outside a signed-in request (seeders, console) is not logged.
 * Pages that already write their own, richer audit rows (employee profile, account settings,
 * biometrics) are skipped here so nothing is logged twice.
 */
class AuditObserver
{
    private const MODULES = [
        User::class        => 'accounts',
        Department::class  => 'system_management',
        UnitSection::class => 'system_management',
        Position::class    => 'system_management',
        Announcement::class => 'announcements',
    ];

    // Never written to the audit log
    private const HIDDEN = [
        'password', 'remember_token', 'fingerprint_template', 'face_descriptor',
        'created_at', 'updated_at', 'deleted_at',
    ];

    // Route names (also with the "hr." prefix) that log their own entries
    private const SELF_LOGGED_ROUTES = '/(^|\.)(employees|account|biometrics)\./';

    public function created(Model $model): void
    {
        $this->log($model, 'created', null, $this->clean($model->getAttributes()));
    }

    public function updated(Model $model): void
    {
        $new = $this->clean($model->getChanges());

        if ($new === []) {
            return;
        }

        $old = Arr::only($model->getOriginal(), array_keys($new));
        $action = ($model instanceof User && array_key_exists('user_role', $new)) ? 'role_changed' : 'updated';

        $this->log($model, $action, $this->clean($old), $new);
    }

    public function deleted(Model $model): void
    {
        $soft = in_array(SoftDeletes::class, class_uses_recursive($model), true) && ! $model->isForceDeleting();

        $this->log($model, $soft ? 'archived' : 'deleted', $this->clean($model->getOriginal()), null);
    }

    public function restored(Model $model): void
    {
        $this->log($model, 'restored', null, null);
    }

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    private function log(Model $model, string $action, ?array $old, ?array $new): void
    {
        $request = request();

        if (! $request->user()) {
            return;
        }

        $route = (string) $request->route()?->getName();

        if ($route !== '' && preg_match(self::SELF_LOGGED_ROUTES, $route)) {
            return;
        }

        try {
            AuditTrail::record(
                $request,
                self::MODULES[$model::class] ?? 'system',
                $action,
                $model,
                $old,
                $new,
            );
        } catch (\Throwable $e) {
            // A failed audit write must never break the action itself, but it must not be silent either
            Log::error('Audit log write failed: ' . $e->getMessage(), ['exception' => $e]);
        }
    }

    /**
     * Drops secrets and shortens very long text.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function clean(array $values): array
    {
        $values = Arr::except($values, self::HIDDEN);

        return array_map(
            fn ($value) => is_string($value) ? Str::limit($value, 300) : $value,
            $values,
        );
    }
}