<?php

namespace App\Support\Safeguarding;

use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonInterface;

/** Renders a submitted report to PDF bytes, in memory. */
class ConcernReportPdf
{
    public static function render(array $answers, CarbonInterface $submittedAt, ?string $via = null): string
    {
        $timezone = tenant()?->getTimezone() ?? config('church.timezone', 'Europe/London');
        $stamp = $submittedAt->copy()->timezone($timezone)->format('j M Y, H:i');
        $church = ConcernReportAccess::churchName();

        $pdf = Pdf::loadView('pdf.safeguarding-concern-report', [
            'sections' => ConcernReportForm::sections($answers, $stamp, $via),
            'created' => $stamp,
            'church' => $church,
            'branch' => ConcernReportForm::text($answers['church_branch'] ?? null),
        ])->setPaper('A4', 'portrait')->setOption('isFontSubsettingEnabled', true);

        $dompdf = $pdf->getDomPDF();
        $dompdf->render();

        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $footer = $church.' – Safeguarding Concern Report – Strictly Confidential – Page {PAGE_NUM} of {PAGE_COUNT}';
        $canvas->page_text(36, $canvas->get_height() - 28, $footer, $font, 7.5, [0.35, 0.35, 0.35]);

        return $dompdf->output();
    }
}
