<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Aid\ValueObject\PellReturnBankRules;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\PellReturnCodFixture;

final class PellReturnCodTest extends TestCase
{
    private array $fixtures = [];

    private function fixture(bool $settled = true, bool $split = false): PellReturnCodFixture
    {
        require_once dirname(__DIR__) . '/Support/PellReturnCodFixture.php';
        $f = new PellReturnCodFixture($settled, $split);
        $this->fixtures[] = $f;
        return $f;
    }

    protected function tearDown(): void
    {
        foreach ($this->fixtures as $f) {
            $f->reports->exchange->close();
        }
    }

    public function testGenuineAcceptedReplacementCoversTheOriginalReductionWithoutAnotherMoneyMovement(): void
    {
        $f = $this->fixture();
        $s = $f->reports->exchange->f->sis;
        $context = $f->context();
        self::assertCount(1, $context['choices']);
        $before = array_map($s->sql->rows(...), ['sis_account_entries', 'sis_journals', 'sis_pell_awards']);
        $r = $f->review();
        self::assertSame(10000, $r['proposal']['groups'][0]['amount_minor']);
        self::assertArrayNotHasKey('basis', $r['proposal']);
        try {
            $f->confirmed($r, $context);
            self::fail('A read-back must not exist before the write.');
        } catch (RecordNotFoundException) {
        }
        $saved = $f->confirm($r, $context);
        self::assertSame($saved, $f->confirmed($r, $context));
        self::assertSame($saved, $f->confirm($r, $context));
        $cash = $f->returns->bank->f->ledger->load($f->returns->bank->payment);
        self::assertSame('program_returned_cod_reconciled', $cash['state']['status']);
        self::assertTrue($f->context()['current']);
        self::assertSame($before, array_map($s->sql->rows(...), ['sis_account_entries', 'sis_journals',
            'sis_pell_awards']));
        self::assertNotNull($f->reports->posting->review());
    }

    public function testActualIndependentWebEvidenceReactivatesTheReturnFenceWithoutErasingReconciliation(): void
    {
        require_once dirname(__DIR__) . '/Support/PellWebCheckpointFixture.php';
        $f = $this->fixture();
        $e = $f->reports->exchange;
        $s = $e->f->sis;
        $context = $f->context();
        $review = $f->review();
        $saved = $f->confirm($review, $context);
        self::assertTrue($f->context()['current']);
        $before = array_map($s->sql->rows(...), ['sis_account_entries', 'sis_journals', 'sis_pell_awards']);
        $cash = $f->returns->bank->f->ledger->load($f->returns->bank->payment);
        $origin = $f->reports->origin;
        $version = $e->f->ledger->load($origin)['version'];
        $web = $e->service->reviewResponse(
            $origin,
            $version,
            \Tests\Support\PellWebCheckpointFixture::responseFor($e, $origin, 10000, 66, 2),
            ['received_on' => $s->clock->now()->format('Y-m-d'),
                'reference' => 'FICTIONAL.ACTUAL.LATER.WEB.SOURCE', 'source_qualified' => true, 'qualified' => true],
            'Fictional independent federal activity after original-return reconciliation.',
            web: true
        );
        $e->service->confirm(
            $origin,
            $version,
            $web['input'],
            'Fictional independent federal activity after original-return reconciliation.',
            new EntityId($web['operation_id']),
            $web['review_token']
        );
        self::assertFalse($f->context()['current']);
        self::assertSame($cash, $f->returns->bank->f->ledger->load($f->returns->bank->payment));
        self::assertSame($before, array_map($s->sql->rows(...), ['sis_account_entries', 'sis_journals',
            'sis_pell_awards']));
        $this->refuses(fn() => $f->reports->posting->review(), ConcurrentModificationException::class);
        self::assertSame($saved, $f->confirm($review, $context));
    }

    public function testCodReconciliationDoesNotInventAnUnknownBankSettlement(): void
    {
        $f = $this->fixture(false);
        $context = $f->context();
        self::assertSame(0, $context['bank']['settled_minor']);
        $f->confirm($f->review(), $context);
        $view = $f->returns->bank->f->service->show($f->reports->posting->student, 2026);
        self::assertTrue($view['items'][0]['program_returns'][0]['cod_reconciliation_current']);
        self::assertNull($view['items'][0]['program_returns'][0]['settled_on']);
        self::assertSame(0, $view['items'][0]['program_returns'][0]['bank']['settled_minor']);
    }
    private function snapshot(PellReturnCodFixture $f): array
    {
        return array_map($f->reports->exchange->f->sis->sql->rows(...), ['sis_history_events', 'sis_history_streams',
            'sis_history_operations', 'sis_pell_awards', 'sis_federal_exchanges', 'sis_account_entries',
            'sis_journals', 'sis_access_user_permissions']);
    }

