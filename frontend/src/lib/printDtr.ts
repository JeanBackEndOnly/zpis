import type { Dtr, DtrRow } from '../types/attendance';
import { attendanceStatusLabels, formatMinutes, formatTime } from './attendance';
import { fullName } from './leave';

// Edit these two lines to change the heading of the printed form
export const ORG_NAME = 'Zamboanga Puericulture Center';
export const ORG_ADDRESS = 'Zamboanga City';

const escapeHtml = (value: string) =>
  value
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');

export const parseDate = (value: string) => new Date(`${value.slice(0, 10)}T00:00:00`);

// "2026-10-01" -> "October 1, 2026"
const longDate = (value: string) =>
  parseDate(value).toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' });

// "2026-10-01" -> "Oct 01"
export const shortDate = (value: string) =>
  parseDate(value).toLocaleDateString('en-US', { month: 'short', day: '2-digit' });

// "2026-10-01" -> "October 2026"
const monthYear = (value: string) =>
  parseDate(value).toLocaleDateString('en-US', { month: 'long', year: 'numeric' });

// "DELA CRUZ, Juan Santos Jr."
export function formalName(dtr: Dtr) {
  const u = dtr.employee.user;
  if (!u) return 'Unknown employee';
  const rest = [u.first_name, u.middle_name, u.suffix].filter(Boolean).join(' ');
  return `${u.last_name.toUpperCase()}, ${rest}`;
}

// The period line: "For the month of October 2026" or "October 1, 2026 – October 15, 2026"
export function periodText(dtr: Dtr) {
  const from = dtr.date_from.slice(0, 10);
  const to = dtr.date_to.slice(0, 10);
  const lastOfMonth = new Date(parseDate(from).getFullYear(), parseDate(from).getMonth() + 1, 0);
  const wholeMonth =
    from.slice(0, 7) === to.slice(0, 7) &&
    from.endsWith('-01') &&
    parseDate(to).getDate() === lastOfMonth.getDate();

  return wholeMonth ? `For the month of ${monthYear(from)}` : `${longDate(from)} – ${longDate(to)}`;
}

// The remarks column text of one DTR row (shared by print, PDF and CSV)
export function rowRemarks(row: DtrRow) {
  let remarks = '';
  if (row.status) remarks = attendanceStatusLabels[row.status];
  else if (row.day === 'Sat') remarks = 'Saturday';
  else if (row.day === 'Sun') remarks = 'Sunday';
  if (row.is_edited) remarks += remarks ? ' (edited)' : 'Edited';
  return remarks;
}

