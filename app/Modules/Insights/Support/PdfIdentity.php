<?php

namespace App\Modules\Insights\Support;

use Barryvdh\DomPDF\PDF;

/**
 * Document properties of the PDFs we produce: they name the app, not the
 * library that drew them ("dompdf + CPDF" by default). No personal data
 * here: the title comes from the page's <title>.
 */
class PdfIdentity
{
    public static function render(PDF $pdf): PDF
    {
        $pdf->render(); // the properties exist only once the document is drawn
        $canvas = $pdf->getDomPDF()->getCanvas();
        foreach (['Producer', 'Creator', 'Author'] as $field) {
            $canvas->add_info($field, brand_name());
        }

        return $pdf;
    }
}
