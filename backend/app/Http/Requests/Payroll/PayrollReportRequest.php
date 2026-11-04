<?php

namespace App\Http\Requests\Payroll;

use App\Models\PayrollPeriod;
use App\Services\Payroll\PayrollReportExporter;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * GET /payroll/reports/{report}          the report on screen   (Payroll)
 * GET /payroll/reports/{report}/export   the same report as a file (format = pdf, xlsx or csv)
 * GET /admin/reports/{report}            read-only copy for Admin (A7)
 * GET /admin/reports/{report}/export     the same, every export is logged
 *
 * Reports only read periods that are Approved, Released or Closed. Every report needs a period,
 * except the payroll history, which needs an employee instead.
 */
class PayrollReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewReports', PayrollPeriod::class) === true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $history = $this->route('report') === 'history';

        return [
            'period_id'       => [
                $history ? 'nullable' : 'required',
                'integer',
                Rule::exists('payroll_periods', 'id')->whereIn('status', PayrollPeriod::LOCKED_STATUSES),
            ],
            'employee_id'     => [$history ? 'required' : 'nullable', 'integer', 'exists:employee_information,id'],
            'department_id'   => ['nullable', 'integer', 'exists:departments,id'],
            'unit_section_id' => ['nullable', 'integer', 'exists:unit_section,id'],
            'group_by'        => ['nullable', Rule::in(['employee', 'department', 'unit_section'])],
            'agency'          => ['nullable', Rule::in(['sss', 'philhealth', 'pagibig', 'tax'])],
            'payment_method'  => ['nullable', Rule::in(['cash', 'bank'])],
            'year'            => ['nullable', 'integer', 'between:2000,2100'],
            'format'          => [
                $this->routeIs('payroll.reports.export', 'admin.reports.export') ? 'required' : 'nullable',
                Rule::in(array_keys(PayrollReportExporter::FORMATS)),
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'period_id.required' => 'Pick a payroll period.',
            'period_id.exists'   => 'Pick a period that is approved or released.',
            'employee_id.required' => 'Pick an employee.',
            'format.in'          => 'The file format must be pdf, xlsx or csv.',
        ];
    }

    /**
     * The filters the report reads (no "format").
     *
     * @return array<string, mixed>
     */
    public function filters(): array
    {
        return array_filter(
            collect($this->validated())->except('format')->all(),
            fn ($v) => $v !== null && $v !== ''
        );
    }
}