    private function refuses(callable $work, string $type = \InvalidArgumentException::class): void
    {
        try {
            $work();

        } catch (\Throwable $error) {
            self::assertInstanceOf($type, $error);
            return;
        }
        self::fail('An invalid original-return COD reconciliation succeeded.');
    }

    public function testUnknownUnqualifiedOlderAndUnrelatedRecordsCannotCompleteTheOriginalReturn(): void
    {
        $f = $this->fixture();
        $context = $f->context();
        $before = $this->snapshot($f);
        foreach (
            [['return_id' => EntityId::generate()->value], ['report_ids' => []],
            ['report_ids' => [EntityId::generate()->value]], ['report_ids' => [$f->reports->origin->value]],
            ['report_ids' => [$f->accepted->value, $f->accepted->value]],
            ['qualifications' => array_replace(
                $f->input()['qualifications'],
                ['bank_separate_qualified' => false]
            )]] as $change
        ) {
            $this->refuses(fn() => $f->review(array_replace($f->input(), $change), $context));
        }
        $first = $f->reports->exchange->f->ledger->load($f->accepted)['state']['request']['facts']['previous_id'];
        $this->refuses(fn() => $f->review(array_replace($f->input(), ['report_ids' => [$first]]), $context));
        self::assertSame($before, $this->snapshot($f));
    }

    public function testLaterCorrectedAcceptanceReactivatesTheGateAndPreservesTheReconciliation(): void
    {
        $f = $this->fixture();
        $context = $f->context();
        $f->confirm($f->review(), $context);
        $cash = $f->returns->bank->f;
        $saved = $cash->ledger->load($f->returns->bank->payment)['state']['cod_reconciliations'];
        $f->reports->respond($f->accepted, 'C', previous: 1, handoff: false);
        self::assertFalse($f->context()['current']);
        $view = $cash->service->show($f->reports->posting->student, 2026);
        self::assertSame('program_returned_pending_cod', $view['items'][0]['status']);
        self::assertFalse($view['items'][0]['program_returns'][0]['cod_reconciliation_current']);
        self::assertSame($saved, $cash->ledger->load($f->returns->bank->payment)['state']['cod_reconciliations']);
        $this->refuses(fn() => $f->reports->posting->review(), ConcurrentModificationException::class);
    }

    public function testOriginalReceiptsSurviveClosedPeriodsDisabledSettingsAndExpiryUnderCurrentDuties(): void
    {
        $f = $this->fixture();
        $context = $f->context();
        $review = $f->review();
        $saved = $f->confirm($review, $context);
        $p = $f->reports->posting;
        $s = $f->reports->exchange->f->sis;
        $f->reports->exchange->f->grant('sis:finance:close', true);
        $period = new EntityId($s->ledgerControl()->accounting('USD', '2027-01-06')['period_id']);
        $scan = $s->studentLedger()->reconcile($period);
        for ($page = 0; !$scan['done'] && $page < 5; ++$page) {
            $scan = $s->studentLedger()->reconcile($period, $scan['continuation']);
        }
        self::assertTrue($scan['done']);
        $closing = $s->studentLedger()->reviewClosing(
            $period,
            false,
            $scan['continuation'],
            'Fictional genuinely reconciled period close.'
        );
        $s->studentLedger()->confirm($closing['review_token']);
        self::assertTrue($s->ledgerControl()->period($period->value)['definition']['closed']);
        $p->p->institution->settings = [];
        $s->clock->time = $s->clock->time->modify('+2 days');
        $before = $this->snapshot($f);
        self::assertSame($saved, $f->confirm($review, $context));
        self::assertTrue($f->context()['current']);
        self::assertSame($before, $this->snapshot($f));
        $f->reports->exchange->f->grant('sis:aid:exchange:resolve', false);
        $this->refuses(fn() => $f->confirm($review, $context), AccessDeniedException::class);
    }

    public function testCompetingReviewsAndChangedExpectedHeadsCannotRecordDuplicateDecisions(): void
    {
        $f = $this->fixture();
        $context = $f->context();
        $one = $f->review();
        $two = $f->review();
        $f->confirm($one, $context);
        $before = $this->snapshot($f);
        $this->refuses(fn() => $f->confirm($two, $context), ConcurrentModificationException::class);
        self::assertSame($before, $this->snapshot($f));
        $this->refuses(fn() => $f->review());
    }

