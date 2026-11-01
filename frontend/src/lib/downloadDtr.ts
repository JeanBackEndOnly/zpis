import { jsPDF } from 'jspdf';
import autoTable from 'jspdf-autotable';
import type { Dtr } from '../types/attendance';
import { formatMinutes, formatTime } from './attendance';
import { downloadBlob } from './downloadFile';
import { fullName } from './leave';
import { formalName, ORG_ADDRESS, ORG_NAME, periodText, rowRemarks, shortDate } from './printDtr';

// "DTR_Dela_Cruz_Juan_2026-10-01_to_2026-10-31"
function fileBase(dtr: Dtr) {
  const u = dtr.employee.user;
  const name = u ? `${u.last_name}_${u.first_name}` : dtr.employee.employment_id;
  const safe = name.trim().replace(/[^A-Za-z0-9]+/g, '_').replace(/^_|_$/g, '');
  return `DTR_${safe}_${dtr.date_from.slice(0, 10)}_to_${dtr.date_to.slice(0, 10)}`;
}

// Loads the logo as a data URL for the PDF; returns null when it can't be loaded (the PDF is made without it)
async function loadLogo(): Promise<string | null> {
  try {
    const res = await fetch('/logo.jpg');
    if (!res.ok) return null;
    const blob = await res.blob();
    return await new Promise<string>((resolve, reject) => {
      const reader = new FileReader();
      reader.onload = () => resolve(String(reader.result));
      reader.onerror = () => reject(reader.error);
      reader.readAsDataURL(blob);
    });
  } catch {
    return null;
  }
}

