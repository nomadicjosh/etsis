<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Shared\ValueObject\EntityId;
use Domain\Aid\ValueObject\PellDisbursementReportRules;

final class PellDisbursementReportFixture
{
    public FederalExchangeFixture $exchange;
    public PellPostingFixture $posting;
    public EntityId $origin;

    public function __construct(int $chargeMinor = 10000)
    {
        require_once __DIR__ . '/FederalExchangeFixture.php';
        require_once __DIR__ . '/PellPostingFixture.php';
        $this->exchange = new FederalExchangeFixture();
        $f = $this->exchange;
        $saved = $f->prepare();
        $this->origin = new EntityId($saved['id']);
        $f->action($this->origin, 1, ['kind' => 'handoff', 'qualified' => true]);
        $review = $f->service->reviewResponse(
            $this->origin,
            2,
            $f->response($this->origin),
            $f->responseFacts(),
            'Fictional actual origination acceptance.'
        );
        $f->service->confirm(
            $this->origin,
            2,
            $review['input'],
            'Fictional actual origination acceptance.',
            new EntityId($review['operation_id']),
            $review['review_token']
        );
        $this->posting = new PellPostingFixture($f->f->pell, $chargeMinor);
        $this->posting->save(20000);
    }

    public function respond(EntityId $file, string $code = 'A', ?int $previous = null, bool $handoff = true): array
    {
        $f = $this->exchange;
        $root = $f->f->ledger->load($file);
        if ($handoff) {
            $f->action($file, $root['version'], ['kind' => 'handoff', 'qualified' => true]);
        }
        $bytes = $f->disbursementResponse($file, $code, $previous);
        $root = $f->f->ledger->load($file);
        $on = $f->f->sis->clock->now()->format('Y-m-d');
        $facts = ['received_on' => $on, 'reference' => 'FICTIONAL.ACTUAL.RESPONSE.' . $root['version'],
            'source_qualified' => true, 'qualified' => true];
        $review = $f->service->reviewResponse(
            $file,
            $root['version'],
            $bytes,
            $facts,
            'Fictional actual federal disbursement response.'
        );
        return $f->service->confirm(
            $file,
            $root['version'],
            $review['input'],
            'Fictional actual federal disbursement response.',
            new EntityId($review['operation_id']),
            $review['review_token']
        );
    }

    public function facts(?string $previous = null): array
    {
        $r = $this->posting->p->ledger->load($this->posting->award);
        return ['purpose' => 'disbursement', 'origin_id' => $this->origin->value, 'previous_id' => $previous,
            'number' => 1, 'credit_ids' => array_column($r['definition']['financial_actions'], 'id'),
            'enrollment_school_code' => '00111111', 'enrollment_status' => 'F', 'enrollment_intensity' => 100,
            'program' => ['cip_code' => '11.0101', 'cip_year' => 2020, 'credential' => 3,
                'special' => 'N', 'length_unit' => 'years', 'length' => '4.000', 'academic_weeks' => '30.000'],
            'awareness_on' => '2027-01-06', 'reference' => 'FICTIONAL.COMPLETE.FEDERAL.INVENTORY',
            ...array_fill_keys(PellDisbursementReportRules::FLAGS, true)];
    }

    public function review(#[\SensitiveParameter] array $facts): array
    {
        return $this->exchange->service->reviewPrepare(
            $this->posting->student,
            2026,
            $this->posting->p->ledger->load($this->posting->award)['version'],
            $facts,
            'Fictional actual school disbursement report.'
        );
    }

    public function confirm(
        #[\SensitiveParameter] array $review,
        #[\SensitiveParameter] array $facts,
        int $version
    ): array {
        return $this->exchange->service->confirmPrepare(
            $this->posting->student,
            2026,
            $version,
            $facts,
            'Fictional actual school disbursement report.',
            new EntityId($review['file_id']),
            $review['document_id'],
            new EntityId($review['operation_id']),
            $review['review_token']
        );
    }
}
