<?php

namespace App\Services\Payroll;

use Dompdf\Dompdf;
use Dompdf\Options;

/** Payroll step P7: draws the payslip PDF from the saved copy (payslips.data). */
class PayslipPdf
{
    /** @param array<string, mixed> $data */
    public function render(array $data): string
    {
        $html = view('payroll.payslip', ['p' => $data])->render();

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
        $pdf->setPaper('A4', 'portrait');
        $pdf->render();

        return $pdf->output();
    }
}