<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Aid\Service\PellFederalFence;
use Domain\Audit\Repository\AuditTrail;
use Domain\Aid\ValueObject\PellWebReconciliationRules;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Tests\Support\PellReturnCodFixture;
use Tests\Support\PellWebCheckpointFixture;

final class PellWebReconciliationTest extends TestCase
{
    private array $fixtures = [];

    private function fixture(bool $reported = false, bool $zeroNet = true): PellReturnCodFixture
    {
        require_once dirname(__DIR__) . '/Support/PellReturnCodFixture.php';
        require_once dirname(__DIR__) . '/Support/PellWebCheckpointFixture.php';
        $f = new PellReturnCodFixture(reported: $reported, zeroNet: $zeroNet);
        $this->fixtures[] = $f;
        return $f;
    }

    protected function tearDown(): void
    {
        foreach ($this->fixtures as $f) {
            $f->reports->exchange->close();
        }
    }

    private function observe(
        PellReturnCodFixture $f,
        int $minor = 0,
        ?int $previous = 1,
        int $sequence = 66,
        string $code = 'A',
        ?callable $change = null
    ): EntityId {
        $e = $f->reports->exchange;
        $origin = $f->reports->origin;
        $version = $e->f->ledger->load($origin)['version'];
        $e->f->sis->clock->time = $e->f->sis->clock->time->modify('+1 second');
        $bytes = PellWebCheckpointFixture::responseFor($e, $origin, $minor, $sequence, $previous, $code);
        $reason = 'Fictional genuine independent web checkpoint, separately reconciled.';
        $review = $e->service->reviewResponse(
            $origin,
            $version,
            $change === null ? $bytes : $change($bytes),
            ['received_on' => $e->f->sis->clock->now()->format('Y-m-d'),
                'reference' => 'FICTIONAL.ACTUAL.INDEPENDENT.WEB', 'source_qualified' => true, 'qualified' => true],
            $reason,
            web: true
        );
        $e->service->confirm(
            $origin,
            $version,
            $review['input'],
            $reason,
            new EntityId($review['operation_id']),
            $review['review_token']
        );
        return new EntityId($review['input']['file_id']);
    }

    private function input(PellReturnCodFixture $f, EntityId $web, ?string $previous = null, int $school = 1): array
    {
        $parent = $f->reports->posting->p->ledger->load($f->reports->posting->award);
        return ['kind' => 'reconcile_web', 'web_id' => $web->value, 'previous_id' => $previous,
            'credit_ids' => array_column($parent['definition']['financial_actions'], 'id'),
            'last_school_sequence' => $school, 'reference' => 'FICTIONAL.COMPLETE.ORIGINAL.EXTERNAL.HISTORY',
            ...array_fill_keys(PellWebReconciliationRules::FLAGS, true)];
    }

    private function reconcile(PellReturnCodFixture $f, array $input): array
    {
        $e = $f->reports->exchange;
        $origin = $f->reports->origin;
        $version = $e->f->ledger->load($origin)['version'];
        $reason = 'Fictional independently qualified complete original history and genuine zero net.';
        $review = $e->service->review($origin, $version, $input, $reason);
        self::assertArrayNotHasKey('basis', $review['proposal']['action']);
        self::assertArrayNotHasKey('reduction_events', $review['proposal']['action']['preview']);
        $saved = $e->service->confirm(
            $origin,
            $version,
            $input,
            $reason,
            new EntityId($review['operation_id']),
            $review['review_token']
        );
        self::assertSame($saved, $e->service->confirm(
            $origin,
            $version,
            $input,
            $reason,
            new EntityId($review['operation_id']),
            $review['review_token']
        ));
        return $saved;
    }

