<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Payslip {{ $p['employee']['name'] ?? '' }}</title>
    @php
        use App\Support\Payroll\Money;

        $peso = fn ($v) => $v === null || $v === '' ? '-' : 'PHP ' . Money::format($v);
        $day  = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('M j, Y') : '-';

        $e   = $p['employee'] ?? [];
        $per = $p['period'] ?? [];
        $pay = $p['pay'] ?? [];
        $a   = $p['attendance'] ?? [];
        $t   = $p['totals'] ?? [];
        $y   = $p['ytd'] ?? [];

        $dept = collect([$e['department'] ?? null, $e['unit_section'] ?? null])->filter()->implode(' / ');
        $payType = ($pay['salary_type'] ?? null)
            ? $pay['salary_type'] . (! empty($pay['basic_salary']) ? ' (' . $peso($pay['basic_salary']) . ')' : '')
            : '-';
        $rate = ! empty($pay['daily_rate'])
            ? $peso($pay['daily_rate']) . ' / day, ' . $peso($pay['hourly_rate'] ?? null) . ' / hour'
            : '-';
    @endphp
    <style>
        @page { margin: 32px 34px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #111827; }
        .company { font-size: 14px; font-weight: bold; margin: 0; }
        .sub { font-size: 9px; color: #4b5563; margin: 2px 0 12px; }
        .draft { color: #b45309; font-weight: bold; }
        h2 { font-size: 9px; text-transform: uppercase; letter-spacing: .5px; color: #374151;
             border-bottom: 1px solid #9ca3af; padding-bottom: 2px; margin: 12px 0 5px; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; font-weight: bold; color: #4b5563; padding: 3px 4px; border-bottom: 1px solid #d1d5db; }
        td { padding: 3px 4px; border-bottom: 1px solid #f3f4f6; }
        .right { text-align: right; }
        .label { color: #6b7280; width: 22%; }
        .value { width: 28%; }
        tr.total td { font-weight: bold; border-top: 1px solid #111827; border-bottom: none; }
        .net { margin-top: 10px; border: 1px solid #047857; background: #ecfdf5; padding: 7px 9px; }
        .net td { border: none; padding: 0; font-size: 12px; font-weight: bold; color: #065f46; }
        .note { margin-top: 6px; font-size: 8px; color: #92400e; }
        .foot { margin-top: 16px; font-size: 7px; color: #6b7280; }
    </style>
</head>
<body>
    <p class="company">{{ $p['company'] ?? '' }}</p>
    <p class="sub">
        Payslip for {{ $day($per['start'] ?? null) }} to {{ $day($per['end'] ?? null) }}
        @if (! empty($per['pay_date'])) &middot; Pay date {{ $day($per['pay_date']) }} @endif
        @if (! empty($p['draft'])) &middot; <span class="draft">DRAFT</span> @endif
    </p>

    <h2>Employee</h2>
    <table>
        <tr>
            <td class="label">Name</td><td class="value">{{ $e['name'] ?? '-' }}</td>
            <td class="label">Employment ID</td><td class="value">{{ $e['employment_id'] ?? '-' }}</td>
        </tr>
        <tr>
            <td class="label">Department</td><td class="value">{{ $dept !== '' ? $dept : '-' }}</td>
            <td class="label">Position</td><td class="value">{{ $e['position'] ?? '-' }}</td>
        </tr>
        <tr>
            <td class="label">Pay type</td><td class="value">{{ $payType }}</td>
            <td class="label">Rate used</td><td class="value">{{ $rate }}</td>
        </tr>
    </table>

    <h2>Attendance</h2>
    <table>
        <tr>
            <td class="label">Days worked</td><td class="value">{{ $a['days_worked'] ?? 0 }}</td>
            <td class="label">Hours worked</td><td class="value">{{ $a['hours_worked'] ?? 0 }}</td>
        </tr>
        <tr>
            <td class="label">Absences (days)</td><td class="value">{{ $a['absent_days'] ?? 0 }}</td>
            <td class="label">Late (minutes)</td><td class="value">{{ $a['late_minutes'] ?? 0 }}</td>
        </tr>
        <tr>
            <td class="label">Undertime (minutes)</td><td class="value">{{ $a['undertime_minutes'] ?? 0 }}</td>
            <td class="label">Holidays</td><td class="value">{{ $a['holiday_days'] ?? 0 }}</td>
        </tr>
        <tr>
            <td class="label">Paid leave (days)</td><td class="value">{{ $a['paid_leave_days'] ?? 0 }}</td>
            <td class="label">Unpaid leave (days)</td><td class="value">{{ $a['unpaid_leave_days'] ?? 0 }}</td>
        </tr>
        <tr>
            <td class="label">Night hours</td><td class="value">{{ $a['night_hours'] ?? 0 }}</td>
            <td class="label">Overtime hours</td><td class="value">{{ $a['overtime_hours'] ?? 0 }}</td>
        </tr>
    </table>

    <h2>Earnings</h2>
    <table>
        <thead>
            <tr><th>Description</th><th class="right">Qty</th><th class="right">Rate</th><th class="right">Amount</th></tr>
        </thead>
        <tbody>
            @forelse ($p['earnings'] ?? [] as $l)
                <tr>
                    <td>{{ $l['description'] }}</td>
                    <td class="right">{{ $l['quantity'] ?? '' }}</td>
                    <td class="right">{{ isset($l['rate']) ? Money::format($l['rate']) : '' }}</td>
                    <td class="right">{{ Money::format($l['amount']) }}</td>
                </tr>
            @empty
                <tr><td colspan="4">No earnings.</td></tr>
            @endforelse
            <tr class="total"><td colspan="3">Gross pay</td><td class="right">{{ Money::format($t['gross'] ?? 0) }}</td></tr>
        </tbody>
    </table>

    <h2>Deductions</h2>
    <table>
        <thead>
            <tr><th>Description</th><th class="right">Qty</th><th class="right">Rate</th><th class="right">Amount</th></tr>
        </thead>
        <tbody>
            @forelse ($p['deductions'] ?? [] as $l)
                <tr>
                    <td>{{ $l['description'] }}</td>
                    <td class="right">{{ $l['quantity'] ?? '' }}</td>
                    <td class="right">{{ isset($l['rate']) ? Money::format($l['rate']) : '' }}</td>
                    <td class="right">{{ Money::format($l['amount']) }}</td>
                </tr>
            @empty
                <tr><td colspan="4">No deductions.</td></tr>
            @endforelse
            <tr class="total"><td colspan="3">Total deductions</td><td class="right">{{ Money::format($t['total_deductions'] ?? 0) }}</td></tr>
        </tbody>
    </table>

    <div class="net">
        <table>
            <tr><td>NET PAY</td><td class="right">{{ $peso($t['net'] ?? 0) }}</td></tr>
        </table>
    </div>
    @if (! empty($t['carried_over']) && ! Money::isZero($t['carried_over']))
        <p class="note">Deductions of {{ $peso($t['carried_over']) }} did not fit in this pay and are carried over to the next period.</p>
    @endif

    @if (! empty($p['tracking']))
        <h2>Loans and deductions balance</h2>
        <table>
            <thead>
                <tr>
                    <th>Description</th>
                    <th class="right">Balance before</th>
                    <th class="right">Deducted</th>
                    <th class="right">Balance after</th>
                    <th class="right">Installments left</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($p['tracking'] as $r)
                    <tr>
                        <td>{{ $r['description'] }}@if (! empty($r['reference_no'])) ({{ $r['reference_no'] }})@endif</td>
                        <td class="right">{{ Money::format($r['balance_before']) }}</td>
                        <td class="right">{{ Money::format($r['deducted']) }}</td>
                        <td class="right">{{ Money::format($r['balance_after']) }}</td>
                        <td class="right">{{ $r['installments_left'] ?? '-' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>Year to date</h2>
    <table>
        <tr>
            <td class="label">Gross</td><td class="value">{{ $peso($y['gross'] ?? 0) }}</td>
            <td class="label">SSS</td><td class="value">{{ $peso($y['sss'] ?? 0) }}</td>
        </tr>
        <tr>
            <td class="label">PhilHealth</td><td class="value">{{ $peso($y['philhealth'] ?? 0) }}</td>
            <td class="label">Pag-IBIG</td><td class="value">{{ $peso($y['pagibig'] ?? 0) }}</td>
        </tr>
        <tr>
            <td class="label">Tax</td><td class="value">{{ $peso($y['tax'] ?? 0) }}</td>
            <td class="label">Total deductions</td><td class="value">{{ $peso($y['total_deductions'] ?? 0) }}</td>
        </tr>
        <tr>
            <td class="label">Net</td><td class="value">{{ $peso($y['net'] ?? 0) }}</td>
            <td></td><td></td>
        </tr>
    </table>

    <p class="foot">
        This is a computer-generated payslip.
        @if (! empty($p['generated_at'])) Generated {{ \Carbon\Carbon::parse($p['generated_at'])->format('M j, Y g:i A') }}. @endif
    </p>
</body>
</html>