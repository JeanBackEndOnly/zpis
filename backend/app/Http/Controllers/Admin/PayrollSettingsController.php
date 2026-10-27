<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Payroll\UpdatePayrollSettingRequest;
use App\Models\PayrollSetting;
use App\Models\User;
use App\Services\Payroll\PayrollSettings;
use App\Support\Payroll\PayrollSettingDefinitions as Definitions;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Payroll Settings (step A1, Admin only).
 *
 *   GET /admin/payroll-settings               every setting: value today, since when, and the next change if one is planned
 *   GET /admin/payroll-settings/{key}/history every value a setting has had
 *   PUT /admin/payroll-settings/{key}         change a setting from an effective date (reason required, audited)
 */
class PayrollSettingsController extends Controller
{
    public function __construct(private readonly PayrollSettings $settings)
    {
    }

    public function index(Request $request): JsonResponse
    {
        try {
            if ($request->user()?->can('viewAny', PayrollSetting::class) !== true) {
                return $this->forbidden();
            }

            $today    = Carbon::today()->toDateString();
            $current  = $this->settings->rowsOn($today);
            $upcoming = $this->settings->upcoming($today);

            $data = [];

            foreach (Definitions::all() as $key => $definition) {
                $row = $current->get($key);
                $next = $upcoming->get($key);

                $data[] = [
                    'key'         => $key,
                    'label'       => $definition['label'],
                    'group'       => $definition['group'],
                    'description' => $definition['description'],
                    'type'        => $definition['type'],
                    'options'     => $this->options($definition),
                    'min'         => $definition['min'] ?? null,
                    'max'         => $definition['max'] ?? null,
                    'unit'        => $definition['unit'] ?? null,
                    'value'       => $row ? Definitions::decode($key, $row->value) : Definitions::default($key),
                    'effective_from' => $row?->effective_from?->toDateString(),
                    'reason'      => $row?->reason,
                    'updated_by'  => $row ? $this->userName($row->updater) : null,
                    'updated_at'  => $row?->updated_at?->toIso8601String(),
                    'upcoming'    => $next ? [
                        'value'          => Definitions::decode($key, $next->value),
                        'effective_from' => $next->effective_from->toDateString(),
                        'reason'         => $next->reason,
                        'updated_by'     => $this->userName($next->updater),
                    ] : null,
                ];
            }

            return response()->json([
                'status'  => 1,
                'message' => 'Payroll settings retrieved successfully.',
                'data'    => [
                    'today'    => $today,
                    'settings' => $data,
                ],
            ]);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function history(Request $request, string $key): JsonResponse
    {
        try {
            if ($request->user()?->can('viewAny', PayrollSetting::class) !== true) {
                return $this->forbidden();
            }

            if (! Definitions::has($key)) {
                return response()->json(['status' => 0, 'message' => 'This is not a payroll setting.'], 404);
            }

            $today = Carbon::today()->toDateString();

            $rows = $this->settings->history($key)->map(fn (PayrollSetting $row) => [
                'id'             => $row->id,
                'value'          => Definitions::decode($key, $row->value),
                'effective_from' => $row->effective_from->toDateString(),
                'is_upcoming'    => $row->effective_from->toDateString() > $today,
                'reason'         => $row->reason,
                'updated_by'     => $this->userName($row->updater),
                'updated_at'     => $row->updated_at?->toIso8601String(),
            ])->values();

            return response()->json([
                'status'  => 1,
                'message' => 'Setting history retrieved successfully.',
                'data'    => $rows,
            ]);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function update(UpdatePayrollSettingRequest $request, string $key): JsonResponse
    {
        try {
            $this->settings->change(
                $request,
                $key,
                $request->input('value'),
                (string) $request->input('effective_from'),
                (string) $request->input('reason'),
            );

            return response()->json([
                'status'  => 1,
                'message' => 'The payroll setting was updated.',
                'data'    => null,
            ]);
        } catch (InvalidArgumentException|DomainException $e) {
            // A rule the request could not see (for example someone saved the same setting a moment ago)
            return response()->json([
                'status'  => 0,
                'message' => $e->getMessage(),
                'errors'  => ['value' => [$e->getMessage()]],
            ], 422);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array<int, array{value: string, label: string}>
     */
    private function options(array $definition): array
    {
        $options = [];

        foreach ($definition['options'] ?? [] as $value => $label) {
            $options[] = ['value' => (string) $value, 'label' => $label];
        }

        return $options;
    }

    private function userName(?User $user): ?string
    {
        if (! $user) {
            return null;
        }

        return implode(' ', array_filter([
            $user->first_name,
            $user->middle_name,
            $user->last_name,
            $user->suffix,
        ]));
    }

    private function forbidden(): JsonResponse
    {
        return response()->json([
            'status'  => 0,
            'message' => 'You are not authorized to perform this action.',
        ], 403);
    }

    private function serverError(\Throwable $e): JsonResponse
    {
        Log::error($e->getMessage(), ['exception' => $e]);

        return response()->json([
            'status'  => 0,
            'message' => 'server error',
        ], 500);
    }
}