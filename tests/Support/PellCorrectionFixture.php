<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Aid\ValueObject\PellCorrectionReconciliationRules;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Aid\Cod\CodXml;

final class PellCorrectionFixture
{
    public PellReturnCodFixture $return;
    public EntityId $root;

    public function __construct(public bool $web = false, bool $zeroNet = false)
    {
        require_once __DIR__ . '/PellReturnCodFixture.php';
        require_once __DIR__ . '/PellWebCheckpointFixture.php';
        $this->return = new PellReturnCodFixture(reported: !$web, zeroNet: $zeroNet, awaitingCorrection: !$web);
        $this->root = $web ? $this->return->reports->origin : $this->return->initialReport;
    }

    public function bytes(?string $value = '100.00', string $field = 'DisbursementAmount'): string
    {
        $e = $this->return->reports->exchange;
        $bytes = $this->web ? PellWebCheckpointFixture::responseFor($e, $this->root, 20000, 66, 1, 'C')
        : $e->disbursementResponse($this->root, 'C');
        return self::edit($bytes, $value, $field);
    }

    public static function edit(string $bytes, ?string $value, string $field = 'DisbursementAmount'): string
    {
        $doc = CodXml::document($bytes);
        $x = new \DOMXPath($doc);
        $namespace = $doc->documentElement->namespaceURI;
        $x->registerNamespace('c', $namespace);
        $response = $x->query('//c:Disbursement/c:Response')->item(0);
        $edit = $doc->createElementNS($namespace, 'EditProcessResult');
        $response->insertBefore($edit, $x->query('//c:Disbursement/c:Response/c:PreviousSequenceNumber')->item(0));
        // This is a fictional COD correction, never an agency acceptance or a simulation of its eligibility rules.
        $fields = ['ResponseErrorCode' => '201', 'ResponseMessage' => 'FICTIONAL.PRIVATE.UPSTREAM.MESSAGE',
            'ResponseErrorField' => $field];
        if ($value !== null) {
            $fields['ResponseErrorValue'] = $value;
        }
        $fields['ReportedValue'] = '200.00';
        foreach ($fields as $name => $text) {
            $child = $doc->createElementNS($namespace, $name);
            $child->appendChild($doc->createTextNode($text));
            $edit->appendChild($child);
        }
        return $doc->saveXML();
    }

    public function observe(?string $bytes = null): array
    {
        $e = $this->return->reports->exchange;
        $version = $e->f->ledger->load($this->root)['version'];
        $reason = 'Fictional actual corrected response.';
        $review = $e->service->reviewResponse(
            $this->root,
            $version,
            $bytes ?? $this->bytes(),
            ['received_on' => $e->f->sis->clock->now()->format('Y-m-d'),
                'reference' => 'FICTIONAL.ACTUAL.CORRECTION', 'source_qualified' => true, 'qualified' => true],
            $reason,
            web: $this->web
        );
        $e->service->confirm(
            $this->root,
            $version,
            $review['input'],
            $reason,
            new EntityId($review['operation_id']),
            $review['review_token']
        );
        return $review;
    }

    public function input(string $response): array
    {
        $parent = $this->return->reports->posting->p->ledger->load($this->return->reports->posting->award);
        return ['kind' => 'reconcile_correction', 'source_kind' => $this->web ? 'web' : 'school',
            'response_id' => $response, 'previous_id' => null,
            'credit_ids' => array_column($parent['definition']['financial_actions'], 'id'),
            'last_school_sequence' => 1, 'reference' => 'FICTIONAL.CORRECTION.QUALIFICATION',
            ...array_fill_keys(PellCorrectionReconciliationRules::FLAGS, true)];
    }

    public function reconcile(array $input): array
    {
        $e = $this->return->reports->exchange;
        $version = $e->f->ledger->load($this->root)['version'];
        $reason = 'Fictional independently qualified correction and genuine money sources.';
        $review = $e->service->review($this->root, $version, $input, $reason);
        return $e->service->confirm(
            $this->root,
            $version,
            $input,
            $reason,
            new EntityId($review['operation_id']),
            $review['review_token']
        );
    }
}
