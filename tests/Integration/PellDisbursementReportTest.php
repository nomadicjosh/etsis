<?php

declare(strict_types=1);

namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Domain\Shared\ValueObject\EntityId;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Audit\Repository\AuditTrail;
use Tests\Support\PellDisbursementReportFixture;

final class PellDisbursementReportTest extends TestCase
{
    private array $fixtures = [];

    private function fixture(): PellDisbursementReportFixture
    {
        require_once dirname(__DIR__) . '/Support/PellDisbursementReportFixture.php';
        $f = new PellDisbursementReportFixture();
        $this->fixtures[] = $f;
        return $f;
    }

    protected function tearDown(): void
    {
        foreach ($this->fixtures as $f) {
            $f->exchange->close();
        }
    }

    public function testAReviewedInitialReportUsesGenuineNetCreditAndAcceptedIdentityWithoutPostingMoneyAgain(): void
    {
        $f = $this->fixture();
        $s = $f->exchange->f->sis;
        $f->exchange->f->identity('000005678', 1);
        $accounts = $s->sql->rows('sis_account_entries');
        $journals = $s->sql->rows('sis_journals');
        $facts = $f->facts();
        $version = $f->posting->p->ledger->load($f->posting->award)['version'];
        $review = $f->review($facts);
        self::assertSame(20000, $review['proposal']['action']['preview']['disbursement']['amount_minor']);
        self::assertSame(1, $review['proposal']['action']['preview']['disbursement']['sequence']);
        $saved = $f->confirm($review, $facts, $version);
        self::assertSame($saved, $f->confirm($review, $facts, $version));
        self::assertSame($accounts, $s->sql->rows('sis_account_entries'));
        self::assertSame($journals, $s->sql->rows('sis_journals'));
        $s->clock->time = $s->clock->time->modify('+1 day');
        $file = new \Domain\Shared\ValueObject\EntityId($saved['id']);
        $f->exchange->action($file, 1, ['kind' => 'handoff', 'qualified' => true]);
        $wire = $f->exchange->service->download($file)->bytes();
        self::assertStringContainsString('<DisbursementAmount>200.00</DisbursementAmount>', $wire);
        self::assertStringContainsString('<DisbursementDate>2027-01-06</DisbursementDate>', $wire);
        self::assertStringContainsString('<DisbursementReleaseIndicator>true</DisbursementReleaseIndicator>', $wire);
        self::assertStringNotContainsString('ProgramAttendanceBeginDate', $wire);
        self::assertStringContainsString('<SSN>000001234</SSN>', $wire);
        self::assertStringNotContainsString('000005678', $wire);
    }

    public function testActualAcceptanceAdvancesSequenceButARejectionReusesItsRejectedSequence(): void
    {
        $f = $this->fixture();
        $facts = $f->facts();
        $version = $f->posting->p->ledger->load($f->posting->award)['version'];
        $first = $f->confirm($f->review($facts), $facts, $version);
        $id = new \Domain\Shared\ValueObject\EntityId($first['id']);
        $f->respond($id, 'R');
        $f->exchange->f->sis->clock->time = $f->exchange->f->sis->clock->time->modify('+1 second');
        $retryFacts = $f->facts($id->value);
        $retry = $f->review($retryFacts);
        self::assertSame(1, $retry['proposal']['action']['preview']['disbursement']['sequence']);
        $version = $f->posting->p->ledger->load($f->posting->award)['version'];
        $second = $f->confirm($retry, $retryFacts, $version);
        $id2 = new \Domain\Shared\ValueObject\EntityId($second['id']);
        $f->respond($id2);
        $f->exchange->f->sis->clock->time = $f->exchange->f->sis->clock->time->modify('+1 second');
        $next = $f->review($f->facts($id2->value));
        self::assertSame(2, $next['proposal']['action']['preview']['disbursement']['sequence']);
    }

    public static function agencyCheckpoints(): array
    {
        return ['expected actual checkpoint' => [1, 'accepted'], 'unexpected agency checkpoint' => [66,
            'review_required']];
    }

