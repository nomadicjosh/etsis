<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Aid\ValueObject\PellOriginationRejectionRules;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Aid\Cod\CodSchemaCatalog;
use Infrastructure\Aid\Cod\CodXml;

final class PellOriginationRejectionFixture
{
    public FederalExchangeFixture $exchange;
    public EntityId $file;

    public function __construct(string $level = 'pell_award', bool $priorRelease = false)
    {
        require_once __DIR__ . '/FederalExchangeFixture.php';
        $this->exchange = new FederalExchangeFixture();
        $this->file = new EntityId($this->exchange->prepare()['id']);
        $this->exchange->action($this->file, 1, ['kind' => 'handoff', 'qualified' => true]);
        if ($priorRelease) {
            $this->exchange->action($this->file, 2, $this->exchange->release());
        }
        $this->exchange->action(
            $this->file,
            $priorRelease ? 3 : 2,
            ['kind' => 'transfer', 'occurred_on' => '2026-12-21',
            'reference' => 'FICTIONAL.ORIGINAL.SAIG.TRANSFER',
            'qualified' => true]
        );
        $this->respond($this->rejection($level));
    }

    public function rejection(string $level): string
    {
        $doc = CodXml::document($this->exchange->response($this->file));
        $x = new \DOMXPath($doc);
        $x->registerNamespace('c', CodSchemaCatalog::XML_NAMESPACE);
        $levels = ['reporting_school' => 'ReportingSchool', 'attended_school' => 'AttendedSchool',
            'student' => 'Student', 'pell_award' => 'Pell'];
        if (in_array($level, ['document', 'duplicate'], true)) {
            $x->query('//c:ReportingSchool')->item(0)->remove();
            $x->query('/c:CommonRecord/c:Response/c:DocumentStatusCode')->item(0)->textContent = 'R';
        } else {
            $name = $levels[$level];
            $x->query('//c:' . $name . '/c:Response/c:ResponseCode')->item(0)->textContent = 'R';
            $next = array_search($level, array_keys($levels), true) + 1;
            if ($next < count($levels)) {
                $x->query('//c:' . array_values($levels)[$next])->item(0)->remove();
            }
        }
        if ($level === 'duplicate') {
            $response = $x->query('/c:CommonRecord/c:Response')->item(0);
            $edit = $doc->createElementNS(CodSchemaCatalog::XML_NAMESPACE, 'EditProcessResult');
            foreach (
                ['ResponseErrorCode' => '003', 'ResponseMessage' => 'FICTIONAL.PRIVATE.DUPLICATE.DOCUMENT',
                'ResponseErrorField' => '01'] as $name => $value
            ) {
                $child = $doc->createElementNS(CodSchemaCatalog::XML_NAMESPACE, $name);
                $child->appendChild($doc->createTextNode($value));
                $edit->appendChild($child);
            }
            $response->appendChild($edit);
        }
        return $doc->saveXML();
    }

    public function respond(string $bytes): void
    {
        $e = $this->exchange;
        $version = $e->f->ledger->load($this->file)['version'];
        $r = $e->service->reviewResponse(
            $this->file,
            $version,
            $bytes,
            ['received_on' => '2026-12-21', 'reference' => 'FICTIONAL.ACTUAL.REJECTION',
            'source_qualified' => true,
            'qualified' => true],
            'Fictional actual federal response.'
        );
        $e->service->confirm(
            $this->file,
            $version,
            $r['input'],
            'Fictional actual federal response.',
            new EntityId($r['operation_id']),
            $r['review_token']
        );
    }

    public function input(): array
    {
        return ['kind' => 'resolve_rejection', 'reference' => 'FICTIONAL.PRIVATE.REJECTION.RESOLUTION',
            ...array_fill_keys(PellOriginationRejectionRules::FLAGS, true)];
    }

    public function review(?array $input = null): array
    {
        return $this->exchange->service->review(
            $this->file,
            $this->exchange->f->ledger->load($this->file)['version'],
            $input ?? $this->input(),
            'Fictional independently verified unpaid origination rejection.'
        );
    }

    public function confirm(array $review, int $version = 4): array
    {
        return $this->exchange->service->confirm(
            $this->file,
            $version,
            $this->input(),
            'Fictional independently verified unpaid origination rejection.',
            new EntityId($review['operation_id']),
            $review['review_token']
        );
    }
}
