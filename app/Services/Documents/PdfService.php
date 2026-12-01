<?php

namespace App\Services\Documents;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Response;

/**
 * Reusable PDF rendering service backed by dompdf/dompdf.
 *
 * Security & Unicode guarantees:
 * - Remote assets disabled (`isRemoteEnabled = false`), chroot restricted to base_path().
 * - No arbitrary filesystem paths accepted; callers pass sanitized HTML strings only.
 * - Uses DejaVu Sans default font for full Vietnamese Unicode rendering.
 */
class PdfService
{
    public function render(string $html, string $paper = 'A4', string $orientation = 'portrait'): string
    {
        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('chroot', base_path());

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper($paper, $orientation);
        $dompdf->render();

        return (string) $dompdf->output();
    }

    public function download(
        string $html,
        string $filename,
        string $paper = 'A4',
        string $orientation = 'portrait',
    ): Response {
        $safeFilename = preg_replace('/[^A-Za-z0-9._-]/', '-', basename($filename)) ?: 'document.pdf';
        if (! str_ends_with(strtolower($safeFilename), '.pdf')) {
            $safeFilename .= '.pdf';
        }

        return response($this->render($html, $paper, $orientation), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$safeFilename.'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