    #[DataProvider('agencyCheckpoints')]
    public function testDownwardReplacementKeepsOriginalDateAndChecksTheActualAgencyCheckpoint(
        int $checkpoint,
        string $status
    ): void {
        $f = $this->fixture();
        $facts = $f->facts();
        $version = $f->posting->p->ledger->load($f->posting->award)['version'];
        $first = $f->confirm($f->review($facts), $facts, $version);
        $id = new \Domain\Shared\ValueObject\EntityId($first['id']);
        $f->respond($id);
        require_once dirname(__DIR__) . '/Support/PellCashProgramReturnFixture.php';
        require_once dirname(__DIR__) . '/Support/PellCashPaymentFixture.php';
        require_once dirname(__DIR__) . '/Support/PellCashRestorationFixture.php';
        $cash = new \Tests\Support\PellCashPaymentFixture($f->posting);
        $paymentInput = $cash->input();
        $version = $f->posting->p->ledger->load($f->posting->award)['version'];
        $payment = $cash->confirm($cash->review($paymentInput), $paymentInput, version: $version);
        $bank = new \Tests\Support\PellCashRestorationFixture(
            $cash,
            new \Domain\Shared\ValueObject\EntityId($payment['id'])
        );
        $return = new \Tests\Support\PellCashProgramReturnFixture($bank);
        $version = $f->posting->p->ledger->load($f->posting->award)['version'];
        $return->confirm($return->review(), $return->input(), award: $version);
        $s = $f->exchange->f->sis;
        $s->clock->time = $s->clock->time->modify('+1 second');
        $facts = $f->facts($id->value);
        $review = $f->review($facts);
        $a = $review['proposal']['action']['preview']['disbursement'];
        self::assertSame(15000, $a['amount_minor']);
        self::assertSame(20000, $a['gross_minor']);
        self::assertSame(5000, $a['reduced_minor']);
        self::assertSame(2, $a['sequence']);
        self::assertSame(1, $a['previous_sequence']);
        self::assertSame('2027-01-06', $a['disbursed_on']);
        $entries = $s->sql->rows('sis_account_entries');
        $journals = $s->sql->rows('sis_journals');
        $saved = $f->confirm($review, $facts, $version);
        self::assertSame($entries, $s->sql->rows('sis_account_entries'));
        self::assertSame($journals, $s->sql->rows('sis_journals'));
        $replacement = new \Domain\Shared\ValueObject\EntityId($saved['id']);
        $f->respond($replacement, previous: $checkpoint);
        self::assertSame($status, $f->exchange->service->show($replacement)['status']);
        if ($checkpoint === 66) {
            $s->clock->time = $s->clock->time->modify('+1 second');
            $this->refuses(fn() => $f->review($f->facts($replacement->value)));
        }
    }
    private function refuses(callable $work, string $type = \InvalidArgumentException::class): void
    {
        try {
            $work();
        } catch (\Throwable $error) {
            self::assertInstanceOf($type, $error);
            return;
        }
        self::fail('An invalid financial report was accepted.');
    }

    private function snapshot(PellDisbursementReportFixture $f): array
    {
        return array_map($f->exchange->f->sis->sql->rows(...), ['sis_history_events', 'sis_history_streams',
            'sis_history_operations', 'sis_pell_awards', 'sis_federal_exchanges', 'sis_account_entries',
            'sis_journals', 'sis_access_user_permissions']);
    }

    public function testUnqualifiedForeignAndAlreadyAssignedSourcesCannotPrepareAnotherNumber(): void
    {
        $f = $this->fixture();
        $facts = $f->facts();
        $before = $this->snapshot($f);
        foreach (
            [['origin_id' => EntityId::generate()->value], ['credit_ids' => [EntityId::generate()->value]],
            ['previous_id' => EntityId::generate()->value], ['number' => 21], ['awareness_on' => '2027-01-05'],
            ['awareness_on' => '2027-01-07'], ['enrollment_status' => 'L'],
                ['federal_inventory_qualified' => false]] as $changes
        ) {
            $this->refuses(
                fn() => $f->review(array_replace($facts, $changes)),
                isset($changes['previous_id'])
                    ? ConcurrentModificationException::class : \InvalidArgumentException::class
            );
        }
        self::assertSame($before, $this->snapshot($f));
        $version = $f->posting->p->ledger->load($f->posting->award)['version'];
        $first = $f->confirm($f->review($facts), $facts, $version);
        $s = $f->exchange->f->sis;
        $s->clock->time = $s->clock->time->modify('+1 second');
        $this->refuses(fn() => $f->review(array_replace($facts, ['number' => 2])));
        $this->refuses(fn() => $f->review($f->facts($first['id'])));
        $this->refuses(fn() => $f->review($facts), ConcurrentModificationException::class);
    }

