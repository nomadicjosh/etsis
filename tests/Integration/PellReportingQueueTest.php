<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Aid\ValueObject\FederalExchangeQueue;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\PellDisbursementReportFixture;

final class PellReportingQueueTest extends TestCase
{
    private array $fixtures = [];

    private function fixture(): PellDisbursementReportFixture
    {
        require_once dirname(__DIR__) . '/Support/PellDisbursementReportFixture.php';
        $f = new PellDisbursementReportFixture();
        $this->fixtures[] = $f->exchange;
        return $f;
    }

    protected function tearDown(): void
    {
        foreach ($this->fixtures as $f) {
            $f->close();
        }
    }

    private function refuses(callable $work, string $type): void
    {
        try {
            $work();
        } catch (\Throwable $error) {
            self::assertInstanceOf($type, $error);
            return;
        }
        self::fail('An unsafe reporting queue read succeeded.');
    }

    private function snapshot(PellDisbursementReportFixture $f): array
    {
        return array_map($f->exchange->f->sis->sql->rows(...), ['sis_history_events', 'sis_history_streams',
            'sis_history_operations', 'sis_pell_awards', 'sis_federal_exchanges', 'sis_student_accounts',
            'sis_account_entries', 'sis_journals', 'sis_audit', 'sis_access_user_permissions']);
    }

    public function testUnreportedCreditsNeedNoSsnOrSubmissionDutyAndExcludePrivateFinancialPayload(): void
    {
        $f = $this->fixture();
        $s = $f->exchange->f->sis;
        foreach (['sis:person:ssn:read', 'sis:aid:exchange:submit', 'sis:aid:exchange:resolve'] as $duty) {
            $f->exchange->f->grant($duty, false);
        }
        $events = $s->sql->rows('sis_history_events');
        $money = [$s->sql->rows('sis_account_entries'), $s->sql->rows('sis_journals')];
        $result = $f->exchange->service->reportingWorklist(2026, 'unreported');
        self::assertCount(1, $result['items']);
        $item = $result['items'][0];
        self::assertSame($f->posting->award->value, $item['id']);
        self::assertSame($f->posting->student->value, $item['student_id']);
        self::assertSame(['unreported' => 1, 'adjustment' => 0, 'file_followup' => 0, 'review' => 0,
            'current' => 0], $item['counts']);
        self::assertSame('2027-01-21', $item['initial_reporting_due_on']);
        self::assertNotSame('', $item['student']['name']);
        foreach (
            ['PRIVATE', '000001234', '2005-03-19', 'wire', 'source_hash', 'credit_id', 'amount_minor',
            'reference', 'owner_id', 'ssn_last_four', 'preview', 'account_id'] as $private
        ) {
            self::assertStringNotContainsString($private, json_encode($result, JSON_THROW_ON_ERROR));
        }
        self::assertSame($events, $s->sql->rows('sis_history_events'));
        self::assertSame($money, [$s->sql->rows('sis_account_entries'), $s->sql->rows('sis_journals')]);
        self::assertCount(1, array_filter($s->sql->rows('sis_audit'), static fn(array $row): bool =>
            $row['action'] === 'federal_exchange.reporting_queue_read'));
    }

    public function testTheFutureYearEmptyQueueStillRequiresEveryCurrentDutyWithoutEnablingFunding(): void
    {
        $f = $this->fixture();
        self::assertSame(
            ['items' => [], 'year' => 2027, 'filter' => 'pending', 'next_after' => null],
            $f->exchange->service->reportingWorklist(2027, 'pending')
        );
        foreach (FederalExchangeQueue::DUTIES as $duty) {
            $f->exchange->f->grant($duty, false);
            $this->refuses(fn() => $f->exchange->service->reportingWorklist(2027, 'all'), AccessDeniedException::class);
            $f->exchange->f->grant($duty, true);
        }
        foreach ([[1999, 'all'], [2027, 'handoff'], [2201, 'pending']] as [$year, $filter]) {
            $this->refuses(
                fn() => $f->exchange->service->reportingWorklist($year, $filter),
                \InvalidArgumentException::class
            );
        }
        $this->refuses(
            fn() => \Domain\Aid\ValueObject\PellAwardYearCatalog::requireAuthorization(2027),
            \InvalidArgumentException::class
        );
    }

