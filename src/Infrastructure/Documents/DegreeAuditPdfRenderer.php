<?php

declare(strict_types=1);

namespace Infrastructure\Documents;

use Domain\DegreeAudit\Service\DegreeAuditDocumentRenderer;
use Dompdf\Dompdf;
use Dompdf\Options;

use function dirname;

final readonly class DegreeAuditPdfRenderer implements DegreeAuditDocumentRenderer
{
    public function html(#[\SensitiveParameter] array $document): string
    {
        $escape = static fn(mixed $value): string => htmlspecialchars(
            (string) $value,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8',
        );
        ob_start();
        try {
            require dirname(__DIR__, 3) . '/resources/views/shared/degree-audit-document.phtml';
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    public function pdf(#[\SensitiveParameter] array $document): string
    {
        $options = new Options();
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setIsFontSubsettingEnabled(true);
        $options->setAllowedProtocols([]);
        $options->setChroot(dirname(__DIR__, 3) . '/vendor/dompdf/dompdf/lib/fonts');
        $options->setDefaultFont('DejaVu Sans');
        $pdf = new Dompdf($options);
        $pdf->setPaper('letter');
        $pdf->loadHtml($this->html($document), 'UTF-8');
        $pdf->render();
        return $pdf->output();
    }
}
