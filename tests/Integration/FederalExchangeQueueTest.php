<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Aid\ValueObject\FederalExchangeQueue;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\FederalExchangeFixture;

final class FederalExchangeQueueTest extends TestCase
{
    private array $fixtures = [];

    private function fixture(): FederalExchangeFixture
    {
        require_once dirname(__DIR__) . '/Support/FederalExchangeFixture.php';
        $f = new FederalExchangeFixture();
        $this->fixtures[] = $f;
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
        } catch (\Throwable $e) {
            self::assertInstanceOf($type, $e);
            return;
        }
        self::fail('An unsafe exchange queue read succeeded.');
    }

    public function testEveryCurrentReadDutyIsRequiredEvenWhenTheReleaseYearHasNoFiles(): void
    {
        $f = $this->fixture();
        self::assertSame(
            ['items' => [], 'year' => 2027, 'filter' => 'pending', 'next_after' => null],
            $f->service->worklist(2027, 'pending')
        );
        foreach (FederalExchangeQueue::DUTIES as $duty) {
            $f->f->grant($duty, false);
            $this->refuses(fn() => $f->service->worklist(2027, 'pending'), AccessDeniedException::class);
            $f->f->grant($duty, true);
        }
        $this->refuses(fn() => $f->service->worklist(1999, 'pending'), \InvalidArgumentException::class);
        $this->refuses(fn() => $f->service->worklist(null, 'unqualified'), \InvalidArgumentException::class);
        $this->refuses(
            fn() => \Domain\Aid\ValueObject\PellAwardYearCatalog::requireAuthorization(2027),
            \InvalidArgumentException::class
        );
    }

    public function testCuratedActualFileQueueDoesNotNeedSsnOrSubmitAuthorityOrExposeWireOrFinancialData(): void
    {
        $f = $this->fixture();
        $file = new EntityId($f->prepare()['id']);
        $s = $f->f->sis;
        $events = $s->sql->rows('sis_history_events');
        $money = [$s->sql->rows('sis_student_accounts'), $s->sql->rows('sis_journals')];
        foreach (['sis:person:ssn:read', 'sis:aid:exchange:submit', 'sis:aid:exchange:resolve'] as $duty) {
            $f->f->grant($duty, false);
        }
        $queue = $f->service->worklist(2026, 'pending');
        self::assertCount(1, $queue['items']);
        $item = $queue['items'][0];
        self::assertSame($file->value, $item['id']);
        self::assertSame('handoff', $item['queue_kind']);
        self::assertSame($f->f->award['student_id'], $item['student_id']);
        self::assertNotSame('', $item['student']['name']);
        self::assertNotSame('', $item['student']['institutional_id']);
        foreach (
            ['000001234', '2005-03-19', 'PRIVATE', 'CommonRecord', 'sha256', 'amount_minor',
            'preview', 'wire', 'credit_ids', 'reference', 'source_hash', 'owner_id', 'ssn_last_four'] as $private
        ) {
            self::assertStringNotContainsString($private, json_encode($queue, JSON_THROW_ON_ERROR));
        }
        self::assertSame($events, $s->sql->rows('sis_history_events'));
        self::assertSame($money, [$s->sql->rows('sis_student_accounts'), $s->sql->rows('sis_journals')]);
        self::assertCount(1, array_filter($s->sql->rows('sis_audit'), static fn(array $row): bool =>
            $row['action'] === 'federal_exchange.queue_read'));
    }

    public function testActualHandoffTransferReceiptAndAcceptanceRemainDistinctQueueWork(): void
    {
        $f = $this->fixture();
        $file = new EntityId($f->prepare()['id']);
        $f->action($file, 1, ['kind' => 'handoff', 'qualified' => true]);
        self::assertSame('transfer', $f->service->worklist(null, 'pending')['items'][0]['queue_kind']);
        $f->action($file, 2, ['kind' => 'transfer', 'occurred_on' => '2026-12-21',
            'reference' => 'FICTIONAL.PRIVATE.TRANSFER', 'qualified' => true]);
        self::assertSame('response', $f->service->worklist(2026, 'response')['items'][0]['queue_kind']);
        foreach (['received', 'matched'] as $outcome) {
            $version = $f->service->show($file)['version'];
            $r = $f->service->reviewResponse(
                $file,
                $version,
                $f->response($file, $outcome),
                $f->responseFacts(),
                'Fictional actual queue response.'
            );
            $f->service->confirm(
                $file,
                $version,
                $r['input'],
                'Fictional actual queue response.',
                new EntityId($r['operation_id']),
                $r['review_token']
            );
            $queue = $f->service->worklist(2026, 'all');
            self::assertSame($outcome === 'received' ? 'response' : 'recorded', $queue['items'][0]['queue_kind']);
        }
        self::assertSame([], $f->service->worklist(2026, 'pending')['items']);
        self::assertCount(1, $f->service->worklist(2026, 'recorded')['items']);
    }

    public function testCursorFollowsScannedCandidatesWhenTheFirstFilteredPageHasNoMatches(): void
    {
        $f = $this->fixture();
        for ($index = 0; $index < 11; $index++) {
            $f->f->sis->clock->time = $f->f->sis->clock->time->modify('+1 second');
            $file = new EntityId($f->prepare(version: $index + 1)['id']);
            if ($index < 10) {
                $f->action($file, 1, $f->release());
            }
        }
        $events = $f->f->sis->sql->rows('sis_history_events');
        $first = $f->service->worklist(2026, 'pending');
        self::assertSame([], $first['items']);
        self::assertNotNull($first['next_after']);
        $last = $f->service->worklist(2026, 'pending', new EntityId($first['next_after']));
        self::assertSame($file->value, $last['items'][0]['id']);
        self::assertNull($last['next_after']);
        $all = $f->service->worklist(2026, 'all');
        self::assertCount(10, $all['items']);
        self::assertSame($all['items'][9]['id'], $all['next_after']);
        self::assertSame($events, $f->f->sis->sql->rows('sis_history_events'));
        self::assertSame([], $f->service->worklist(2027, 'all')['items']);
    }

    public function testProjectionStatusCannotBecomeAnAuthoritativeFilteredOutcome(): void
    {
        $f = $this->fixture();
        $file = new EntityId($f->prepare()['id']);
        $s = $f->f->sis;
        $s->sql->update('sis_federal_exchanges', ['status' => 'accepted'], ['id' => $file->value]);
        $events = $s->sql->rows('sis_history_events');
        $this->refuses(fn() => $f->service->worklist(2026, 'recorded'), CorruptHistoryException::class);
        self::assertSame($events, $s->sql->rows('sis_history_events'));
    }

    public function testRequiredAuditAuthorityAndRealFileChangesFenceTheWholeQueueReadAtomically(): void
    {
        foreach (['audit', 'authority', 'source'] as $change) {
            $f = $this->fixture();
            $file = new EntityId($f->prepare()['id']);
            $audit = $this->createMock(\Domain\Audit\Repository\AuditTrail::class);
            $audit->expects(self::atLeastOnce())->method('record')->willReturnCallback(function (
                EntityId $actor,
                string $action
            ) use (
                $f,
                $file,
                $change
): void {
                if ($action !== 'federal_exchange.queue_read') {
                    return;
                }
                match ($change) {
                    'audit' => throw new \RuntimeException('Fictional required queue audit failure.'),
                    'authority' => $f->f->grant('sis:aid:exchange:read', false),
                    'source' => $f->action($file, 1, ['kind' => 'handoff', 'qualified' => true]),
                };
            });
            $service = $f->make($audit);
            $s = $f->f->sis;
            $tables = ['sis_history_events', 'sis_history_streams', 'sis_history_operations', 'sis_federal_exchanges',
                'sis_pell_awards', 'sis_audit', 'sis_access_user_permissions', 'sis_student_accounts', 'sis_journals'];
            $snapshot = fn() => array_combine($tables, array_map($s->sql->rows(...), $tables));
            $before = $snapshot();
            $this->refuses(fn() => $service->worklist(2026, 'all'), match ($change) {
                'audit' => \RuntimeException::class, 'authority' => AccessDeniedException::class,
                'source' => ConcurrentModificationException::class,
            });
            self::assertSame($before, $snapshot());
        }
    }

    public function testStaleQualifiedOutcomesReturnToReviewInsteadOfHidingAmongRecordedOutcomes(): void
    {
        require_once dirname(__DIR__) . '/Support/PellCorrectionFixture.php';
        $f = new \Tests\Support\PellCorrectionFixture();
        $e = $f->return->reports->exchange;
        $this->fixtures[] = $e;
        $observation = $f->observe();
        $f->reconcile($f->input($observation['input']['file_id']));
        $recorded = $e->service->worklist(2026, 'recorded');
        $item = array_find($recorded['items'], static fn(array $item): bool => $item['id'] === $f->root->value);
        self::assertNotNull($item);
        self::assertSame('corrected_reconciled', $item['status']);
        $f->observe($f->bytes('50.00'));
        $review = $e->service->worklist(2026, 'review');
        $item = array_find($review['items'], static fn(array $item): bool => $item['id'] === $f->root->value);
        self::assertNotNull($item);
        self::assertSame('review', $item['queue_kind']);
        self::assertNull(array_find(
            $e->service->worklist(2026, 'recorded')['items'],
            static fn(array $item): bool => $item['id'] === $f->root->value
        ));
        self::assertStringNotContainsString('PRIVATE', json_encode($review, JSON_THROW_ON_ERROR));
    }
}
