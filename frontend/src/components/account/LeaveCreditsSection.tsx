import { Info } from 'lucide-react';
import type { LeaveCreditSummary } from '../../types/account';

const labels: Record<LeaveCreditSummary['leave_type'], string> = {
  vacation: 'Vacation Leave',
  sick: 'Sick Leave',
  special: 'Special Leave',
  others: 'Others Leave',
};

// 10 -> "10", 0.5 -> "0.5"
const days = (value: number) => String(Number(value.toFixed(2)));

/**
 * Account Settings > Leave Credits (view only).
 * Every employee can see their own leave credits. Nothing here can be edited:
 * HR / admin correct the numbers in the employee profile, and the system adds the new
 * year's credits automatically. Unused credits are not lost: they add up year after year.
 */
export default function LeaveCreditsSection({ credits }: { credits: LeaveCreditSummary[] }) {
  const year = new Date().getFullYear();

  return (
    <div>
      <div className="mb-5">
        <h3 className="font-semibold">Your leave credits (as of {year})</h3>
        <p className="mt-1 text-sm text-gray-500">
          New credits are added automatically every year (Vacation, Sick and Others: 10 days each, Special: 1 day).
          Unused days carry over, so they add up. Approved leave is deducted from them.
        </p>
      </div>

      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        {credits.map((credit) => {
          const percent = credit.total > 0 ? Math.min(100, Math.max(0, (credit.remaining / credit.total) * 100)) : 0;
          return (
            <div key={credit.leave_type} className="rounded-2xl border border-gray-200 bg-gray-50 p-5">
              <p className="text-sm font-medium text-gray-500">{labels[credit.leave_type]}</p>
              <p className="mt-2 text-3xl font-semibold tracking-tight text-gray-900">
                {days(credit.remaining)}
                <span className="ml-1 text-sm font-normal text-gray-500">
                  day{credit.remaining === 1 ? '' : 's'} left
                </span>
              </p>

              <div
                className="mt-3 h-2 overflow-hidden rounded-full bg-gray-200"
                role="progressbar"
                aria-valuemin={0}
                aria-valuemax={credit.total}
                aria-valuenow={credit.remaining}
                aria-label={`${labels[credit.leave_type]} remaining`}
              >
                <div className="h-full rounded-full bg-red-600" style={{ width: `${percent}%` }} />
              </div>

              <dl className="mt-3 flex justify-between text-sm">
                <div>
                  <dt className="text-gray-500">Used so far</dt>
                  <dd className="font-medium text-gray-900">{days(credit.used)}</dd>
                </div>
                <div className="text-right">
                  <dt className="text-gray-500">Earned</dt>
                  <dd className="font-medium text-gray-900">{days(credit.total)}</dd>
                </div>
              </dl>
            </div>
          );
        })}
      </div>

      <p className="mt-5 flex items-start gap-2 rounded-lg bg-gray-50 px-4 py-3 text-sm text-gray-600">
        <Info className="mt-0.5 h-4 w-4 shrink-0 text-gray-400" />
        <span>
          These numbers are view only. If something looks wrong, please ask HR to check your leave credits.
        </span>
      </p>
    </div>
  );
}