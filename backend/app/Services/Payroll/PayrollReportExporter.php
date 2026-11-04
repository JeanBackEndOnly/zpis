<?php

namespace App\Services\Payroll;

use App\Support\Payroll\Money;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Str;

/**
 * Payroll step P10: turns a report (see PayrollReportService) into a PDF, an Excel file or a CSV file.
 *
 *  - CSV  : plain values (no thousands separators) so it can be imported; text that could be read as a
 *           formula is defused. A BOM is added so Excel opens the peso signs and accents correctly.
 *  - XLSX : a real .xlsx written here with no extra package (a stored ZIP of the few XML parts it needs).
 *           Money is a number with a 2-decimal format, so totals and filters work in Excel.
 *  - PDF  : landscape A4 drawn with Dompdf from resources/views/payroll/report.blade.php.
 */
class PayrollReportExporter
{
    public const FORMATS = [
        'pdf'  => 'application/pdf',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'csv'  => 'text/csv; charset=UTF-8',
    ];

    /** @param array<string, mixed> $report */
    public function make(array $report, string $format, string $generatedBy): string
    {
        return match ($format) {
            'pdf'   => $this->pdf($report, $generatedBy),
            'xlsx'  => $this->xlsx($report),
            'csv'   => $this->csv($report),
            default => throw new \InvalidArgumentException("\"{$format}\" is not a report format."),
        };
    }

    /*
    |--------------------------------------------------------------------------
    | CSV
    |--------------------------------------------------------------------------
    */

    /** @param array<string, mixed> $report */
    public function csv(array $report): string
    {
        $columns = $report['columns'];
        $handle  = fopen('php://temp', 'r+');

        fputcsv($handle, array_column($columns, 'label'), ',', '"', '');

        foreach ($report['rows'] as $row) {
            fputcsv($handle, array_map(
                fn (array $c) => $c['type'] === 'text' ? $this->defuse($row[$c['key']] ?? null) : (string) ($row[$c['key']] ?? ''),
                $columns
            ), ',', '"', '');
        }

        if (! empty($report['totals'])) {
            $line = [];

            foreach ($columns as $i => $c) {
                $line[] = $i === 0 ? 'Total' : (string) ($report['totals'][$c['key']] ?? '');
            }

            fputcsv($handle, $line, ',', '"', '');
        }

        rewind($handle);

        return "\xEF\xBB\xBF" . stream_get_contents($handle);
    }

    /** A text cell that starts with = + - @ is read as a formula by Excel: put an apostrophe in front. */
    private function defuse(mixed $value): string
    {
        $text = (string) ($value ?? '');

        return $text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $text : $text;
    }

    /*
    |--------------------------------------------------------------------------
    | PDF
    |--------------------------------------------------------------------------
    */

    /** @param array<string, mixed> $report */
    public function pdf(array $report, string $generatedBy): string
    {
        $html = view('payroll.report', [
            'company'     => PayslipBuilder::COMPANY,
            'title'       => $report['title'],
            'subtitle'    => $report['subtitle'],
            'table'       => $this->table($report),
            'summary'     => $report['summary'] ?? null,
            'reconcile'   => $report['reconciliation'] ?? null,
            'generatedBy' => $generatedBy,
            'generatedAt' => now()->format('M j, Y g:i A'),
        ])->render();

        $work = storage_path('app/dompdf');

        if (! is_dir($work)) {
            mkdir($work, 0775, true);
        }

        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);
        $options->set('fontDir', $work);
        $options->set('fontCache', $work);
        $options->set('tempDir', $work);

        $pdf = new Dompdf($options);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4', 'landscape');
        $pdf->render();