    public function testARealFileRequiresFollowupUntilAcceptanceAndAControlledReleaseRestoresUnreportedWork(): void
    {
        $f = $this->fixture();
        $facts = $f->facts();
        $version = $f->posting->p->ledger->load($f->posting->award)['version'];
        $file = new EntityId($f->confirm($f->review($facts), $facts, $version)['id']);
        self::assertSame([], $f->exchange->service->reportingWorklist(2026, 'unreported')['items']);
        self::assertSame(1, $f->exchange->service->reportingWorklist(null, 'file_followup')['items'][0]
            ['counts']['file_followup']);
        $f->exchange->action($file, 1, $f->exchange->release());
        self::assertSame(1, $f->exchange->service->reportingWorklist(2026, 'unreported')['items'][0]
            ['counts']['unreported']);
        $s = $f->exchange->f->sis;
        $s->clock->time = $s->clock->time->modify('+1 second');
        $version = $f->posting->p->ledger->load($f->posting->award)['version'];
        $next = new EntityId($f->confirm($f->review($facts), $facts, $version)['id']);
        $f->respond($next);
        self::assertSame([], $f->exchange->service->reportingWorklist(2026, 'pending')['items']);
        self::assertSame(1, $f->exchange->service->reportingWorklist(2026, 'current')['items'][0]['counts']['current']);
        self::assertNull($f->exchange->service->reportingWorklist(2026, 'all')['items'][0]['initial_reporting_due_on']);
    }

    public function testARealReductionFindsAnAdjustmentAndAcceptedReplacementMatchesItsExactReductionHistory(): void
    {
        require_once dirname(__DIR__) . '/Support/PellCashPaymentFixture.php';
        require_once dirname(__DIR__) . '/Support/PellCashRestorationFixture.php';
        require_once dirname(__DIR__) . '/Support/PellCashProgramReturnFixture.php';
        $f = $this->fixture();
        $facts = $f->facts();
        $version = $f->posting->p->ledger->load($f->posting->award)['version'];
        $first = new EntityId($f->confirm($f->review($facts), $facts, $version)['id']);
        $f->respond($first);
        $cash = new \Tests\Support\PellCashPaymentFixture($f->posting);
        $input = $cash->input();
        $version = $f->posting->p->ledger->load($f->posting->award)['version'];
        $payment = $cash->confirm($cash->review($input), $input, version: $version);
        $bank = new \Tests\Support\PellCashRestorationFixture($cash, new EntityId($payment['id']));
        $return = new \Tests\Support\PellCashProgramReturnFixture($bank);
        $version = $f->posting->p->ledger->load($f->posting->award)['version'];
        $return->confirm($return->review(), $return->input(), award: $version);
        $item = $f->exchange->service->reportingWorklist(2026, 'adjustment')['items'][0];
        self::assertSame(1, $item['counts']['adjustment']);
        self::assertNull($item['initial_reporting_due_on']);
        $s = $f->exchange->f->sis;
        $s->clock->time = $s->clock->time->modify('+1 second');
        $facts = $f->facts($first->value);
        $version = $f->posting->p->ledger->load($f->posting->award)['version'];
        $replacement = new EntityId($f->confirm($f->review($facts), $facts, $version)['id']);
        $f->respond($replacement, previous: 1);
        $before = $this->snapshot($f);
        self::assertSame(1, $f->exchange->service->reportingWorklist(2026, 'current')['items'][0]['counts']['current']);
        self::assertSame([], $f->exchange->service->reportingWorklist(2026, 'adjustment')['items']);
        $after = $this->snapshot($f);
        unset($before[8], $after[8]);
        self::assertSame($before, $after);
    }

    public function testAnActualRejectionRemainsReconciliationWorkInsteadOfAcceptedCoverage(): void
    {
        $f = $this->fixture();
        $facts = $f->facts();
        $version = $f->posting->p->ledger->load($f->posting->award)['version'];
        $file = new EntityId($f->confirm($f->review($facts), $facts, $version)['id']);
        $f->respond($file, 'R');
        self::assertSame(1, $f->exchange->service->reportingWorklist(2026, 'review')['items'][0]['counts']['review']);
        self::assertSame([], $f->exchange->service->reportingWorklist(2026, 'current')['items']);
    }

    public function testRoutingHeadersCannotReplaceTheirProtectedAwardFacts(): void
    {
        $f = $this->fixture();
        $f->exchange->f->sis->sql->update(
            'sis_pell_awards',
            ['status' => 'cancelled'],
            ['id' => $f->posting->award->value]
        );
        $this->refuses(fn() => $f->exchange->service->reportingWorklist(2026, 'all'), CorruptHistoryException::class);
    }