    public function testGenuineExternalZeroBeforeLocalReportingReconcilesReturnWithoutInventedMoney(): void
    {
        $f = $this->fixture();
        $e = $f->reports->exchange;
        $before = array_map($e->f->sis->sql->rows(...), ['sis_account_entries', 'sis_journals', 'sis_pell_awards']);
        self::assertCount(1, $e->f->sis->sql->rows('sis_federal_exchanges'));
        $web = $this->observe($f);
        $e->f->grant('sis:person:ssn:read', false);
        $this->reconcile($f, $this->input($f, $web));
        self::assertSame('web_reconciled', $e->service->show($f->reports->origin)['status']);
        self::assertTrue($e->service->show($f->reports->origin)['web_reconciliation_current']);
        $parent = $f->reports->posting->p->ledger->load($f->reports->posting->award);
        self::assertFalse((new PellFederalFence($e->f->ledger))->hasExceptions($parent));
        $f->accepted = $web;
        $context = $f->context();
        self::assertSame($web->value, $context['choices'][0]['file_id']);
        self::assertSame('web', $context['choices'][0]['source_kind']);
        self::assertSame(0, $context['choices'][0]['amount_minor']);
        $f->confirm($f->review(), $context);
        self::assertTrue($f->context()['current']);
        self::assertNotNull($f->reports->posting->review());
        self::assertSame($before, array_map($e->f->sis->sql->rows(...), ['sis_account_entries', 'sis_journals',
            'sis_pell_awards']));
        self::assertCount(1, $e->f->sis->sql->rows('sis_federal_exchanges'));
    }

    public function testNextSchoolReportUsesItsOwnCounterAndTheActualWebPreviousCheckpoint(): void
    {
        $f = $this->fixture();
        $web = $this->observe($f);
        $this->reconcile($f, $this->input($f, $web));
        $f->reports->exchange->f->sis->clock->time = $f->reports->exchange->f->sis->clock->time->modify('+1 second');
        $facts = $f->reports->facts($web->value);
        $version = $f->reports->posting->p->ledger->load($f->reports->posting->award)['version'];
        $review = $f->reports->review($facts);
        $p = $review['proposal']['action']['preview']['disbursement'];
        self::assertSame(2, $p['sequence']);
        self::assertSame(66, $p['previous_sequence']);
        self::assertSame(0, $p['amount_minor']);
        $file = new EntityId($f->reports->confirm($review, $facts, $version)['id']);
        $f->reports->respond($file, previous: 66);
        $f->accepted = $file;
        $context = $f->context();
        $f->confirm($f->review(), $context);
        self::assertTrue($f->context()['current']);
        self::assertNotNull($f->reports->posting->review());
    }

    private function snapshot(PellReturnCodFixture $f): array
    {
        return array_map($f->reports->exchange->f->sis->sql->rows(...), ['sis_history_events', 'sis_history_streams',
            'sis_history_operations', 'sis_federal_exchanges', 'sis_pell_awards', 'sis_account_entries', 'sis_journals',
            'sis_access_user_permissions']);
    }

    private function refuses(callable $work, string $class = \InvalidArgumentException::class): void
    {
        try {
            $work();
        } catch (\Throwable $error) {
            self::assertInstanceOf($class, $error);
            return;
        }
        self::fail('An invalid independent financial checkpoint was accepted.');
    }

    public function testSchoolAndWebCountersFollowActualProcessingLinksRatherThanNumericSort(): void
    {
        $f = $this->fixture(reported: true, zeroNet: false);
        $previous = $f->accepted;
        $web = $this->observe($f, 10000, 2);
        $this->reconcile($f, $this->input($f, $web, $previous->value, 2));
        $f->reports->exchange->f->sis->clock->time = $f->reports->exchange->f->sis->clock->time->modify('+1 second');
        $facts = $f->reports->facts($web->value);
        $version = $f->reports->posting->p->ledger->load($f->reports->posting->award)['version'];
        $review = $f->reports->review($facts);
        self::assertSame(3, $review['proposal']['action']['preview']['disbursement']['sequence']);
        self::assertSame(66, $review['proposal']['action']['preview']['disbursement']['previous_sequence']);
        $file = new EntityId($f->reports->confirm($review, $facts, $version)['id']);
        $f->reports->respond($file, previous: 66);
        $parent = $f->reports->posting->p->ledger->load($f->reports->posting->award);
        $peers = (new PellFederalFence($f->reports->exchange->f->ledger))->inspect($parent);
        // Reverse arrival enumeration deliberately; only genuine predecessor links establish processing order.
        $chain = \Domain\Aid\Service\PellFederalReportChain::group(array_reverse($peers), $facts, '2027-01-06');
        self::assertSame([1, 2, 66, 3], array_column($chain['items'], 'sequence'));
        self::assertSame(4, $chain['next_sequence']);
        self::assertSame(3, $chain['last_accepted']);
    }

