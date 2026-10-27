<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use App\Http\Requests\Payroll\PayrollTableRequest;
use App\Http\Requests\Payroll\RetirePayrollTableRowRequest;
use App\Models\ContributionTable;
use App\Models\RateTable;
use App\Models\TaxTable;
use App\Services\Payroll\PayrollTableCoverage;
use App\Services\Payroll\PayrollTableService;
use App\Support\Payroll\PayrollTableDefinitions as Tables;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Payroll Tables (step A3). One controller for the five tables and for the two people who see them:
 *   Admin   -> /api/admin/payroll-tables/...    (can change)
 *   Payroll -> /api/payroll/payroll-tables/...  (view only: only the two GET routes exist there)
 * The policies decide who may do what; PayrollTableService keeps approved periods untouched.
 *
 *   GET    payroll-tables/coverage              reminders: no row effective for the coming period
 *   GET    payroll-tables/{table}               rows of one table (?status=active|retired|all&agency=&period_type=&day_type=)
 *   POST   payroll-tables/{table}               add a row
 *   PUT    payroll-tables/{table}/{id}          edit a row
 *   POST   payroll-tables/{table}/{id}/retire   end a row on a date
 *   DELETE payroll-tables/{table}/{id}          remove a row that has not started yet
 */
class PayrollTablesController extends Controller
{
    public function __construct(
        private readonly PayrollTableService $tables,
        private readonly PayrollTableCoverage $coverage,
    ) {
    }

    public function index(Request $request, string $table): JsonResponse
    {
        try {
            if (! Tables::has($table)) {
                return $this->notFound();
            }

            $model = Tables::model($table);

            if ($request->user()?->can('viewAny', $model) !== true) {
                return $this->forbidden();
            }

            $today = Carbon::today()->toDateString();

            return response()->json([
                'status'  => 1,
                'message' => 'Payroll table retrieved successfully.',
                'data'    => [
                    'today'        => $today,
                    'locked_until' => $this->tables->lockedUntil(),
                    'rows'         => $this->tables->list($table, [
                        'agency'      => $request->input('agency'),
                        'period_type' => $request->input('period_type'),
                        'day_type'    => $request->input('day_type'),
                        'component'   => $request->input('component'),
                        'status'      => in_array($request->input('status'), ['active', 'retired', 'all'], true)
                            ? $request->input('status')
                            : 'active',
                    ], $today),
                    'options'      => [
                        'agencies'     => $this->options(ContributionTable::AGENCIES),
                        'period_types' => $this->options(TaxTable::PERIOD_TYPES),
                        'day_types'    => $this->options(RateTable::DAY_TYPES),
                        'components'   => $this->options(RateTable::COMPONENTS),
                    ],
                ],
            ]);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function coverage(Request $request): JsonResponse
    {
        try {
            if ($request->user()?->can('viewAny', ContributionTable::class) !== true) {
                return $this->forbidden();
            }

            return response()->json([
                'status'  => 1,
                'message' => 'Table coverage checked.',
                'data'    => $this->coverage->check(),
            ]);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function store(PayrollTableRequest $request, string $table): JsonResponse
    {
        try {
            $row = $this->tables->create($request, $table, $request->tableData());

            return response()->json([
                'status'  => 1,
                'message' => 'The row was added.',
                'data'    => $this->tables->present($table, $row, Carbon::today()->toDateString()),
            ], 201);
        } catch (DomainException $e) {
            return $this->rejected($e, 'form');
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function update(PayrollTableRequest $request, string $table, int $id): JsonResponse
    {
        try {
            $row = Tables::model($table)::query()->find($id);

            if (! $row) {
                return $this->notFound();
            }

            $row = $this->tables->update($request, $table, $row, $request->tableData());

            return response()->json([
                'status'  => 1,
                'message' => 'The row was updated.',
                'data'    => $this->tables->present($table, $row, Carbon::today()->toDateString()),
            ]);
        } catch (DomainException $e) {
            return $this->rejected($e, 'form');
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function retire(RetirePayrollTableRowRequest $request, string $table, int $id): JsonResponse
    {
        try {
            $row = Tables::model($table)::query()->find($id);

            if (! $row) {
                return $this->notFound();
            }

            $row = $this->tables->retire($request, $table, $row, (string) $request->input('effective_to'));

            return response()->json([
                'status'  => 1,
                'message' => 'The row was retired.',
                'data'    => $this->tables->present($table, $row, Carbon::today()->toDateString()),
            ]);
        } catch (DomainException $e) {
            return $this->rejected($e, 'effective_to');
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function destroy(Request $request, string $table, int $id): JsonResponse
    {
        try {
            if (! Tables::has($table)) {
                return $this->notFound();
            }

            $row = Tables::model($table)::query()->find($id);

            if (! $row) {
                return $this->notFound();
            }

            if ($request->user()?->can('delete', $row) !== true) {
                return $this->forbidden();
            }

            $this->tables->delete($request, $table, $row, Carbon::today()->toDateString());

            return response()->json([
                'status'  => 1,
                'message' => 'The row was removed.',
                'data'    => null,
            ]);
        } catch (DomainException $e) {
            return $this->rejected($e, 'form');
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * @param  array<string, string>  $labels
     * @return array<int, array{value: string, label: string}>
     */
    private function options(array $labels): array
    {
        $options = [];

        foreach ($labels as $value => $label) {
            $options[] = ['value' => (string) $value, 'label' => $label];
        }

        return $options;
    }

    private function rejected(DomainException $e, string $field): JsonResponse
    {
        return response()->json([
            'status'  => 0,
            'message' => $e->getMessage(),
            'errors'  => [$field => [$e->getMessage()]],
        ], 422);
    }

    private function notFound(): JsonResponse
    {
        return response()->json(['status' => 0, 'message' => 'Not found.'], 404);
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