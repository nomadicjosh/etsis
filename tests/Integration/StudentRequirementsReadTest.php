<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\DegreeAudit\ValueObject\StudentRequirementsId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\AccessDeniedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StudentRequirementsFixture;

final class StudentRequirementsReadTest extends TestCase
{
    protected function setUp(): void
    {
        require_once dirname(__DIR__) . '/Support/StudentRequirementsFixture.php';
    }

    public function testFrozenPagesHaveFreshBoundMetadataWithoutCreatingOrRewritingFacts(): void
    {
        $f = new StudentRequirementsFixture();
        for ($n = 0; $n < 12; $n++) {
            $f->assign();
        }
        $before = $this->snapshot($f);
        $first = $f->service->history($f->student, $f->assignment);
        self::assertSame($before, $this->snapshot($f));
        self::assertCount(10, $first['items']);
        self::assertSame(range(1, 10), array_column($first['items'], 'version'));
        $f->assign();
        $before = $this->snapshot($f);
        $next = $f->service->history($f->student, $f->assignment, $first['next_cursor']);
        self::assertSame([11, 12], array_column($next['items'], 'version'));
        self::assertSame(13, $next['version']);
        self::assertSame($f->student->value, $next['student_id']);
        self::assertSame($f->assignment->value, $next['assignment_id']);
        self::assertSame($first['person_id'], $next['person_id']);
        self::assertSame($first['scope'], $next['scope']);
        $source = $f->service->view($f->student, $f->assignment);
        self::assertSame($next['version'], $source['version']);
        self::assertSame($next['person_id'], $source['person_id']);
        foreach ($next['items'] as $item) {
            foreach (['previous_decision_id', 'reason', 'actor_id', 'payload', 'metadata'] as $key) {
                self::assertArrayNotHasKey($key, $item);
            }
        }
        self::assertSame($before, $this->snapshot($f));
    }

    public static function changedReaders(): array
    {
        return [['view', 'read'], ['view', 'actor'], ['history', 'read'], ['history', 'actor']];
    }

    #[DataProvider('changedReaders')]
    public function testFinalReadAuthorityAndActorAreCheckedAfterReplay(string $mode, string $change): void
    {
        $f = new StudentRequirementsFixture();
        $f->assign();
        $s = $f->f->sis;
        $s->access->actor = $s->user();
        $other = $s->user();
        $before = $this->snapshot($f);
        $store = $this->createMock(HistoricalEventStore::class);
        $store->expects(self::never())->method('append');
        $store->method('page')->willReturnCallback(static function (
            $stream,
            $cursor,
            $limit
        ) use (
            $f,
            $s,
            $change,
            $mode,
            $other,
        ) {
            $page = $f->f->history->page($stream, $cursor, $limit);
            if ($stream->type === 'student_degree_requirements' && ($mode === 'view' || $limit === 10)) {
                if ($change === 'read') {
                    $s->access->staff = false;
                    $s->access->grants = [];
                } else {
                    $s->access->actor = $other;
                }
            }
            return $page;
        });
        try {
            $f->service(history: $store)->{$mode}($f->student, $f->assignment);
            self::fail('Changed read authority accepted.');
        } catch (AccessDeniedException) {
            self::assertSame($before, $this->snapshot($f));
        }
    }

    public function testOrdinaryHistoryRequiresTheVerifiedProjection(): void
    {
        $f = new StudentRequirementsFixture();
        $f->assign();
        $before = $f->f->digest('sis_history_events');
        $f->f->sis->sql->execute('DELETE FROM sis_student_requirements WHERE id = ?', [$f->assignment->value]);
        try {
            $f->service->history($f->student, $f->assignment);
            self::fail('Unverified history exposed.');
        } catch (CorruptHistoryException) {
            self::assertSame($before, $f->f->digest('sis_history_events'));
        }
    }

    public function testHistoryPageAndCurrentReplayUseTheSameAllowance(): void
    {
        $f = new StudentRequirementsFixture();
        $f->assign();
        $before = $this->snapshot($f);
        try {
            $f->service->history($f->student, $f->assignment, budget: new HistoryReadBudget(maximumPages: 2));
            self::fail('Independent history allowance accepted.');
        } catch (HistoryReadLimitException) {
            self::assertSame($before, $this->snapshot($f));
        }
    }

    public function testSmallerBudgetPagesRetainTheirCutoffAndRespectTheRemainingEventLimit(): void
    {
        $f = new StudentRequirementsFixture();
        for ($n = 0; $n < 12; $n++) {
            $f->assign();
        }
        $stream = new StreamReference(new StudentRequirementsId($f->assignment->value), 'student_degree_requirements');
        $budget = new HistoryReadBudget(maximumEvents: 11);
        $first = $budget->page($f->f->history, $stream, limit: 10);
        self::assertCount(10, $first->events);
        $f->assign();
        $second = $budget->page($f->f->history, $stream, $first->nextCursor, 10);
        self::assertCount(1, $second->events);
        self::assertSame(11, $budget->eventsRead());
        self::assertSame(11, $second->events[0]->event->playhead());
        $this->expectException(HistoryReadLimitException::class);
        $budget->page($f->f->history, $stream, $second->nextCursor, 10);
    }

    private function snapshot(StudentRequirementsFixture $f): array
    {
        $result = [];
        foreach (
            ['sis_history_events', 'sis_history_streams', 'sis_history_operations', 'sis_student_requirements',
            'sis_audit'] as $table
        ) {
            $result[$table] = $f->f->digest($table);
        }
        return $result;
    }
}