function buildHtml(dtr: Dtr, logoUrl: string) {
  const t = dtr.totals;
  const printedOn = new Date().toLocaleString('en-PH', { dateStyle: 'medium', timeStyle: 'short' });

  const rows = dtr.rows
    .map((row) => {
      const weekend = row.day === 'Sat' || row.day === 'Sun';
      const remarks = rowRemarks(row);

      return `
        <tr class="${weekend && !row.status ? 'off' : ''}">
          <td class="c">${escapeHtml(shortDate(row.date))}</td>
          <td class="c">${escapeHtml(row.day)}</td>
          <td class="c">${escapeHtml(formatTime(row.time_in))}</td>
          <td class="c">${escapeHtml(formatTime(row.time_out_am))}</td>
          <td class="c">${escapeHtml(formatTime(row.time_in_pm))}</td>
          <td class="c">${escapeHtml(formatTime(row.time_out))}</td>
          <td class="c">${escapeHtml(formatMinutes(row.regular_minutes))}</td>
          <td class="c">${escapeHtml(formatMinutes(row.late_minutes))}</td>
          <td class="c">${escapeHtml(formatMinutes(row.undertime_minutes))}</td>
          <td class="c">${escapeHtml(formatMinutes(row.overtime_minutes))}</td>
          <td>${escapeHtml(remarks)}</td>
        </tr>`;
    })
    .join('');

  const unit = dtr.employee.unit_section?.unit_section_name;

  return `<!doctype html>
<html>
<head>
<meta charset="utf-8" />
<title>DTR - ${escapeHtml(fullName(dtr.employee.user))}</title>
<style>
  @page { size: A4 portrait; margin: 10mm 12mm; }
  * { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  body { font-family: Arial, Helvetica, sans-serif; font-size: 10.5px; color: #111; margin: 0; }

  .head { display: flex; align-items: center; justify-content: center; gap: 12px; margin-bottom: 6px; }
  .head img { width: 54px; height: 54px; object-fit: contain; }
  .head .org { text-align: center; line-height: 1.35; }
  .head .org b { font-size: 14px; letter-spacing: .3px; text-transform: uppercase; }
  .head .org span { display: block; color: #444; font-size: 10px; }

  .title { text-align: center; margin: 8px 0 10px; }
  .title h1 { font-size: 17px; letter-spacing: 3px; margin: 0; }
  .title p { margin: 3px 0 0; font-size: 11.5px; font-weight: 600; }

  .info { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
  .info td { border: 0; padding: 2px 0; vertical-align: bottom; }
  .info .lbl { width: 78px; color: #444; }
  .info .val { border-bottom: 1px solid #111; font-weight: 600; padding-left: 4px; }
  .info .gap { width: 18px; }

  table.dtr { width: 100%; border-collapse: collapse; }
  .dtr th, .dtr td { border: 1px solid #222; padding: 2.2px 3px; }
  .dtr td { font-size: 9.5px; }
  .dtr th { background: #e9e9e9; font-size: 8.5px; text-transform: uppercase; letter-spacing: .2px; line-height: 1.25; }
  .dtr th small { display: block; font-size: 7.5px; font-weight: 400; letter-spacing: 0; }
  .dtr td.c { text-align: center; white-space: nowrap; }
  .dtr tr.off td { background: #f2f2f2; color: #666; }
  .dtr tfoot td { background: #e9e9e9; font-weight: 700; }
  .dtr tr { page-break-inside: avoid; }

  .summary { margin-top: 6px; display: flex; flex-wrap: wrap; gap: 3px 22px; font-size: 10px; }
  .summary + .summary { margin-top: 2px; }
  .legend { margin-top: 3px; color: #555; font-size: 9px; }

  .cert { margin-top: 12px; text-align: justify; line-height: 1.5; page-break-inside: avoid; }
  .sign { margin-top: 30px; display: flex; justify-content: space-between; gap: 50px; page-break-inside: avoid; }
  .sign div { flex: 1; text-align: center; }
  .sign .line { border-top: 1px solid #111; padding-top: 3px; font-weight: 600; }
  .sign small { display: block; color: #555; font-weight: 400; font-size: 9px; }
  .foot { margin-top: 14px; color: #777; font-size: 8.5px; text-align: right; }
</style>
</head>
<body>
  <div class="head">
    <img src="${escapeHtml(logoUrl)}" alt="" onerror="this.style.display='none'" />
    <div class="org">
      <b>${escapeHtml(ORG_NAME)}</b>
      <span>${escapeHtml(ORG_ADDRESS)}</span>
    </div>
  </div>

  <div class="title">
    <h1>DAILY TIME RECORD</h1>
    <p>${escapeHtml(periodText(dtr))}</p>
  </div>

  <table class="info">
    <tr>
      <td class="lbl">Name</td>
      <td class="val">${escapeHtml(formalName(dtr))}</td>
      <td class="gap"></td>
      <td class="lbl">Employee ID</td>
      <td class="val">${escapeHtml(dtr.employee.employment_id)}</td>
    </tr>
    <tr>
      <td class="lbl">Department</td>
      <td class="val">${escapeHtml(dtr.employee.department?.department_name ?? '—')}${unit ? ` / ${escapeHtml(unit)}` : ''}</td>
      <td class="gap"></td>
      <td class="lbl">Position</td>
      <td class="val">${escapeHtml(dtr.employee.position?.position_title ?? '—')}</td>
    </tr>
  </table>

  <table class="dtr">
    <thead>
      <tr>
        <th style="width:8.5%">Date</th>
        <th style="width:6%">Day</th>
        <th style="width:9.5%">Time in</th>
        <th style="width:9.5%">Time out<small>(Break)</small></th>
        <th style="width:9.5%">Time in<small>(Break)</small></th>
        <th style="width:9.5%">Time out</th>
        <th style="width:8%">Regular</th>
        <th style="width:6.5%">Late</th>
        <th style="width:8%">Under-time</th>
        <th style="width:8%">Over-time</th>
        <th>Remarks</th>
      </tr>
    </thead>
    <tbody>${rows}</tbody>
    <tfoot>
      <tr>
        <td colspan="6" style="text-align:right">TOTAL</td>
        <td class="c">${escapeHtml(formatMinutes(t.regular_minutes))}</td>
        <td class="c">${escapeHtml(formatMinutes(t.late_minutes))}</td>
        <td class="c">${escapeHtml(formatMinutes(t.undertime_minutes))}</td>
        <td class="c">${escapeHtml(formatMinutes(t.overtime_minutes))}</td>
        <td></td>
      </tr>
    </tfoot>
  </table>

  <div class="summary">
    <span><b>Days present:</b> ${t.days_present}</span>
    <span><b>Late:</b> ${t.late_count}×</span>
    <span><b>Undertime:</b> ${t.undertime_count}×</span>
    <span><b>Leave days:</b> ${t.leave_days}</span>
  </div>
  <div class="summary">
    <span><b>Regular hours:</b> ${escapeHtml(formatMinutes(t.regular_minutes))}</span>
    <span><b>Overtime (approved):</b> ${escapeHtml(formatMinutes(t.overtime_minutes))}</span>
    <span><b>Total hours:</b> ${escapeHtml(formatMinutes(t.total_minutes))}</span>
    <span><b>Break (lunch):</b> ${escapeHtml(formatMinutes(t.break_minutes))}</span>
  </div>
  <div class="legend">Time out (Break) and Time in (Break) are the scans when the employee leaves for and returns from the break. Missing scans are shown as “—”. “Edited” means the record was corrected by HR. Regular hours are the time inside the scheduled shift, without the lunch break. Overtime is the approved overtime requests of that day.</div>

  <p class="cert">
    I CERTIFY on my honor that the above is a true and correct report of the hours of work performed,
    record of which was made daily at the time of arrival at and departure from office.
  </p>

  <div class="sign">
    <div>
      <div class="line">${escapeHtml(fullName(dtr.employee.user))}<small>Employee signature</small></div>
    </div>
    <div>
      <div class="line">&nbsp;<small>Verified as to the prescribed office hours — Immediate Supervisor / HR</small></div>
    </div>
  </div>

  <div class="foot">Printed on ${escapeHtml(printedOn)}</div>
</body>
</html>`;
}

// Prints the DTR through a hidden iframe (no popup that a browser could block)
export function printDtr(dtr: Dtr) {
  const frame = document.createElement('iframe');
  frame.style.position = 'fixed';
  frame.style.right = '0';
  frame.style.bottom = '0';
  frame.style.width = '0';
  frame.style.height = '0';
  frame.style.border = '0';
  // Absolute URL: the iframe has no page address of its own to resolve "/logo.jpg" from
  frame.srcdoc = buildHtml(dtr, `${window.location.origin}/logo.jpg`);

  frame.onload = () => {
    const win = frame.contentWindow;
    if (!win) return;
    win.focus();
    win.print();
    // Remove the iframe once the print dialog is closed (fallback: after 1 minute)
    win.onafterprint = () => frame.remove();
    setTimeout(() => frame.remove(), 60_000);
  };

  document.body.appendChild(frame);
}