        return $pdf->output();
    }

    /**
     * The report as text for a printed table.
     *
     * @param  array<string, mixed>  $report
     * @return array{head: array<int, string>, align: array<int, string>, rows: array<int, array<int, string>>, totals: array<int, string>|null}
     */
    public function table(array $report): array
    {
        $columns = $report['columns'];

        $text = function (array $c, mixed $v): string {
            if ($v === null || $v === '') {
                return '';
            }

            return match ($c['type']) {
                'money'            => Money::format($v),
                'hours', 'decimal' => number_format((float) $v, 2),
                'number'           => (string) (int) $v,
                default            => (string) $v,
            };
        };

        $rows = array_map(
            fn (array $row) => array_map(fn (array $c) => $text($c, $row[$c['key']] ?? null), $columns),
            $report['rows']
        );

        $totals = null;

        if (! empty($report['totals'])) {
            $totals = [];

            foreach ($columns as $i => $c) {
                $totals[] = $i === 0 ? 'Total' : $text($c, $report['totals'][$c['key']] ?? null);
            }
        }

        return [
            'head'   => array_column($columns, 'label'),
            'align'  => array_map(fn (array $c) => $c['type'] === 'text' ? 'left' : 'right', $columns),
            'rows'   => $rows,
            'totals' => $totals,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | XLSX
    |--------------------------------------------------------------------------
    */

    // Cell styles written in styles.xml: 0 plain, 1 bold, 2 header, 3 money, 4 money bold, 5 two decimals
    private const S_PLAIN = 0;
    private const S_BOLD = 1;
    private const S_HEADER = 2;
    private const S_MONEY = 3;
    private const S_MONEY_BOLD = 4;
    private const S_DECIMAL = 5;

    /** @param array<string, mixed> $report */
    public function xlsx(array $report): string
    {
        $columns = $report['columns'];
        $sheet   = '';
        $r       = 0;

        // $cells: list of [value, style, isNumber]
        $push = function (array $cells) use (&$sheet, &$r): void {
            $r++;
            $sheet .= '<row r="' . $r . '">';

            foreach ($cells as $i => [$value, $style, $isNumber]) {
                if ($value === null || $value === '') {
                    continue;
                }

                $ref = $this->columnName($i) . $r;

                $sheet .= $isNumber && is_numeric($value)
                    ? '<c r="' . $ref . '" s="' . $style . '"><v>' . $value . '</v></c>'
                    : '<c r="' . $ref . '" t="inlineStr" s="' . $style . '"><is><t xml:space="preserve">' . $this->xml((string) $value) . '</t></is></c>';
            }

            $sheet .= '</row>';
        };

        $push([[$report['title'], self::S_BOLD, false]]);
        $push([[$report['subtitle'], self::S_PLAIN, false]]);
        $push([]);
        $push(array_map(fn (array $c) => [$c['label'], self::S_HEADER, false], $columns));

        foreach ($report['rows'] as $row) {
            $push(array_map(fn (array $c) => [
                $row[$c['key']] ?? null,
                match ($c['type']) {
                    'money'            => self::S_MONEY,
                    'hours', 'decimal' => self::S_DECIMAL,
                    default            => self::S_PLAIN,
                },
                $c['type'] !== 'text',
            ], $columns));
        }

        if (! empty($report['totals'])) {
            $push(array_map(fn (array $c, int $i) => $i === 0
                ? ['Total', self::S_BOLD, false]
                : [
                    $report['totals'][$c['key']] ?? null,
                    match ($c['type']) {
                        'money'            => self::S_MONEY_BOLD,
                        'hours', 'decimal' => self::S_DECIMAL,
                        default            => self::S_BOLD,
                    },
                    true,
                ], $columns, array_keys($columns)));
        }

        foreach ($report['summary'] ?? [] as $s) {
            $push([]);
            $push([
                [$s['label'], self::S_BOLD, false],
                [$s['count'], self::S_PLAIN, true],
                [$s['amount'], self::S_MONEY, true],
            ]);
        }

        if (! empty($report['reconciliation'])) {
            $rc = $report['reconciliation'];

            $push([]);
            $push([[
                'Reconciliation: payslip totals ' . ($rc['matches'] ? 'equal the register totals.' : 'do NOT equal the register totals.')
                    . ($rc['missing_payslips'] > 0 ? ' ' . $rc['missing_payslips'] . ' employee(s) have no payslip yet.' : ''),
                self::S_BOLD,
                false,
            ]]);
        }

        $widths = '';

        foreach ($columns as $i => $c) {
            $width = $c['type'] === 'text' ? max(14, min(34, mb_strlen($c['label']) + 10)) : max(13, mb_strlen($c['label']) + 4);
            $widths .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $width . '" customWidth="1"/>';
        }

        $ns   = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $rels = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';

        $name = Str::limit(trim((string) preg_replace('/[\[\]:*?\/\\\\]/', '', $report['title'])), 31, '');

        return $this->zip([
            '[Content_Types].xml'        => $head . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
                . '</Types>',
            '_rels/.rels'                => $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="' . $rels . '/officeDocument" Target="xl/workbook.xml"/>'
                . '</Relationships>',
            'xl/workbook.xml'            => $head . '<workbook xmlns="' . $ns . '" xmlns:r="' . $rels . '"><sheets>'
                . '<sheet name="' . $this->xml($name !== '' ? $name : 'Report') . '" sheetId="1" r:id="rId1"/>'
                . '</sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="' . $rels . '/worksheet" Target="worksheets/sheet1.xml"/>'
                . '<Relationship Id="rId2" Type="' . $rels . '/styles" Target="styles.xml"/>'
                . '</Relationships>',
            'xl/styles.xml'              => $head . '<styleSheet xmlns="' . $ns . '">'
                . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
                . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
                . '<fill><patternFill patternType="solid"><fgColor rgb="FFE5E7EB"/><bgColor indexed="64"/></patternFill></fill></fills>'
                . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
                . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
                . '<cellXfs count="6">'
                . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
                . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
                . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
                . '<xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
                . '<xf numFmtId="4" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyNumberFormat="1"/>'
                . '<xf numFmtId="2" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
                . '</cellXfs>'
                . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
                . '</styleSheet>',
            'xl/worksheets/sheet1.xml'   => $head . '<worksheet xmlns="' . $ns . '"><cols>' . $widths . '</cols><sheetData>' . $sheet . '</sheetData></worksheet>',
        ]);
    }

    /** 0 -> A, 25 -> Z, 26 -> AA */
    private function columnName(int $index): string
    {
        $name = '';

        for ($n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $name = chr(65 + (($n - 1) % 26)) . $name;
        }

        return $name;
    }

    /** Text safe to put inside XML (control characters that XML forbids are dropped). */
    private function xml(string $text): string
    {
        $text = (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $text);

        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /**
     * A ZIP file with every part stored as it is (no compression), so no PHP extension is needed.
     *
     * @param  array<string, string>  $files  name => content
     */
    private function zip(array $files): string
    {
        $data    = '';
        $central = '';
        $offset  = 0;
        $count   = 0;
        $date    = 33; // 1980-01-01, the earliest date a ZIP can hold

        foreach ($files as $name => $content) {
            $crc  = crc32($content);
            $size = strlen($content);
            $len  = strlen($name);

            $local = pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, 0, 0, $date, $crc, $size, $size, $len, 0) . $name;

            $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0x0800, 0, 0, $date, $crc, $size, $size, $len, 0, 0, 0, 0, 0, $offset) . $name;

            $data   .= $local . $content;
            $offset += strlen($local) + $size;
            $count++;
        }

        return $data . $central . pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, strlen($central), $offset, 0);
    }
}