    public static function unsafeSources(): array
    {
        return [['amount'], ['corrected'], ['unknown_actual'], ['unknown_amount'], ['unknown_previous'], ['date'],
            ['counter'], ['foreign_credit'], ['missing_previous'], ['unqualified']];
    }

    #[DataProvider('unsafeSources')]
    public function testUnknownCorrectedForeignAndUnqualifiedFactsCannotEstablishFinancialAcceptance(string $mode): void
    {
        $f = $this->fixture();
        $change = match ($mode) {
            'unknown_actual' => static fn(string $b): string => preg_replace(
                '~<DisbursementReleaseIndicator>.*?</DisbursementReleaseIndicator>~',
                '', $b
            ),
            'unknown_amount' => static fn(string $b): string => preg_replace(
                '~<DisbursementAmount>.*?</DisbursementAmount>~',
                '', $b
            ),
            'unknown_previous' => static fn(string $b): string => preg_replace(
                '~<PreviousSequenceNumber>.*?</PreviousSequenceNumber>~',
                '',
                $b
            ),
            'date' => static fn(string $b): string => str_replace(
                '<DisbursementDate>2027-01-06',
                '<DisbursementDate>2027-01-05', $b
            ),
            default => null,
        };
        $web = $this->observe(
            $f,
            $mode === 'amount' ? 100 : 0,
            code: $mode === 'corrected' ? 'C' : 'A',
            change: $change
        );
        $input = $this->input($f, $web);
        if ($mode === 'counter') {
            $input['last_school_sequence'] = 2;
        } elseif ($mode === 'foreign_credit') {
            $input['credit_ids'] = [EntityId::generate()->value];
        } elseif ($mode === 'missing_previous') {
            $input['previous_id'] = EntityId::generate()->value;
        } elseif ($mode === 'unqualified') {
            $input['net_qualified'] = false;
        }
        $before = $this->snapshot($f);
        $e = $f->reports->exchange;
        $this->refuses(fn() => $e->service->review(
            $f->reports->origin,
            $e->f->ledger->load($f->reports->origin)['version'],
            $input,
            'Fictional private invalid mapping.'
        ));
        self::assertSame($before, $this->snapshot($f));
        self::assertSame('web_review_required', $e->service->show($f->reports->origin)['status']);
    }

    public function testLaterKnownWebCheckpointAndRevokedResolutionDutyCannotClearPendingEvidence(): void
    {
        $f = $this->fixture();
        $web = $this->observe($f);
        $later = $this->observe($f, previous: 66, sequence: 67);
        $e = $f->reports->exchange;
        $version = $e->f->ledger->load($f->reports->origin)['version'];
        $input = $this->input($f, $web);
        $this->refuses(fn() => $e->service->review(
            $f->reports->origin,
            $version,
            $input,
            'Fictional older checkpoint cannot be current.'
        ));
        $input = $this->input($f, $later);
        $review = $e->service->review(
            $f->reports->origin,
            $version,
            $input,
            'Fictional qualified current external boundary.'
        );
        $e->f->grant('sis:aid:exchange:resolve', false);
        $before = $this->snapshot($f);
        $this->refuses(fn() => $e->service->confirm(
            $f->reports->origin,
            $version,
            $input,
            'Fictional qualified current external boundary.',
            new EntityId($review['operation_id']),
            $review['review_token']
        ), AccessDeniedException::class);
        self::assertSame($before, $this->snapshot($f));
    }


    public function testLateOlderCorrectionIsReconciledAgainstTheGenuineLaterAcceptedBoundary(): void
    {
        $f = $this->fixture();
        $web = $this->observe($f, previous: 66, sequence: 67);
        $input = $this->input($f, $web);
        $this->reconcile($f, $input);
        $f->accepted = $web;
        $context = $f->context();
        $review = $f->review();
        $saved = $f->confirm($review, $context);
        self::assertNotNull($f->reports->posting->review());
        $this->observe($f, code: 'C');
        self::assertFalse($f->context()['current']);
        $this->refuses(fn() => $f->reports->posting->review(), ConcurrentModificationException::class);
        $this->reconcile($f, $input);
        self::assertTrue($f->context()['current']);
        self::assertSame($saved, $f->confirm($review, $context));
        self::assertNotNull($f->reports->posting->review());
        $root = $f->reports->exchange->f->ledger->load($f->reports->origin);
        self::assertSame('C', $root['state']['web_responses'][1]['result']['records'][4]['code']);
        self::assertCount(2, $root['state']['web_reconciliations']);
        self::assertCount(1, $f->reports->exchange->service->show($f->reports->origin)['web_checkpoints']);
    }

