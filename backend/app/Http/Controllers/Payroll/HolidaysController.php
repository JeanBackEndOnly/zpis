<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use App\Http\Requests\Payroll\CopyHolidaysRequest;
use App\Http\Requests\Payroll\StoreHolidayRequest;
use App\Http\Requests\Payroll\UpdateHolidayRequest;
use App\Models\Department;
use App\Models\Holiday;
use App\Services\Payroll\HolidayCalendar;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Holiday calendar (step A2). One controller for both people who maintain it:
 *   Admin   -> /api/admin/holidays/...
 *   Payroll -> /api/payroll/holidays/...
 * HolidayPolicy decides who may do what; the HolidayCalendar service keeps approved periods untouched.
 *
 *   GET    holidays?year=&type=&department_id=   the list of one year (+ years, departments and types for the filters)
 *   POST   holidays                              add a holiday
 *   PUT    holidays/{holiday}                    edit a holiday
 *   DELETE holidays/{holiday}                    remove a holiday
 *   POST   holidays/copy                         copy one year's list into another year
 */
class HolidaysController extends Controller
{
    public function __construct(private readonly HolidayCalendar $calendar)
    {
    }

    public function index(Request $request): JsonResponse
    {
        try {
            if ($request->user()?->can('viewAny', Holiday::class) !== true) {
                return $this->forbidden();
            }

            $year = $request->integer('year', (int) Carbon::today()->format('Y'));

            $holidays = Holiday::query()
                ->with('department:id,department_name')
                ->inYear($year)
                ->when($request->filled('type'), fn ($q) => $q->where('type', $request->input('type')))
                ->when($request->filled('department_id'), function ($q) use ($request) {
                    // The holidays that count for that department: the ones for everyone and its own
                    $q->forDepartment($request->integer('department_id'));
                })
                ->orderBy('holiday_date')
                ->orderBy('name')
                ->get()
                ->map(fn (Holiday $h) => $this->row($h))
                ->values();

            $thisYear = (int) Carbon::today()->format('Y');

            // Years that have holidays, plus last, this and next year so a new year can be started
            $years = Holiday::query()->distinct()->pluck('year')
                ->merge([$thisYear - 1, $thisYear, $thisYear + 1, $year])
                ->map(fn ($y) => (int) $y)
                ->unique()
                ->sortDesc()
                ->values();

            return response()->json([
                'status'  => 1,
                'message' => 'Holidays retrieved successfully.',
                'data'    => [
                    'year'        => $year,
                    'holidays'    => $holidays,
                    'years'       => $years,
                    'departments' => Department::query()->orderBy('department_name')->get(['id', 'department_name']),
                    'types'       => collect(Holiday::TYPE_LABELS)
                        ->map(fn ($label, $value) => ['value' => $value, 'label' => $label])
                        ->values(),
                ],
            ]);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function store(StoreHolidayRequest $request): JsonResponse
    {
        try {
            $holiday = $this->calendar->create($request, $request->holidayData());

            return response()->json([
                'status'  => 1,
                'message' => 'The holiday was added.',
                'data'    => $this->row($holiday),
            ], 201);
        } catch (DomainException $e) {
            return $this->rejected($e);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function update(UpdateHolidayRequest $request, Holiday $holiday): JsonResponse
    {
        try {
            $holiday = $this->calendar->update($request, $holiday, $request->holidayData());

            return response()->json([
                'status'  => 1,
                'message' => 'The holiday was updated.',
                'data'    => $this->row($holiday),
            ]);
        } catch (DomainException $e) {
            return $this->rejected($e);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function destroy(Request $request, Holiday $holiday): JsonResponse
    {
        try {
            if ($request->user()?->can('delete', $holiday) !== true) {
                return $this->forbidden();
            }

            $this->calendar->delete($request, $holiday);

            return response()->json([
                'status'  => 1,
                'message' => 'The holiday was removed.',
                'data'    => null,
            ]);
        } catch (DomainException $e) {
            return $this->rejected($e);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function copy(CopyHolidaysRequest $request): JsonResponse
    {
        try {
            $from = $request->integer('from_year');
            $to   = $request->integer('to_year');

            if (! Holiday::query()->inYear($from)->exists()) {
                return response()->json([
                    'status'  => 0,
                    'message' => "There are no holidays in {$from} to copy.",
                    'errors'  => ['from_year' => ["There are no holidays in {$from} to copy."]],
                ], 422);
            }

            $result = $this->calendar->copyYear($request, $from, $to);

            $message = $result['created'] . ' holiday' . ($result['created'] === 1 ? '' : 's') . " copied to {$to}";
            $message .= $result['skipped'] > 0 ? ', ' . $result['skipped'] . ' skipped (already there or not allowed).' : '.';

            return response()->json([
                'status'  => 1,
                'message' => $message,
                'data'    => $result,
            ]);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /** @return array<string, mixed> */
    private function row(Holiday $holiday): array
    {
        $holiday->loadMissing('department:id,department_name');

        return [
            'id'              => $holiday->id,
            'holiday_date'    => $holiday->holiday_date->toDateString(),
            'name'            => $holiday->name,
            'type'            => $holiday->type,
            'type_label'      => $holiday->typeLabel(),
            'year'            => $holiday->year,
            'scope'           => $holiday->scope,
            'department_id'   => $holiday->department_id,
            'department_name' => $holiday->department?->department_name,
        ];
    }

    private function rejected(DomainException $e): JsonResponse
    {
        return response()->json([
            'status'  => 0,
            'message' => $e->getMessage(),
            'errors'  => ['holiday_date' => [$e->getMessage()]],
        ], 422);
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