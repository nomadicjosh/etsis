<?php

declare(strict_types=1);

namespace Infrastructure\Documents;

use Domain\EnrollmentAgreement\Service\AgreementRenderer;
use Dompdf\Dompdf;
use Dompdf\Options;

use function Codefy\Framework\Helpers\trans;

final class EnrollmentAgreementRenderer implements AgreementRenderer
{
    public function html(string $id, #[\SensitiveParameter] array $agreement): string
    {
        $e = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $d = $agreement['template']['definition'];
        $html = '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>' . $e($d['title'])
        . '</title><style>body{font-family:DejaVu Sans,sans-serif;font-size:12pt;line-height:1.6;'
        . 'color:#142838;margin:24px;overflow-wrap:anywhere}pre,p{white-space:pre-wrap}'
        . 'h1{font-size:20pt}dt{font-weight:bold}dd{margin:0 0 12px}@page{margin:30px}</style></head><body><main>'
        . '<h1>' . $e($d['title']) . '</h1><dl><dt>' . $e(trans('Student')) . '</dt><dd>'
        . $e($agreement['recipient']) . '</dd><dt>' . $e(trans('Term')) . '</dt><dd>'
        . $e($agreement['term_label']) . '</dd><dt>' . $e(trans('Agreement reference')) . '</dt><dd>'
        . $e($id) . '</dd><dt>' . $e(trans('Published terms version')) . '</dt><dd>'
        . $e((string) $agreement['template']['version']) . '</dd>'
        . ($agreement['deadline'] === null ? '' : '<dt>' . $e(trans('Signing deadline')) . '</dt><dd>'
            . $e($agreement['deadline']) . '</dd>')
        . '</dl><section><h2>' . $e(trans('Agreement terms')) . '</h2><p>'
        . $e($d['body']) . '</p></section><section><h2>' . $e(trans('Electronic records and signature consent'))
        . '</h2><p>' . $e($d['consent']) . '</p><p>' . $e($d['paper_instructions']) . '</p></section>';
        $s = $agreement['signature'];
        $html .= '<section><h2>' . $e(trans('Electronic signature')) . '</h2>';
        if ($s === null) {
            $html .= '<p>' . $e(trans('This copy has not been signed.')) . '</p>';
        } else {
            $html .= '<p>' . $e($s['name']) . '</p><p>' . $e($s['recorded_at']) . '</p><p>'
            . $e(trans('The signed-in owner consented to electronic records, confirmed access to a retainable copy, '
                    . 'and intended this typed name to sign these exact terms.')) . '</p>';
        }
        return $html . '</section></main></body></html>';
    }

    public function pdf(#[\SensitiveParameter] string $html): string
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
        $pdf->setPaper('A4');
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->render();
        return $pdf->output();
    }
}
