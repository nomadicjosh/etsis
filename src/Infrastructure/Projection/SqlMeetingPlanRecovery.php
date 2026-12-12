<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Registration\SectionMeetingPlan;
use Domain\Registration\SectionPublication;
use Domain\Registration\Service\FacultyScheduleService;
use Domain\Registration\Service\MeetingPlanOfferingReader;
use Domain\Registration\ValueObject\SectionMeetingPlanId;
use Domain\Registration\ValueObject\SectionPublicationId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;
use InvalidArgumentException;

final readonly class SqlMeetingPlanRecovery
{
    private const string TABLE = 'sis_section_meeting_plans';
    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private FacultyScheduleService $faculty,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
    }

    public function run(EntityId $section, bool $apply, int $limit): string
    {
        if ($limit < 1 || $limit > 2000) {
            throw new InvalidArgumentException();
        }
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        return $this->transactions->run(function () use ($section, $apply, $window, $budget): string {
            if ($apply) {
                $this->faculty->lock();
            }
            $id = $section->value;
            if ($this->evidence->row('sis_sections', $id) === null) {
                return 'not_found';
            }
            if ($apply) {
                $this->sql->lock('sis_sections', $id, 'id');
            }
            $identity = $this->identity($id);
            $before = $this->evidence->row(self::TABLE, $id);
            $root = SectionMeetingPlan::root(new SectionMeetingPlanId($id));
            $stream = new StreamReference($root->aggregateId(), 'section_meeting_plan');
            $heads = $this->sql->rows('sis_history_streams', [
                'stream_type' => $stream->type, 'aggregate_id' => $id,
            ], 1);
            if ($heads === []) {
                if ($before !== null) {
                    throw new CorruptHistoryException();
                }
                return 'unrecorded';
            }
            $anchors = $receipts = $plans = [];
            $this->replay($stream, $budget, $anchors, $receipts, static function (StoredEvent $stored) use (
                $root,
                &$plans,
            ): void {
                $root->acceptHistorical($stored->event);
                $publication = $root->publication();
                if (isset($plans[$publication])) {
                    throw new CorruptHistoryException();
                }
                $plans[$publication] = $root->definition() ?? throw new CorruptHistoryException();
            });
            $offerings = [];
            if (array_any($plans, static fn ($plan): bool => $plan->data['meetings'] !== [])) {
                $catalog = SectionPublication::root(new SectionPublicationId($id));
                $source = new StreamReference($catalog->aggregateId(), 'section_publication');
                $this->replay($source, $budget, $anchors, $receipts, static function (StoredEvent $stored) use (
                    $catalog,
                    $identity,
                    &$offerings,
                ): void {
                    $catalog->acceptHistorical($stored->event);
                    $publication = $catalog->latest() ?? throw new CorruptHistoryException();
                    $d = $publication['definition'];
                    if (
                        isset($offerings[$publication['version_id']]) ||
                        $d['course_id'] !== $identity[0]['course_id'] || $d['term_id'] !== $identity[0]['term_id']
                    ) {
                        throw new CorruptHistoryException();
                    }
                    $offerings[$publication['version_id']] = $d;
                });
            }
            foreach ($plans as $definition) {
                $budget->checkTime();
                MeetingPlanOfferingReader::validate($definition, $offerings);
            }
            $wanted = ['id' => $id, 'publication_id' => $root->publication(), 'version' => $root->playhead(),
                'definition_hash' => $root->definition()->fingerprint()];
            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            $repair = new SqlProjectionRowRepair($this->sql, $this->evidence);
            $plan = [self::TABLE => ['before' => $before, 'wanted' => $wanted]];
            $changed = $repair->changed($plan);
            if ($apply && $changed) {
                $repair->apply($plan);
            }
            foreach ($anchors as [$source, $anchor]) {
                if ($this->evidence->anchor($source) !== $anchor) {
                    throw new ConcurrentModificationException();
                }
            }
            $after = $this->evidence->row(self::TABLE, $id);
            $viewChanged = $apply
            ? $repair->changed([self::TABLE => ['before' => $after, 'wanted' => $wanted]])
            : $after !== $before;
            if (
                $viewChanged || $this->identity($id) !== $identity ||
                $this->evidence->receiptStamp($receipts, $budget) !== $stamp ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            $budget->checkTime();
            return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
    }

    private function replay(
        StreamReference $stream,
        HistoryReadBudget $budget,
        array &$anchors,
        array &$receipts,
        \Closure $accept,
    ): void {
        $anchors[] = [$stream, $anchor = $this->evidence->anchor($stream)];
        $cursor = null;
        $position = 0;
        do {
            $page = $budget->page($this->history, $stream, $cursor);
            if ($page->throughVersion !== (int) $anchor['version']) {
                throw new ConcurrentModificationException();
            }
            foreach ($page->events as $stored) {
                $publication = $stored->event->payload()['version_id'];
                if (
                    $stored->event->playhead() !== ++$position ||
                    $stored->operation?->value !== $publication ||
                    $stored->context->correlation?->value !== $publication ||
                    $stored->context->origin !== 'command' || $stored->context->reason === null
                ) {
                    throw new CorruptHistoryException();
                }
                $accept($stored);
                SqlProjectionRecoveryEvidence::registerReceipt($receipts, $stored, $anchor['id']);
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        if ($position < 1 || $position !== (int) $anchor['version']) {
            throw new CorruptHistoryException();
        }
    }

    private function identity(string $id): array
    {
        $section = $this->evidence->row('sis_sections', $id) ?? throw new CorruptHistoryException();
        $course = $this->evidence->row('sis_courses', $section['course_id']) ?? throw new CorruptHistoryException();
        $term = $this->evidence->row('sis_terms', $section['term_id']) ?? throw new CorruptHistoryException();
        return [$section, $course, $term];
    }
}