/** Downloads the DTR as an A4 PDF that looks like the printed form. */
export async function downloadDtrPdf(dtr: Dtr) {
  const doc = new jsPDF({ unit: 'mm', format: 'a4', orientation: 'portrait' });
  const pageW = doc.internal.pageSize.getWidth();
  const pageH = doc.internal.pageSize.getHeight();
  const margin = 12;
  const t = dtr.totals;
  const unit = dtr.employee.unit_section?.unit_section_name;

  /* ---- Heading ---- */
  const logo = await loadLogo();
  let y = 14;
  if (logo) {
    try {
      doc.addImage(logo, 'JPEG', pageW / 2 - 52, y - 6, 16, 16);
    } catch {
      // a logo that can't be drawn is skipped
    }
  }
  doc.setFont('helvetica', 'bold').setFontSize(13).setTextColor(17);
  doc.text(ORG_NAME.toUpperCase(), pageW / 2, y, { align: 'center' });
  doc.setFont('helvetica', 'normal').setFontSize(9).setTextColor(68);
  doc.text(ORG_ADDRESS, pageW / 2, y + 5, { align: 'center' });

  y += 17;
  doc.setFont('helvetica', 'bold').setFontSize(16).setTextColor(17);
  doc.text('DAILY TIME RECORD', pageW / 2, y, { align: 'center', charSpace: 1 });
  doc.setFontSize(10.5);
  doc.text(periodText(dtr), pageW / 2, y + 6, { align: 'center' });

  /* ---- Employee info ---- */
  y += 15;
  const colW = (pageW - margin * 2 - 8) / 2;
  const info: [string, string][][] = [
    [
      ['Name', formalName(dtr)],
      ['Employee ID', dtr.employee.employment_id],
    ],
    [
      ['Department', `${dtr.employee.department?.department_name ?? '—'}${unit ? ` / ${unit}` : ''}`],
      ['Position', dtr.employee.position?.position_title ?? '—'],
    ],
  ];
  doc.setFontSize(9);
  info.forEach((pair, r) => {
    pair.forEach(([label, value], c) => {
      const x = margin + c * (colW + 8);
      const ly = y + r * 7;
      doc.setFont('helvetica', 'normal').setTextColor(68);
      doc.text(label, x, ly);
      doc.setFont('helvetica', 'bold').setTextColor(17);
      const valueX = x + 24;
      const text = doc.splitTextToSize(value, colW - 24)[0] as string;
      doc.text(text, valueX, ly);
      doc.setDrawColor(17).setLineWidth(0.2).line(valueX, ly + 1.2, x + colW, ly + 1.2);
    });
  });
  y += 12;

  /* ---- Table ---- */
  autoTable(doc, {
    startY: y,
    margin: { left: margin, right: margin, bottom: 14 },
    head: [['Date', 'Day', 'Time in', 'Time out\n(Break)', 'Time in\n(Break)', 'Time out', 'Regular', 'Late', 'Undertime', 'Overtime', 'Remarks']],
    body: dtr.rows.map((row) => [
      shortDate(row.date),
      row.day,
      formatTime(row.time_in),
      formatTime(row.time_out_am),
      formatTime(row.time_in_pm),
      formatTime(row.time_out),
      formatMinutes(row.regular_minutes),
      formatMinutes(row.late_minutes),
      formatMinutes(row.undertime_minutes),
      formatMinutes(row.overtime_minutes),
      rowRemarks(row),
    ]),
    foot: [
      [
        { content: 'TOTAL', colSpan: 6, styles: { halign: 'right' } },
        formatMinutes(t.regular_minutes),
        formatMinutes(t.late_minutes),
        formatMinutes(t.undertime_minutes),
        formatMinutes(t.overtime_minutes),
        '',
      ],
    ],
    showFoot: 'lastPage',
    theme: 'grid',
    styles: { font: 'helvetica', fontSize: 7.5, cellPadding: 0.75, lineColor: [34, 34, 34], lineWidth: 0.15, textColor: 17, halign: 'center' },
    headStyles: { fillColor: [233, 233, 233], textColor: 17, fontStyle: 'bold', fontSize: 7, valign: 'middle' },
    footStyles: { fillColor: [233, 233, 233], textColor: 17, fontStyle: 'bold' },
    columnStyles: { 10: { halign: 'left' } },
    didParseCell: (data) => {
      // shade weekends that have no log
      if (data.section === 'body') {
        const row = dtr.rows[data.row.index];
        if (row && !row.status && (row.day === 'Sat' || row.day === 'Sun')) {
          data.cell.styles.fillColor = [242, 242, 242];
          data.cell.styles.textColor = 102;
        }
      }
    },
  });

  /* ---- Summary, certification, signatures ---- */
  const last = (doc as jsPDF & { lastAutoTable?: { finalY: number } }).lastAutoTable;
  y = (last?.finalY ?? y) + 5;

  // keep the closing block together; move to a new page when it does not fit
  if (y + 52 > pageH - 12) {
    doc.addPage();
    y = 16;
  }

  doc.setFontSize(9).setTextColor(17);
  const summaryRows: [string, string][][] = [
    [
      ['Days present:', String(t.days_present)],
      ['Late:', `${t.late_count}x`],
      ['Undertime:', `${t.undertime_count}x`],
      ['Leave days:', String(t.leave_days)],
    ],
    [
      ['Regular hours:', formatMinutes(t.regular_minutes)],
      ['Overtime (approved):', formatMinutes(t.overtime_minutes)],
      ['Total hours:', formatMinutes(t.total_minutes)],
      ['Break (lunch):', formatMinutes(t.break_minutes)],
    ],
  ];
  summaryRows.forEach((items, rowIndex) => {
    let sx = margin;
    const sy = y + rowIndex * 5;
    items.forEach(([label, value]) => {
      doc.setFont('helvetica', 'bold').text(label, sx, sy);
      const w = doc.getTextWidth(label);
      doc.setFont('helvetica', 'normal').text(value, sx + w + 1.5, sy);
      sx += w + doc.getTextWidth(value) + 10;
    });
  });

  doc.setFontSize(7.5).setTextColor(85);
  const legend = doc.splitTextToSize(
    'Time out (Break) and Time in (Break) are the scans when the employee leaves for and returns from the break. Missing scans are shown as "—". "Edited" means the record was corrected by HR. Regular hours are the time inside the scheduled shift, without the lunch break. Overtime is the approved overtime requests of that day.',
    pageW - margin * 2,
  );
  doc.text(legend, margin, y + 10);

  doc.setFontSize(9).setTextColor(17).setFont('helvetica', 'normal');
  const cert = doc.splitTextToSize(
    'I CERTIFY on my honor that the above is a true and correct report of the hours of work performed, record of which was made daily at the time of arrival at and departure from office.',
    pageW - margin * 2,
  );
  doc.text(cert, margin, y + 20, { lineHeightFactor: 1.5 });

  const sigY = y + 39;
  const sigW = (pageW - margin * 2 - 20) / 2;
  const sigs: [string, string][] = [
    [fullName(dtr.employee.user), 'Employee signature'],
    ['', 'Verified as to the prescribed office hours — Immediate Supervisor / HR'],
  ];
  sigs.forEach(([name, caption], i) => {
    const x = margin + i * (sigW + 20);
    doc.setDrawColor(17).setLineWidth(0.25).line(x, sigY, x + sigW, sigY);
    doc.setFont('helvetica', 'bold').setFontSize(9).setTextColor(17);
    if (name) doc.text(name, x + sigW / 2, sigY + 4.5, { align: 'center' });
    doc.setFont('helvetica', 'normal').setFontSize(7.5).setTextColor(85);
    doc.text(doc.splitTextToSize(caption, sigW), x + sigW / 2, sigY + 9, { align: 'center' });
  });

  /* ---- Page footer ---- */
  const printedOn = new Date().toLocaleString('en-PH', { dateStyle: 'medium', timeStyle: 'short' });
  const pages = doc.getNumberOfPages();
  for (let i = 1; i <= pages; i++) {
    doc.setPage(i);
    doc.setFont('helvetica', 'normal').setFontSize(7.5).setTextColor(119);
    doc.text(`Generated on ${printedOn}`, pageW - margin, pageH - 7, { align: 'right' });
    doc.text(`Page ${i} of ${pages}`, margin, pageH - 7);
  }

  doc.save(`${fileBase(dtr)}.pdf`);
}

