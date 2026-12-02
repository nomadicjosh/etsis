<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Aid\Service\PellFederalFence;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\PellFederalRetryFixture;

final class PellFederalRetryTest extends TestCase
{
    private array $fixtures = [];

    private function fixture(): PellFederalRetryFixture
    {
        require_once dirname(__DIR__) . '/Support/PellFederalRetryFixture.php';
        $f = new PellFederalRetryFixture();
        $this->fixtures[] = $f;
        return $f;
    }

    protected function tearDown(): void
    {
        foreach ($this->fixtures as $f) {
            $f->f->exchange->close();
        }
    }

    private function parent(PellFederalRetryFixture $f): array
    {
        return $f->f->posting->p->ledger->load($f->f->posting->award);
    }

    private function snapshot(PellFederalRetryFixture $f): array
    {
        return array_map($f->f->exchange->f->sis->sql->rows(...), ['sis_history_events', 'sis_history_streams',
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
        self::fail('An invalid retry resolution succeeded.');
    }

    public function testReviewedResolutionPreservesBothActualOutcomesAndReleasesOnlyTheKnownPostingException(): void
    {
        $f = $this->fixture();
        $e = $f->f->exchange;
        $fence = new PellFederalFence($e->f->ledger);
        self::assertTrue($fence->hasExceptions($this->parent($f)));
        $this->refuses(fn() => $f->f->posting->review(), ConcurrentModificationException::class);
        $before = $this->snapshot($f);
        $review = $f->review();
        self::assertSame($before, $this->snapshot($f));
        self::assertArrayNotHasKey('basis', $review['proposal']['action']);
        $rejected = $e->f->ledger->load($f->rejected);
        $accepted = $e->f->ledger->load($f->accepted);
        $money = [$e->f->sis->sql->rows('sis_account_entries'), $e->f->sis->sql->rows('sis_journals')];
        $saved = $f->confirm($review);
        self::assertSame($saved, $f->confirm($review));
        $after = $e->f->ledger->load($f->rejected);
        self::assertSame('resolved_retry', $after['state']['status']);
        self::assertSame($rejected['state']['responses'], $after['state']['responses']);
        self::assertSame($accepted, $e->f->ledger->load($f->accepted));
        self::assertFalse($fence->hasExceptions($this->parent($f)));
        self::assertSame($money, [$e->f->sis->sql->rows('sis_account_entries'), $e->f->sis->sql->rows('sis_journals')]);
        self::assertTrue($e->service->show($f->rejected)['retry_resolution_current']);
        self::assertNotNull($f->f->posting->review());
        $this->refuses(fn() => $f->review());
    }

    public function testUnknownSelfOrUnqualifiedAcceptanceCannotResolveARejection(): void
    {
        $f = $this->fixture();
        $before = $this->snapshot($f);
        foreach (
            [['accepted_id' => EntityId::generate()->value], ['accepted_id' => $f->rejected->value],
            ['accepted_id' => $f->f->origin->value], ['retry_qualified' => false],
                ['inventory_qualified' => false]] as $change
        ) {
            $this->refuses(fn() => $f->review(array_replace($f->input(), $change)));
        }
        self::assertSame($before, $this->snapshot($f));
    }

    public function testExactAcceptedReceiptSurvivesLaterSourcesAndExpiryButRequiresCurrentResolutionAuthority(): void
    {
        $f = $this->fixture();
        $review = $f->review();
        $saved = $f->confirm($review);
        $f->f->posting->p->institution->settings = [];
        $s = $f->f->exchange->f->sis;
        $s->clock->time = $s->clock->time->modify('+2 days');
        $before = $this->snapshot($f);
        self::assertSame($saved, $f->confirm($review));
        self::assertSame($before, $this->snapshot($f));
        $f->f->exchange->f->grant('sis:aid:exchange:resolve', false);
        $this->refuses(fn() => $f->confirm($review), AccessDeniedException::class);
    }

    public function testLaterContradictoryPeerEvidenceReactivatesThePostingFenceWithoutErasingTheResolution(): void
    {
        $f = $this->fixture();
        $f->confirm($f->review());
        $e = $f->f->exchange;
        $old = $e->f->ledger->load($f->rejected)['state']['retry_resolutions'];
        $f->f->respond($f->accepted, 'C', handoff: false);
        self::assertFalse($e->service->show($f->rejected)['retry_resolution_current']);
        self::assertTrue((new PellFederalFence($e->f->ledger))->hasExceptions($this->parent($f)));
        self::assertSame($old, $e->f->ledger->load($f->rejected)['state']['retry_resolutions']);
        $this->refuses(fn() => $f->f->posting->review(), ConcurrentModificationException::class);
        $this->refuses(fn() => $f->review());
    }

    public function testCompetingResolutionsCannotCreateASecondDecisionAndAPendingNewReportNeedsReview(): void
    {
        $f = $this->fixture();
        $one = $f->review();
        $two = $f->review();
        $f->confirm($one);
        $before = $this->snapshot($f);
        $this->refuses(fn() => $f->confirm($two), ConcurrentModificationException::class);
        self::assertSame($before, $this->snapshot($f));
        $e = $f->f->exchange;
        $e->f->sis->clock->time = $e->f->sis->clock->time->modify('+1 second');
        $facts = $f->f->facts($f->accepted->value);
        $p = $f->f->posting;
        $f->f->confirm($f->f->review($facts), $facts, $p->p->ledger->load($p->award)['version']);
        self::assertFalse($e->service->show($f->rejected)['retry_resolution_current']);
        $this->refuses(fn() => $f->review());
    }

    public function testRequiredSourceAuditAndPrivateArgumentRedactionRemainEnforcedWithoutSsnRead(): void
    {
        $f = $this->fixture();
        $e = $f->f->exchange;
        $e->f->grant('sis:person:ssn:read', false);
        self::assertNotNull($f->review());
        $previous = ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');
        try {
            $input = $f->input();
            $input['reference'] = 'FICTIONAL.PRIVATE.RETRY.RESOLUTION.SENTINEL';
            $input['retry_qualified'] = false;
            try {
                $f->review($input);
                self::fail('An unqualified private resolution succeeded.');
            } catch (\InvalidArgumentException $error) {
                self::assertStringNotContainsString($input['reference'], json_encode(
                    $error->getTrace(),
                    JSON_THROW_ON_ERROR
                ));
            }
        } finally {
            ini_set('zend.exception_ignore_args', $previous);
        }
        $audit = new class implements AuditTrail {
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                if ($action === 'federal_exchange.retry_source_read') {
                    throw new \RuntimeException('Fictional audit failure.');
                }
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
        };
        $e->service = $e->make($audit);
        $before = $this->snapshot($f);
        $this->refuses(fn() => $f->review(), \RuntimeException::class);
        self::assertSame($before, $this->snapshot($f));
    }

    public function testChangedAcceptedEvidenceCanBeIndependentlyReviewedAgain(): void
    {
        $f = $this->fixture();
        $f->confirm($f->review());
        $e = $f->f->exchange;
        $old = $e->f->ledger->load($f->rejected)['state']['retry_resolutions'];
        $e->action($f->accepted, 3, ['kind' => 'transfer', 'occurred_on' => '2027-01-06',
            'reference' => 'FICTIONAL.LATE.ORIGINAL.TRANSFER.EVIDENCE', 'qualified' => true]);
        self::assertFalse($e->service->show($f->rejected)['retry_resolution_current']);
        self::assertTrue((new PellFederalFence($e->f->ledger))->hasExceptions($this->parent($f)));
        $f->confirm($f->review(), version: 4);
        $new = $e->f->ledger->load($f->rejected)['state']['retry_resolutions'];
        self::assertCount(2, $new);
        self::assertSame($old[0], $new[0]);
        self::assertTrue($e->service->show($f->rejected)['retry_resolution_current']);
        self::assertFalse((new PellFederalFence($e->f->ledger))->hasExceptions($this->parent($f)));
    }

    public function testAConcurrentNewPeerDuringPrivateReadRollsBackBothNewLinks(): void
    {
        $f = $this->fixture();
        $f->confirm($f->review());
        $audit = new class ($f) implements AuditTrail {
            public function __construct(private PellFederalRetryFixture $f)
            {
            }
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                if ($action !== 'federal_exchange.read') {
                    return;
                }
                $e = $this->f->f->exchange;
                $e->f->sis->clock->time = $e->f->sis->clock->time->modify('+1 second');
                $facts = $this->f->f->facts($this->f->accepted->value);
                $p = $this->f->f->posting;
                $this->f->f->confirm(
                    $this->f->f->review($facts),
                    $facts,
                    $p->p->ledger->load($p->award)['version']
                );
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
        };
        $before = $this->snapshot($f);
        $service = $f->f->exchange->make($audit);
        $this->refuses(fn() => $service->show($f->rejected), ConcurrentModificationException::class);
        self::assertSame($before, $this->snapshot($f));
    }

    public function testActualNetReductionsCannotBeResolvedAgainstAnEarlierLargerAcceptedRetry(): void
    {
        $f = $this->fixture();
        require_once dirname(__DIR__) . '/Support/PellCashProgramReturnFixture.php';
        require_once dirname(__DIR__) . '/Support/PellCashPaymentFixture.php';
        require_once dirname(__DIR__) . '/Support/PellCashRestorationFixture.php';
        $p = $f->f->posting;
        $cash = new \Tests\Support\PellCashPaymentFixture($p);
        $input = $cash->input();
        $version = $p->p->ledger->load($p->award)['version'];
        $paid = $cash->confirm($cash->review($input), $input, version: $version);
        $bank = new \Tests\Support\PellCashRestorationFixture($cash, new EntityId($paid['id']));
        $return = new \Tests\Support\PellCashProgramReturnFixture($bank);
        $version = $p->p->ledger->load($p->award)['version'];
        $return->confirm($return->review(), $return->input(), award: $version);
        $before = $this->snapshot($f);
        $this->refuses(fn() => $f->review(), ConcurrentModificationException::class);
        self::assertSame($before, $this->snapshot($f));
        self::assertSame('review_required', $f->f->exchange->service->show($f->rejected)['status']);
        $e = $f->f->exchange;
        $e->f->sis->clock->time = $e->f->sis->clock->time->modify('+1 second');
        $facts = $f->f->facts($f->accepted->value);
        $version = $p->p->ledger->load($p->award)['version'];
        $adjustment = $f->f->confirm($f->f->review($facts), $facts, $version);
        $adjusted = new EntityId($adjustment['id']);
        $f->f->respond($adjusted, previous: 1);
        $review = $f->review();
        $preview = $review['proposal']['action']['preview'];
        self::assertSame(20000, $preview['accepted_amount_minor']);
        self::assertSame(15000, $preview['amount_minor']);
        self::assertSame(2, $preview['current_sequence']);
        self::assertSame($adjusted->value, $preview['current_id']);
        $f->confirm($review);
        self::assertTrue($e->service->show($f->rejected)['retry_resolution_current']);
    }

    public static function finalChanges(): array
    {
        return ['mandatory audit' => ['audit'], 'resolution duty' => ['duty'], 'accepted peer changes' => ['peer']];
    }

    #[DataProvider('finalChanges')]
    public function testFinalAuditOrPeerChangesRollbackResolutionAndAnyNestedDecision(string $mode): void
    {
        $f = $this->fixture();
        $audit = new class ($f, $mode) implements AuditTrail {
            public function __construct(private PellFederalRetryFixture $f, private string $mode)
            {
            }
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                if ($action !== 'federal_exchange.action_recorded') {
                    return;
                }
                if ($this->mode === 'audit') {
                    throw new \RuntimeException('Fictional required audit failure.');
                }
                if ($this->mode === 'duty') {
                    $this->f->f->exchange->f->grant('sis:aid:exchange:resolve', false);
                    return;
                }
                $e = $this->f->f->exchange;
                // A late real transfer observation invalidates the exact accepted peer position.
                $other = $e->make();
                $input = ['kind' => 'transfer', 'occurred_on' => '2027-01-06',
                    'reference' => 'FICTIONAL.LATE.ACTUAL.TRANSFER.OBSERVATION', 'qualified' => true];
                $r = $other->review($this->f->accepted, 3, $input, 'Fictional new peer evidence.');
                $other->confirm(
                    $this->f->accepted,
                    3,
                    $input,
                    'Fictional new peer evidence.',
                    new EntityId($r['operation_id']),
                    $r['review_token']
                );
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
        };
        $f->f->exchange->service = $f->f->exchange->make($audit);
        $review = $f->review();
        $before = $this->snapshot($f);
        $this->refuses(fn() => $f->confirm($review), $mode === 'audit' ? \RuntimeException::class :
            ($mode === 'duty' ? AccessDeniedException::class : ConcurrentModificationException::class));
        self::assertSame($before, $this->snapshot($f));
    }
}