    public function testEqualAmountsWithAnotherReductionEventCannotReconcileTheOriginalReturn(): void
    {
        $f = $this->fixture();
        $e = $f->reports->exchange;
        $p = $f->reports->posting;
        $parent = $p->p->ledger->load($p->award);
        $peers = (new \Domain\Aid\Service\PellFederalFence($e->f->ledger))->inspect($parent);
        foreach ($peers as &$file) {
            if ($file['id'] === $f->accepted->value) {
                $file['state']['request']['basis']['reduction_events'][0]['event_id'] = EntityId::generate()->value;
            }
        }
        unset($file);
        $inventory = (new \Domain\Aid\Service\PellDisbursementSources(
            $e->f->sis->accounts,
            $e->f->sis->ledgerControl(),
            $f->returns->bank->f->ledger
        ))->capture($parent);
        $cash = $f->returns->bank->f->ledger->load($f->returns->bank->payment);
        $before = $this->snapshot($f);
        $this->refuses(fn() => \Domain\Aid\Service\PellReturnCodSources::selection(
            $cash,
            $f->returnId->value,
            [$f->accepted->value],
            $peers,
            $inventory['items']
        ));
        self::assertSame($before, $this->snapshot($f));
    }

    public function testNewPendingReportsBlockCurrentRelianceUntilGenuineAcceptanceCoversTheSameOriginalEvent(): void
    {
        $f = $this->fixture();
        $context = $f->context();
        $f->confirm($f->review(), $context);
        $e = $f->reports->exchange;
        $p = $f->reports->posting;
        $e->f->sis->clock->time = $e->f->sis->clock->time->modify('+1 second');
        $facts = $f->reports->facts($f->accepted->value);
        $version = $p->p->ledger->load($p->award)['version'];
        $next = new EntityId($f->reports->confirm($f->reports->review($facts), $facts, $version)['id']);
        self::assertFalse($f->context()['current']);
        $this->refuses(fn() => $p->review(), ConcurrentModificationException::class);
        $f->reports->respond($next, previous: 2);
        self::assertTrue($f->context()['current']);
        $cash = $f->returns->bank->f->ledger->load($f->returns->bank->payment);
        self::assertCount(1, $cash['state']['cod_reconciliations']);
        self::assertNotNull($p->review());
    }

    public function testLaterBankFailureDoesNotEraseCodAcceptanceAndStillBlocksFreshPosting(): void
    {
        $f = $this->fixture(false);
        $context = $f->context();
        $f->confirm($f->review(), $context);
        $s = $f->reports->exchange->f->sis;
        $cash = $f->returns->bank->f;
        $bank = new \Domain\Aid\Service\PellReturnBankService(
            $cash->service,
            $cash->ledger,
            $s->journalRepository(),
            $s->ledgerControl(),
            $s->transactions,
            $s->audit,
            $s->clock,
            new \Domain\Shared\Service\ReviewProof($s->dropCipher, $s->clock)
        );
        $input = ['kind' => 'return_bank_failed', 'return_id' => $f->returnId->value,
            'attempt_id' => $f->returnId->value, 'on' => '2027-01-06',
                'reference' => 'FICTIONAL.ACTUAL.LATER.BANK.FAILURE',
            'qualifications' => array_fill_keys(PellReturnBankRules::flags('return_bank_failed'), true)];
        $version = $cash->ledger->load($f->returns->bank->payment)['version'];
        $r = $bank->review(
            $f->reports->posting->student,
            2026,
            $f->returns->bank->payment,
            $version,
            null,
            null,
            $input,
            'Fictional independent later bank failure.'
        );
        $bank->confirm(
            $f->reports->posting->student,
            2026,
            $f->returns->bank->payment,
            $version,
            null,
            null,
            $input,
            'Fictional independent later bank failure.',
            new EntityId($r['operation_id']),
            $r['review_token']
        );
        self::assertTrue($f->context()['current']);
        $view = $cash->service->show($f->reports->posting->student, 2026);
        self::assertSame('program_return_bank_reconciliation', $view['items'][0]['status']);
        self::assertSame(10000, $view['items'][0]['program_returns'][0]['bank']['failed_unrecovered_minor']);
        $this->refuses(fn() => $f->reports->posting->review(), ConcurrentModificationException::class);
    }

    public function testInvalidPrivateInputsAreRedactedFromCapturedExceptionArguments(): void
    {
        $f = $this->fixture();
        $context = $f->context();
        $before = ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');
        try {
            $input = $f->input();
            $input['reference'] = 'FICTIONAL.PRIVATE.COD.RECONCILIATION.SENTINEL';
            $input['qualifications']['report_qualified'] = false;
            try {
                $f->review($input, $context);
                self::fail('An unqualified private reconciliation succeeded.');
            } catch (\InvalidArgumentException $error) {
                self::assertStringNotContainsString($input['reference'], json_encode(
                    $error->getTrace(),
                    JSON_THROW_ON_ERROR
                ));
            }
        } finally {
            ini_set('zend.exception_ignore_args', $before);
        }
    }