const csvCell = (value: string | number) => `"${String(value).replace(/"/g, '""')}"`;

/** Downloads the DTR as a CSV file that opens in Excel. */
export function downloadDtrCsv(dtr: Dtr) {
  const t = dtr.totals;
  const lines: (string | number)[][] = [
    [ORG_NAME],
    ['DAILY TIME RECORD'],
    [periodText(dtr)],
    ['Name', formalName(dtr)],
    ['Employee ID', dtr.employee.employment_id],
    ['Department', dtr.employee.department?.department_name ?? ''],
    ['Unit / Section', dtr.employee.unit_section?.unit_section_name ?? ''],
    ['Position', dtr.employee.position?.position_title ?? ''],
    [],
    ['Date', 'Day', 'Time in', 'Time out (Break)', 'Time in (Break)', 'Time out', 'Regular', 'Late', 'Undertime', 'Overtime (approved)', 'Total', 'Remarks'],
    ...dtr.rows.map((row) => [
      row.date.slice(0, 10),
      row.day,
      formatTime(row.time_in),
      formatTime(row.time_out_am),
      formatTime(row.time_in_pm),
      formatTime(row.time_out),
      formatMinutes(row.regular_minutes),
      formatMinutes(row.late_minutes),
      formatMinutes(row.undertime_minutes),
      formatMinutes(row.overtime_minutes),
      formatMinutes((row.regular_minutes ?? 0) + row.overtime_minutes),
      rowRemarks(row),
    ]),
    [
      'TOTAL',
      '',
      '',
      '',
      '',
      '',
      formatMinutes(t.regular_minutes),
      formatMinutes(t.late_minutes),
      formatMinutes(t.undertime_minutes),
      formatMinutes(t.overtime_minutes),
      formatMinutes(t.total_minutes),
      '',
    ],
    [],
    ['Days present', t.days_present],
    ['Late (count)', t.late_count],
    ['Undertime (count)', t.undertime_count],
    ['Leave days', t.leave_days],
    ['Regular hours', formatMinutes(t.regular_minutes)],
    ['Overtime (approved)', formatMinutes(t.overtime_minutes)],
    ['Total hours', formatMinutes(t.total_minutes)],
    ['Break (lunch)', formatMinutes(t.break_minutes)],
  ];

  // BOM so Excel reads the "—" and accented characters correctly
  const csv = '\uFEFF' + lines.map((line) => line.map(csvCell).join(',')).join('\r\n');
  downloadBlob(new Blob([csv], { type: 'text/csv;charset=utf-8' }), `${fileBase(dtr)}.csv`);
}