    public function testCompetingReviewsAndExactAcceptedReceiptRemainBoundToTheOriginalOperationAndCurrentDuties(): void
    {
        $f = $this->fixture();
        $facts = $f->facts();
        $version = $f->posting->p->ledger->load($f->posting->award)['version'];
        $one = $f->review($facts);
        $s = $f->exchange->f->sis;
        $s->clock->time = $s->clock->time->modify('+1 second');
        $two = $f->review($facts);
        $accepted = $f->confirm($one, $facts, $version);
        $before = $this->snapshot($f);
        $this->refuses(fn() => $f->confirm($two, $facts, $version), ConcurrentModificationException::class);
        self::assertSame($before, $this->snapshot($f));
        $f->posting->p->institution->settings = [];
        $s->clock->time = $s->clock->time->modify('+2 days');
        self::assertSame($accepted, $f->confirm($one, $facts, $version));
        self::assertSame($before, $this->snapshot($f));
        $f->exchange->f->grant('sis:person:ssn:read', false);
        $this->refuses(fn() => $f->confirm($one, $facts, $version), AccessDeniedException::class);
    }

    public static function auditChanges(): array
    {
        return ['required audit' => ['failure'], 'current duty' => ['duty'], 'preparation day' => ['date'],
            'known peer response' => ['peer']];
    }

    #[DataProvider('auditChanges')]
    public function testFinalAuditChangesRollbackThePairedReportAndParentWithoutChangingMoney(string $mode): void
    {
        $f = $this->fixture();
        $audit = new class ($f, $mode) implements AuditTrail {
            public function __construct(private PellDisbursementReportFixture $f, private string $mode)
            {
            }
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                if ($action !== 'federal_exchange.prepared') {
                    return;
                }
                if ($this->mode === 'failure') {
                    throw new \RuntimeException('Fictional required audit failure.');
                }
                if ($this->mode === 'duty') {
                    $this->f->exchange->f->grant('sis:person:ssn:read', false);
                } elseif ($this->mode === 'date') {
                    $s = $this->f->exchange->f->sis;
                    $s->clock->time = $s->clock->time->modify('+1 day');
                } else {
                    $exchange = $this->f->exchange;
                    $root = $exchange->f->ledger->load($this->f->origin);
                    $facts = array_replace($exchange->responseFacts(), ['received_on' => '2027-01-06']);
                    $review = $exchange->service->reviewResponse(
                        $this->f->origin,
                        $root['version'],
                        $exchange->response($this->f->origin, 'corrected'),
                        $facts,
                        'Fictional late known correction.'
                    );
                    $exchange->service->confirm(
                        $this->f->origin,
                        $root['version'],
                        $review['input'],
                        'Fictional late known correction.',
                        new EntityId($review['operation_id']),
                        $review['review_token']
                    );
                }
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
        };
        $f->exchange->service = $f->exchange->make($audit);
        $facts = $f->facts();
        $version = $f->posting->p->ledger->load($f->posting->award)['version'];
        $review = $f->review($facts);
        $before = $this->snapshot($f);
        $this->refuses(fn() => $f->confirm($review, $facts, $version), match ($mode) {
            'failure' => \RuntimeException::class, 'duty' => AccessDeniedException::class,
            'date' => ConcurrentModificationException::class, default => \InvalidArgumentException::class,
        });
        self::assertSame($before, $this->snapshot($f));
    }

    public function testPrivateReportingInputsAreRedactedFromInvalidArgumentTraces(): void
    {
        $f = $this->fixture();
        $previous = ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');
        try {
            $facts = $f->facts();
            $facts['reference'] = 'FICTIONAL.PRIVATE.REPORTING.SENTINEL';
            $facts['program']['length'] = 'FICTIONAL.PRIVATE.PROGRAM.SENTINEL';
            try {
                $f->review($facts);
                self::fail('Invalid private program facts were accepted.');
            } catch (\InvalidArgumentException $error) {
                $trace = json_encode($error->getTrace(), JSON_THROW_ON_ERROR);
                self::assertStringNotContainsString($facts['reference'], $trace);
                self::assertStringNotContainsString($facts['program']['length'], $trace);
            }
        } finally {
            ini_set('zend.exception_ignore_args', $previous);
        }
    }

    public function testTheRequiredSensitiveFinancialReadAuditCannotBeSkipped(): void
    {
        $f = $this->fixture();
        $audit = new class implements AuditTrail {
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                if ($action === 'federal_exchange.financial_source_read') {
                    throw new \RuntimeException('Fictional required financial source audit failure.');
                }
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
        };
        $f->exchange->service = $f->exchange->make($audit);
        $before = $this->snapshot($f);
        $this->refuses(fn() => $f->review($f->facts()), \RuntimeException::class);
        self::assertSame($before, $this->snapshot($f));
    }
}