    public static function privateReads(): array
    {
        return ['reconciliation context' => ['context'], 'recipient status' => ['cash'],
            'federal read duty' => ['cash_duty']];
    }

    #[DataProvider('privateReads')]
    public function testReadAuditCannotReturnStaleSuccessAfterAConcurrentFederalCorrection(string $mode): void
    {
        $f = $this->fixture();
        $context = $f->context();
        $f->confirm($f->review(), $context);
        $audit = new class ($f, $mode) implements AuditTrail {
            public function __construct(private PellReturnCodFixture $f, private string $mode)
            {
            }
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                if ($action !== ($this->mode === 'context' ? 'pell_return_cod.context_read' : 'pell_cash.read')) {
                    return;
                }
                if ($this->mode === 'cash_duty') {
                    $this->f->reports->exchange->f->grant('sis:aid:exchange:read', false);
                } else {
                    $this->f->reports->respond($this->f->accepted, 'C', previous: 1, handoff: false);
                }
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
        };
        if ($mode === 'context') {
            $f->service = $f->make($audit);
            $read = fn() => $f->context();
        } else {
            $cash = $f->returns->bank->f;
            $cash->service = $cash->make($audit);
            $read = fn() => $cash->service->show($f->reports->posting->student, 2026);
        }
        $before = $this->snapshot($f);
        $this->refuses($read, ConcurrentModificationException::class);
        self::assertSame($before, $this->snapshot($f));
    }

    public function testEveryOriginalPartialReturnNeedsItsOwnGenuineCoverageBeforeThePostingFenceClears(): void
    {
        $f = $this->fixture(split: true);
        $cash = $f->returns->bank->f;
        $s = $f->reports->exchange->f->sis;
        $money = array_map($s->sql->rows(...), ['sis_account_entries', 'sis_journals', 'sis_pell_awards']);
        $context = $f->context();
        $f->confirm($f->review(), $context);
        self::assertTrue($f->context()['current']);
        self::assertSame(
            'program_returned_pending_cod',
            $cash->ledger->load($f->returns->bank->payment)['state']['status']
        );
        $this->refuses(fn() => $f->reports->posting->review(), ConcurrentModificationException::class);
        $input = array_replace($f->input(), ['return_id' => $f->returnIds[1]->value]);
        $context = $f->service->context(
            $f->reports->posting->student,
            2026,
            $f->returns->bank->payment,
            $f->returnIds[1]
        );
        $review = $f->review($input, $context);
        $f->confirm($review, $context, $input);
        $view = $cash->service->show($f->reports->posting->student, 2026);
        self::assertSame('program_returned_cod_reconciled', $view['items'][0]['status']);
        self::assertSame([true, true], array_column(
            $view['items'][0]['program_returns'],
            'cod_reconciliation_current'
        ));
        self::assertSame($money, array_map($s->sql->rows(...), ['sis_account_entries', 'sis_journals',
            'sis_pell_awards']));
        self::assertNotNull($f->reports->posting->review());
    }

    public static function finalChanges(): array
    {
        return ['mandatory audit' => ['audit'], 'resolve authority' => ['duty'], 'federal acceptance' => ['peer'],
            'decision date' => ['date']];
    }

    #[DataProvider('finalChanges')]
    public function testRequiredFinalAuditAndCurrentSourceFencesRollbackBothResolutionAndNestedFacts(string $mode): void
    {
        $f = $this->fixture();
        $audit = new class ($f, $mode) implements AuditTrail {
            public function __construct(private PellReturnCodFixture $f, private string $mode)
            {
            }
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                if ($action !== 'pell_return_cod.recorded') {
                    return;
                }
                if ($this->mode === 'audit') {
                    throw new \RuntimeException('Fictional mandatory audit failure.');
                }
                if ($this->mode === 'duty') {
                    $this->f->reports->exchange->f->grant('sis:aid:exchange:resolve', false);
                } elseif ($this->mode === 'date') {
                    $s = $this->f->reports->exchange->f->sis;
                    $s->clock->time = $s->clock->time->modify('+1 day');
                } else {
                    $this->f->reports->respond($this->f->accepted, 'C', previous: 1, handoff: false);
                }
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
        };
        $f->service = $f->make($audit);
        $context = $f->context();
        $review = $f->review();
        $before = $this->snapshot($f);
        $this->refuses(fn() => $f->confirm($review, $context), match ($mode) {
            'audit' => \RuntimeException::class, 'duty' => AccessDeniedException::class,
            default => ConcurrentModificationException::class,
        });
        self::assertSame($before, $this->snapshot($f));
    }
}
