import { peso } from '../../lib/payProfile';
import { formatDate } from '../../lib/payrollPeriod';
import type { PayslipContent } from '../../types/payslip';

interface Props {
  payslip: PayslipContent;
}

function Row({ label, value }: { label: string; value: string | number | null | undefined }) {
  return (
    <div className="flex justify-between gap-3 text-sm">
      <dt className="text-gray-500">{label}</dt>
      <dd className="text-right font-medium text-gray-800">{value === null || value === undefined || value === '' ? '—' : value}</dd>
    </div>
  );
}

function Section({ title, children }: { title: string; children: React.ReactNode }) {
  return (
    <section className="mt-5">
      <h4 className="mb-2 border-b border-gray-200 pb-1 text-xs font-semibold uppercase tracking-wide text-gray-500">
        {title}
      </h4>
      {children}
    </section>
  );
}

// The payslip as it was released (the saved copy). Used by every role.
export default function PayslipDocument({ payslip: p }: Props) {
  const a = p.attendance;

  return (
    <div>
      {p.draft && (
        <p className="mb-3 rounded-lg bg-red-50 px-3 py-2 text-center text-sm font-semibold text-red-700">
          DRAFT - not yet released
        </p>
      )}

      <div>
        <p className="text-base font-semibold">{p.company}</p>
        <p className="text-sm text-gray-500">
          Payslip for {formatDate(p.period.start)} to {formatDate(p.period.end)}
          {p.period.pay_date ? ` · Pay date ${formatDate(p.period.pay_date)}` : ''}
        </p>
      </div>

      <Section title="Employee">
        <dl className="grid gap-x-8 gap-y-1 sm:grid-cols-2">
          <Row label="Name" value={p.employee.name} />
          <Row label="Employment ID" value={p.employee.employment_id} />
          <Row
            label="Department"
            value={[p.employee.department, p.employee.unit_section].filter(Boolean).join(' / ') || null}
          />
          <Row label="Position" value={p.employee.position} />
          <Row
            label="Pay type"
            value={p.pay.salary_type ? `${p.pay.salary_type}${p.pay.basic_salary ? ` (${peso(p.pay.basic_salary)})` : ''}` : null}
          />
          <Row
            label="Rate used"
            value={p.pay.daily_rate ? `${peso(p.pay.daily_rate)} / day, ${peso(p.pay.hourly_rate)} / hour` : null}
          />
        </dl>
      </Section>

      <Section title="Attendance">
        <dl className="grid gap-x-8 gap-y-1 sm:grid-cols-2">
          <Row label="Days worked" value={a.days_worked} />
          <Row label="Hours worked" value={a.hours_worked} />
          <Row label="Absences (days)" value={a.absent_days} />
          <Row label="Late (minutes)" value={a.late_minutes} />
          <Row label="Undertime (minutes)" value={a.undertime_minutes} />
          <Row label="Paid leave (days)" value={a.paid_leave_days} />
          <Row label="Unpaid leave (days)" value={a.unpaid_leave_days} />
          <Row label="Holidays" value={a.holiday_days} />
          <Row label="Night hours" value={a.night_hours} />
          <Row label="Overtime hours" value={a.overtime_hours} />
        </dl>
      </Section>

      <Section title="Earnings">
        <table className="w-full text-sm">
          <thead>
            <tr className="text-left text-xs text-gray-500">
              <th className="py-1 font-medium">Description</th>
              <th className="py-1 text-right font-medium">Qty</th>
              <th className="py-1 text-right font-medium">Rate</th>
              <th className="py-1 text-right font-medium">Amount</th>
            </tr>
          </thead>
          <tbody>
            {p.earnings.map((l, i) => (
              <tr key={`${l.code}-${i}`} className="border-t border-gray-100">
                <td className="py-1.5">{l.description}</td>
                <td className="py-1.5 text-right text-gray-500">{l.quantity ?? ''}</td>
                <td className="py-1.5 text-right text-gray-500">{l.rate ? peso(l.rate) : ''}</td>
                <td className="py-1.5 text-right">{peso(l.amount)}</td>
              </tr>
            ))}
            <tr className="border-t border-gray-300 font-semibold">
              <td className="py-1.5" colSpan={3}>
                Gross pay
              </td>
              <td className="py-1.5 text-right">{peso(p.totals.gross)}</td>
            </tr>
          </tbody>
        </table>
      </Section>

      <Section title="Deductions">
        <table className="w-full text-sm">
          <tbody>
            {p.deductions.length === 0 && (
              <tr>
                <td className="py-1.5 text-gray-500" colSpan={2}>
                  No deductions.
                </td>
              </tr>
            )}
            {p.deductions.map((l, i) => (
              <tr key={`${l.code}-${i}`} className="border-t border-gray-100">
                <td className="py-1.5">{l.description}</td>
                <td className="py-1.5 text-right">{peso(l.amount)}</td>
              </tr>
            ))}
            <tr className="border-t border-gray-300 font-semibold">
              <td className="py-1.5">Total deductions</td>
              <td className="py-1.5 text-right">{peso(p.totals.total_deductions)}</td>
            </tr>
          </tbody>
        </table>
      </Section>

      <div className="mt-5 flex items-center justify-between rounded-xl border border-green-200 bg-green-50 px-4 py-3">
        <span className="text-sm font-semibold text-green-800">NET PAY</span>
        <span className="text-xl font-bold text-green-800">{peso(p.totals.net)}</span>
      </div>

      {Number(p.totals.carried_over) > 0 && (
        <p className="mt-2 text-xs text-gray-500">
          {peso(p.totals.carried_over)} of deductions did not fit in this pay and is carried over.
        </p>
      )}

      {p.tracking.length > 0 && (
        <Section title="Loans and deductions with a balance">
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead>
                <tr className="text-left text-xs text-gray-500">
                  <th className="py-1 font-medium">Description</th>
                  <th className="py-1 text-right font-medium">Balance before</th>
                  <th className="py-1 text-right font-medium">Deducted</th>
                  <th className="py-1 text-right font-medium">Balance after</th>
                  <th className="py-1 text-right font-medium">Installments left</th>
                </tr>
              </thead>
              <tbody>
                {p.tracking.map((t, i) => (
                  <tr key={`${t.description}-${i}`} className="border-t border-gray-100">
                    <td className="py-1.5">
                      {t.description}
                      {t.reference_no && <span className="text-gray-400"> ({t.reference_no})</span>}
                    </td>
                    <td className="py-1.5 text-right">{peso(t.balance_before)}</td>
                    <td className="py-1.5 text-right">{peso(t.deducted)}</td>
                    <td className="py-1.5 text-right">{peso(t.balance_after)}</td>
                    <td className="py-1.5 text-right">{t.installments_left ?? '—'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </Section>
      )}

      <Section title="Year to date">
        <dl className="grid gap-x-8 gap-y-1 sm:grid-cols-2">
          <Row label="Gross" value={peso(p.ytd.gross)} />
          <Row label="SSS" value={peso(p.ytd.sss)} />
          <Row label="PhilHealth" value={peso(p.ytd.philhealth)} />
          <Row label="Pag-IBIG" value={peso(p.ytd.pagibig)} />
          <Row label="Tax" value={peso(p.ytd.tax)} />
          <Row label="Total deductions" value={peso(p.ytd.total_deductions)} />
          <Row label="Net" value={peso(p.ytd.net)} />
        </dl>
      </Section>
    </div>
  );
}