    public static function sameCounterConflicts(): array
    {
        return [['C', 0], ['A', 100]];
    }

    #[DataProvider('sameCounterConflicts')]
    public function testConflictingSameSequenceEvidenceCannotBeOverriddenByAnOlderAcceptedResponse(
        string $code,
        int $minor
    ): void {
        $f = $this->fixture();
        $web = $this->observe($f);
        $this->observe($f, $minor, code: $code);
        $e = $f->reports->exchange;
        $before = $this->snapshot($f);
        $this->refuses(fn() => $e->service->review(
            $f->reports->origin,
            5,
            $this->input($f, $web),
            'Fictional contradictory same-counter source.'
        ));
        self::assertSame($before, $this->snapshot($f));
    }

    public function testCompetingConfirmationsAndExpiredHistoricalReceiptsKeepIndependentCurrentAuthority(): void
    {
        $f = $this->fixture();
        $web = $this->observe($f);
        $input = $this->input($f, $web);
        $e = $f->reports->exchange;
        $reason = 'Fictional competing qualified web confirmations.';
        $a = $e->service->review($f->reports->origin, 4, $input, $reason);
        $b = $e->service->review($f->reports->origin, 4, $input, $reason);
        $saved = $e->service->confirm(
            $f->reports->origin,
            4,
            $input,
            $reason,
            new EntityId($a['operation_id']),
            $a['review_token']
        );
        $this->refuses(fn() => $e->service->confirm(
            $f->reports->origin,
            4,
            $input,
            $reason,
            new EntityId($b['operation_id']),
            $b['review_token']
        ), ConcurrentModificationException::class);
        $e->f->sis->clock->time = $e->f->sis->clock->time->modify('+2 days');
        $e->f->pell->institution->settings = [];
        self::assertSame($saved, $e->service->confirm(
            $f->reports->origin,
            4,
            $input,
            $reason,
            new EntityId($a['operation_id']),
            $a['review_token']
        ));
        $e->f->grant('sis:aid:exchange:resolve', false);
        $this->refuses(fn() => $e->service->confirm(
            $f->reports->origin,
            4,
            $input,
            $reason,
            new EntityId($a['operation_id']),
            $a['review_token']
        ), AccessDeniedException::class);
    }

    public function testPrivateInvalidWebQualificationStaysOutOfExceptionArguments(): void
    {
        $f = $this->fixture();
        $web = $this->observe($f);
        $input = $this->input($f, $web);
        $input['reference'] = 'FICTIONAL.PRIVATE.WEB.FINANCIAL.SENTINEL';
        $input['net_qualified'] = false;
        $e = $f->reports->exchange;
        $before = ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');
        try {
            try {
                $e->service->review($f->reports->origin, 4, $input, $input['reference']);
                self::fail('An unqualified private checkpoint was accepted.');
            } catch (\InvalidArgumentException $error) {
                self::assertStringNotContainsString(
                    $input['reference'],
                    json_encode($error->getTrace(), JSON_THROW_ON_ERROR)
                );
            }
        } finally {
            ini_set('zend.exception_ignore_args', $before);
        }
    }

    public static function finalRaces(): array
    {
        return [['audit'], ['duty'], ['web'], ['financial']];
    }

