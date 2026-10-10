import { CalendarClock, ChevronLeft, ChevronRight } from 'lucide-react';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { useToast } from '../../hooks/useToast';
import { currentMonth, lastDayOfMonth, monthName, shiftMonth, toIso } from '../../lib/dateRange';
import { getErrorMessage } from '../../lib/getErrorMessage';
import type { ApiResponse } from '../../types/api';
import type { MySchedule as MyScheduleData } from '../../types/hr/schedule';

const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

// "2026-10-01" -> 4 (Thursday), the column the 1st of the month starts in
const weekdayOf = (iso: string) => new Date(`${iso}T00:00:00`).getDay();

export interface MySchedulePageProps {
  service: {
    get: (params: { date_from: string; date_to: string }) => Promise<ApiResponse<MyScheduleData>>;
  };
}

// The logged-in user's own official schedule, shown as a month calendar (used by the admin and HR panels)
export default function MySchedulePage({ service }: MySchedulePageProps) {
  const toast = useToast();
  const [month, setMonth] = useState(currentMonth);
  const [data, setData] = useState<MyScheduleData | null>(null);
  const [loading, setLoading] = useState(true);
  const today = toIso(new Date());

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const res = await service.get({
        date_from: `${month}-01`,
        date_to: `${month}-${String(lastDayOfMonth(month)).padStart(2, '0')}`,
      });
      setData(res.data);
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setLoading(false);
    }
  }, [month, service, toast]);

  useEffect(() => {
    load();
  }, [load]);

  const workingDays = useMemo(() => data?.days.filter((d) => d.shift).length ?? 0, [data]);
  const leadingBlanks = data?.days.length ? weekdayOf(data.days[0].date) : 0;

  // Shifts used this month, for the legend
  const legend = useMemo(() => {
    const map = new Map<number, NonNullable<MyScheduleData['days'][number]['shift']>>();
    data?.days.forEach((d) => {
      if (d.shift) map.set(d.shift.id, d.shift);
    });
    return [...map.values()];
  }, [data]);

  return (
    <div>
      <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-2xl font-semibold tracking-tight">My Schedule</h2>
          <p className="text-sm text-gray-500">
            {data && data.has_profile
              ? `${workingDays} scheduled day${workingDays === 1 ? '' : 's'} in ${monthName(month)}`
              : 'Your official schedule. Only Approved schedules are shown.'}
          </p>
        </div>

        <div className="flex items-center gap-1 rounded-xl border border-gray-200 bg-white px-1 py-1 shadow-sm">
          <button
            type="button"
            aria-label="Previous month"
            onClick={() => setMonth((m) => shiftMonth(m, -1))}
            className="rounded-lg p-2 text-gray-500 transition hover:bg-gray-100"
          >
            <ChevronLeft className="h-4 w-4" />
          </button>
          <span className="min-w-40 text-center text-sm font-medium text-gray-700">{monthName(month)}</span>
          <button
            type="button"
            aria-label="Next month"
            onClick={() => setMonth((m) => shiftMonth(m, 1))}
            className="rounded-lg p-2 text-gray-500 transition hover:bg-gray-100"
          >
            <ChevronRight className="h-4 w-4" />
          </button>
        </div>
      </div>

      {data && !data.has_profile && (
        <div className="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800">
          Your Employment Details are not saved yet, so no schedule can be shown. Open Account Settings and complete
          your Employment Details.
        </div>
      )}

      <div className="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
        {loading ? (
          <p className="px-4 py-12 text-center text-sm text-gray-400">Loading...</p>
        ) : data ? (
          <div className="overflow-x-auto">
            <div className="min-w-[640px]">
              <div className="grid grid-cols-7 border-b border-gray-100 bg-gray-50 text-center text-xs font-medium uppercase tracking-wide text-gray-500">
                {WEEKDAYS.map((day) => (
                  <div key={day} className="px-2 py-2.5">{day}</div>
                ))}
              </div>

              <div className="grid grid-cols-7">
                {Array.from({ length: leadingBlanks }).map((_, i) => (
                  <div key={`blank-${i}`} className="min-h-24 border-b border-r border-gray-100 bg-gray-50/50" />
                ))}

                {data.days.map((day) => {
                  const isToday = day.date === today;
                  return (
                    <div
                      key={day.date}
                      className={`min-h-24 border-b border-r border-gray-100 p-2 ${
                        isToday ? 'bg-red-50' : day.shift ? 'bg-red-50/40' : ''
                      }`}
                    >
                      <p className={`text-xs font-semibold ${isToday ? 'text-red-700' : 'text-gray-500'}`}>
                        {Number(day.date.slice(8, 10))}
                      </p>
                      {day.shift ? (
                        <div className="mt-1.5" title={`${day.shift.schedule_name} · ${day.shift.shift}`}>
                          <p className="text-xs font-bold text-red-700">{day.shift.schedule_name}</p>
                          <p className="text-[11px] leading-tight text-gray-600">{day.shift.time}</p>
                          <p className="text-[11px] text-gray-400">{day.shift.shift}</p>
                        </div>
                      ) : (
                        <p className="mt-1.5 text-xs font-bold text-slate-400">OFF</p>
                      )}
                    </div>
                  );
                })}
              </div>
            </div>
          </div>
        ) : (
          <p className="px-4 py-12 text-center text-sm text-gray-400">Your schedule could not be loaded.</p>
        )}
      </div>

      {legend.length > 0 && (
        <div className="mt-4 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm">
          <p className="mb-2 flex items-center gap-1.5 text-xs font-medium uppercase tracking-wide text-gray-400">
            <CalendarClock className="h-3.5 w-3.5" />
            Shifts this month
          </p>
          <div className="flex flex-wrap gap-x-6 gap-y-1 text-sm text-gray-600">
            {legend.map((shift) => (
              <span key={shift.id}>
                <span className="font-semibold text-red-700">{shift.schedule_name}</span> · {shift.shift} · {shift.time}
              </span>
            ))}
          </div>
        </div>
      )}
    </div>
  );
}