    public function testAnUnreportedZeroRequiresReviewUntilAnActualExternalCheckpointIsQualified(): void
    {
        require_once dirname(__DIR__) . '/Support/PellReturnCodFixture.php';
        require_once dirname(__DIR__) . '/Support/PellWebCheckpointFixture.php';
        $f = new \Tests\Support\PellReturnCodFixture(reported: false, zeroNet: true);
        $e = $f->reports->exchange;
        $this->fixtures[] = $e;
        self::assertSame(1, $e->service->reportingWorklist(2026, 'review')['items'][0]['counts']['review']);
        self::assertSame([], $e->service->reportingWorklist(2026, 'unreported')['items']);
        $origin = $f->reports->origin;
        $version = $e->f->ledger->load($origin)['version'];
        $r = $e->service->reviewResponse(
            $origin,
            $version,
            \Tests\Support\PellWebCheckpointFixture::responseFor($e, $origin, 0, 66, 1),
            ['received_on' => $e->f->sis->clock->now()->format('Y-m-d'),
                'reference' => 'FICTIONAL.ACTUAL.ZERO.CHECKPOINT', 'source_qualified' => true, 'qualified' => true],
            'Fictional actual independently qualified external zero.',
            web: true
        );
        $e->service->confirm(
            $origin,
            $version,
            $r['input'],
            'Fictional actual independently qualified external zero.',
            new EntityId($r['operation_id']),
            $r['review_token']
        );
        $parent = $f->reports->posting->p->ledger->load($f->reports->posting->award);
        $e->action($origin, $version + 1, ['kind' => 'reconcile_web', 'web_id' => $r['input']['file_id'],
            'previous_id' => null, 'credit_ids' => array_column($parent['definition']['financial_actions'], 'id'),
            'last_school_sequence' => 1, 'reference' => 'FICTIONAL.COMPLETE.EXTERNAL.HISTORY',
            ...array_fill_keys(\Domain\Aid\ValueObject\PellWebReconciliationRules::FLAGS, true)]);
        self::assertSame(1, $e->service->reportingWorklist(2026, 'current')['items'][0]['counts']['current']);
        self::assertSame([], $e->service->reportingWorklist(2026, 'pending')['items']);
    }

    public function testQualifiedCorrectedCoverageReturnsToReviewAfterAGenuineConflictingObservation(): void
    {
        require_once dirname(__DIR__) . '/Support/PellCorrectionFixture.php';
        $f = new \Tests\Support\PellCorrectionFixture();
        $e = $f->return->reports->exchange;
        $this->fixtures[] = $e;
        $observation = $f->observe();
        $f->reconcile($f->input($observation['input']['file_id']));
        self::assertSame(1, $e->service->reportingWorklist(2026, 'current')['items'][0]['counts']['current']);
        $f->observe($f->bytes('50.00'));
        self::assertSame(1, $e->service->reportingWorklist(2026, 'review')['items'][0]['counts']['review']);
        self::assertSame([], $e->service->reportingWorklist(2026, 'current')['items']);
    }

    public static function auditChanges(): array
    {
        return ['queue audit' => ['audit'], 'financial read audit' => ['financial_audit'],
            'current duty' => ['duty'], 'real new credit' => ['credit'], 'actual file preparation' => ['file']];
    }

    #[DataProvider('auditChanges')]
    public function testMandatoryAuditsAuthorityAndGenuineSourceChangesRollbackTheWholePrivateRead(string $mode): void
    {
        $f = $this->fixture();
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(function (EntityId $actor, string $action) use ($f, $mode): void {
            if ($mode === 'financial_audit' && $action === 'federal_exchange.financial_source_read') {
                throw new \RuntimeException('Fictional required financial read audit failure.');
            }
            if ($action !== 'federal_exchange.reporting_queue_read') {
                return;
            }
            if ($mode === 'audit') {
                throw new \RuntimeException('Fictional required reporting queue audit failure.');
            }
            if ($mode === 'duty') {
                $f->exchange->f->grant('sis:finance:read', false);
            } elseif ($mode === 'credit') {
                $f->posting->save(5000);
            } elseif ($mode === 'file') {
                $facts = $f->facts();
                $version = $f->posting->p->ledger->load($f->posting->award)['version'];
                $f->confirm($f->review($facts), $facts, $version);
            }
        });
        $service = $f->exchange->make($audit);
        $before = $this->snapshot($f);
        $this->refuses(fn() => $service->reportingWorklist(2026, 'pending'), match ($mode) {
            'audit', 'financial_audit' => \RuntimeException::class, 'duty' => AccessDeniedException::class,
            default => ConcurrentModificationException::class,
        });
        self::assertSame($before, $this->snapshot($f));
    }
}