    #[DataProvider('finalRaces')]
    public function testMandatoryAuditAndFinalAuthorityWebAndFinancialRacesRollBackEveryCoupledFact(string $mode): void
    {
        $f = $this->fixture();
        $web = $this->observe($f);
        $e = $f->reports->exchange;
        $input = $this->input($f, $web);
        $reason = 'Fictional final independent web qualification.';
        $audit = new class ($f, $web, $mode) implements AuditTrail {
            public bool $active = false;
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
            public function __construct(private PellReturnCodFixture $f, private EntityId $web, private string $mode)
            {
            }
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                if (!$this->active || $action !== 'federal_exchange.action_recorded') {
                    return;
                }
                $this->active = false;
                $e = $this->f->reports->exchange;
                if ($this->mode === 'audit') {
                    throw new \RuntimeException('Fictional mandatory financial web audit failure.');
                }
                if ($this->mode === 'duty') {
                    $e->f->grant('sis:aid:exchange:resolve', false);
                } elseif ($this->mode === 'web') {
                    $origin = $this->f->reports->origin;
                    $root = $e->f->ledger->load($origin);
                    $e->f->sis->clock->time = $e->f->sis->clock->time->modify('+1 second');
                    $r = $e->service->reviewResponse(
                        $origin,
                        $root['version'],
                        PellWebCheckpointFixture::responseFor($e, $origin, 0, 67, 66),
                        ['received_on' => '2027-01-06', 'reference' => 'FICTIONAL.CONCURRENT.WEB',
                        'source_qualified' => true,
                        'qualified' => true],
                        'Fictional concurrent actual web source.',
                        web: true
                    );
                    $e->service->confirm(
                        $origin,
                        $root['version'],
                        $r['input'],
                        'Fictional concurrent actual web source.',
                        new EntityId($r['operation_id']),
                        $r['review_token']
                    );
                } else {
                    $this->f->accepted = $this->web;
                    $c = $this->f->context();
                    $this->f->confirm($this->f->review(), $c);
                    $this->f->reports->posting->save(5000);
                }
            }
        };
        $e->service = $e->make($audit);
        $review = $e->service->review($f->reports->origin, 4, $input, $reason);
        $before = $this->snapshot($f);
        $audit->active = true;
        $this->refuses(fn() => $e->service->confirm(
            $f->reports->origin,
            4,
            $input,
            $reason,
            new EntityId($review['operation_id']),
            $review['review_token']
        ), match ($mode) {
                'audit' => \RuntimeException::class, 'duty' => AccessDeniedException::class,
                default => ConcurrentModificationException::class,
        });
        self::assertSame($before, $this->snapshot($f));
    }


    public function testTheLedgerRejectsAForgedPredecessorEventDespiteMatchingVersionAndStateHash(): void
    {
        $f = $this->fixture();
        $web = $this->observe($f, previous: 66, sequence: 67);
        $this->reconcile($f, $this->input($f, $web));
        $this->observe($f, code: 'C');
        $e = $f->reports->exchange;
        $root = $e->f->ledger->load($f->reports->origin);
        $a = array_intersect_key($root['state']['web_reconciliations'][0], array_flip([
            ...PellWebReconciliationRules::INPUT, 'basis', 'preview']));
        $a['basis']['root'] = \Domain\Aid\Service\PellFederalReportChain::position($root);
        $a['basis']['observations'] = PellWebReconciliationRules::observations($root['state'], 1);
        $clock = $e->f->sis->clock->now();
        self::assertSame('web_reconciled', PellWebReconciliationRules::apply(
            $root['state'],
            $a,
            ['version' => 7, 'on' => $clock->format('Y-m-d'), 'effective_at' => $clock->format(DATE_ATOM)]
        )['status']);
        $a['basis']['root']['event_id'] = EntityId::generate()->value;
        $before = $this->snapshot($f);
        $this->refuses(fn() => $e->f->ledger->record(
            $f->reports->origin,
            $a,
            6,
            str_repeat('a', 64),
            str_repeat('b', 64),
            new \Domain\Shared\EventSourcing\EventContext(
                $e->f->sis->access->actor,
                $clock,
                EntityId::generate(),
                reason: 'Fictional forged predecessor reference.'
            )
        ));
        self::assertSame($before, $this->snapshot($f));
    }

    public static function reads(): array
    {
        return [['file'], ['award']];
    }

    #[DataProvider('reads')]
    public function testReadAuditCannotReturnStaleFinancialSuccessAfterConcurrentActualWebActivity(string $mode): void
    {
        $f = $this->fixture();
        $web = $this->observe($f);
        $this->reconcile($f, $this->input($f, $web));
        $e = $f->reports->exchange;
        $audit = new class ($f, $mode) implements AuditTrail {
            private bool $active = true;
            public function __construct(private PellReturnCodFixture $f, private string $mode)
            {
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                $expected = $this->mode === 'file' ? 'federal_exchange.read' : 'federal_exchange.award_read';
                if (!$this->active || $action !== $expected) {
                    return;
                }
                $this->active = false;
                $e = $this->f->reports->exchange;
                $origin = $this->f->reports->origin;
                $version = $e->f->ledger->load($origin)['version'];
                $e->f->sis->clock->time = $e->f->sis->clock->time->modify('+1 second');
                $r = $e->service->reviewResponse(
                    $origin,
                    $version,
                    PellWebCheckpointFixture::responseFor($e, $origin, 0, 67, 66),
                    ['received_on' => '2027-01-06', 'reference' => 'FICTIONAL.LATER.READ.WEB.SOURCE',
                    'source_qualified' => true,
                    'qualified' => true],
                    'Fictional actual concurrent web observation.',
                    web: true
                );
                $e->service->confirm(
                    $origin,
                    $version,
                    $r['input'],
                    'Fictional actual concurrent web observation.',
                    new EntityId($r['operation_id']),
                    $r['review_token']
                );
            }
        };
        $e->service = $e->make($audit);
        $before = $this->snapshot($f);
        $this->refuses(fn() => $mode === 'file' ? $e->service->show($f->reports->origin)
            : $e->service->forAward($f->reports->posting->student, 2026), ConcurrentModificationException::class);
        self::assertSame($before, $this->snapshot($f));
    }

    public function testDistinctWebCheckpointsShareOneOriginalStreamAndPreserveOriginalReturnCoverage(): void
    {
        $f = $this->fixture();
        $first = $this->observe($f);
        $this->reconcile($f, $this->input($f, $first));
        $f->accepted = $first;
        $context = $f->context();
        $review = $f->review();
        $saved = $f->confirm($review, $context);
        $second = $this->observe($f, previous: 66, sequence: 67);
        self::assertFalse($f->context()['current']);
        $this->reconcile($f, $this->input($f, $second, $first->value));
        self::assertTrue($f->context()['current']);
        self::assertSame($saved, $f->confirm($review, $context));
        $e = $f->reports->exchange;
        $root = $e->f->ledger->load($f->reports->origin);
        $checkpoints = $e->service->show($f->reports->origin)['web_checkpoints'];
        self::assertSame([$first->value, $second->value], array_column($checkpoints, 'id'));
        self::assertSame([$root['id'], $root['id']], array_column($checkpoints, 'origin_id'));
        self::assertSame($second->value, $f->context()['choices'][0]['file_id']);
        self::assertCount(1, $e->f->sis->sql->rows('sis_federal_exchanges'));
        $e->f->sis->clock->time = $e->f->sis->clock->time->modify('+1 second');
        $facts = $f->reports->facts($second->value);
        $version = $f->reports->posting->p->ledger->load($f->reports->posting->award)['version'];
        $next = $f->reports->review($facts);
        self::assertSame(2, $next['proposal']['action']['preview']['disbursement']['sequence']);
        self::assertSame(67, $next['proposal']['action']['preview']['disbursement']['previous_sequence']);
        $file = new EntityId($f->reports->confirm($next, $facts, $version)['id']);
        $f->reports->respond($file, previous: 67);
        self::assertTrue($f->context()['current']);
        self::assertNotNull($f->reports->posting->review());
    }

    public function testLaterCompleteAcceptancePreservesEarlierUnreportedFieldsWithoutInventingTheirValues(): void
    {
        $f = $this->fixture();
        $partial = $this->observe($f, previous: null);
        $e = $f->reports->exchange;
        $this->refuses(fn() => $e->service->review(
            $f->reports->origin,
            4,
            $this->input($f, $partial, school: 0),
            'Fictional omitted previous sequence remains unknown.'
        ));
        $complete = $this->observe($f);
        $this->reconcile($f, $this->input($f, $complete));
        $root = $e->f->ledger->load($f->reports->origin);
        self::assertNull($root['state']['web_responses'][0]['result']['checkpoint']['previous_sequence']);
        self::assertSame(1, $root['state']['web_responses'][1]['result']['checkpoint']['previous_sequence']);
        self::assertSame($complete->value, $e->service->show($f->reports->origin)['web_checkpoints'][0]['id']);
        self::assertCount(1, $e->f->sis->sql->rows('sis_federal_exchanges'));
    }
}
