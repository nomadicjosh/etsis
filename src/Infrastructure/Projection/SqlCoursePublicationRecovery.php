<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Catalog\CoursePublication;
use Domain\Catalog\ValueObject\CoursePublicationId;
use Domain\Catalog\ValueObject\PublishedCourseDefinition;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\EventSourcing\ProtectedEventCodec;
use Infrastructure\Persistence\Repository\SqlCourseTextProjection;
use Infrastructure\Persistence\Repository\SqlCourseVersionProjection;
use Infrastructure\Persistence\SqlRecords;
use InvalidArgumentException;

final readonly class SqlCoursePublicationRecovery
{
    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private SqlCourseVersionProjection $versions,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
    }

    public function run(EntityId $course, bool $apply, int $limit): string
    {
        if ($limit < 1 || $limit > 2000) {
            throw new InvalidArgumentException();
        }
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        return $this->transactions->run(function () use ($course, $apply, $window, $budget): string {
            $id = $course->value;
            $identity = $this->evidence->row('sis_courses', $id);
            if ($identity === null) {
                return 'not_found';
            }
            if ($apply) {
                $this->sql->lock('sis_courses', $id, 'id');
                if ($this->evidence->row('sis_courses', $id) !== $identity) {
                    throw new ConcurrentModificationException();
                }
            }
            $root = CoursePublication::root(new CoursePublicationId($id));
            $stream = new StreamReference($root->aggregateId(), 'course_publication');
            $heads = $this->sql->rows('sis_history_streams', [
                'stream_type' => $stream->type, 'aggregate_id' => $id,
            ], 1);
            $text = $this->sql->rows('sis_course_descriptions', ['course_id' => $id], 1)[0] ?? null;
            if ($heads === []) {
                if (
                    $this->sql->rows('sis_course_versions', ['course_id' => $id], 1) !== [] ||
                    ($text['publication_version_id'] ?? null) !== null || ($text['published_position'] ?? null) !== null
                ) {
                    throw new CorruptHistoryException();
                }
                return 'unrecorded';
            }
            $anchor = $this->evidence->anchor($stream);
            $receipts = $publications = [];
            $cursor = null;
            do {
                $page = $budget->page($this->history, $stream, $cursor);
                if ($page->throughVersion !== (int) $anchor['version']) {
                    throw new ConcurrentModificationException();
                }
                foreach ($page->events as $stored) {
                    $root->acceptHistorical($stored->event);
                    $publication = PublishedCourseDefinition::fromPublication($course, $stored->event->payload());
                    $version = $publication->versionId->value;
                    if (
                        isset($publications[$version]) || $stored->operation?->value !== $version ||
                        $stored->context->origin !== 'command' || $stored->context->actor === null ||
                        $stored->context->correlation?->value !== $version || $stored->context->reason === null
                    ) {
                        throw new CorruptHistoryException();
                    }
                    $publications[$version] = $publication;
                    SqlProjectionRecoveryEvidence::registerReceipt($receipts, $stored, $anchor['id']);
                }
                $cursor = $page->nextCursor;
            } while ($cursor !== null);
            if ($publications === [] || $root->playhead() !== (int) $anchor['version'] || $text === null) {
                throw new CorruptHistoryException();
            }
            $latest = $publications[$root->versionId()];
            $plans = $this->plans($course, $publications);
            $plans[] = ['sis_course_descriptions' => [
                'before' => $text,
                'wanted' => SqlCourseTextProjection::publishedFields(
                    $latest->definition->text,
                    $latest->versionId,
                    $root->playhead(),
                ) + $text,
            ]];

            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            $repair = new SqlProjectionRowRepair($this->sql, $this->evidence);
            $changed = false;
            foreach ($plans as $plan) {
                $changed = $repair->changed($plan) || $changed;
                if ($apply) {
                    $repair->apply($plan);
                } else {
                    $table = array_key_first($plan);
                    if ($this->evidence->row($table, $plan[$table]['wanted']['id']) !== $plan[$table]['before']) {
                        throw new ConcurrentModificationException();
                    }
                }
            }
            if ($apply) {
                foreach ($publications as $publication) {
                    if (
                        ProtectedEventCodec::canonical($publication->describe()) !==
                        ProtectedEventCodec::canonical($this->versions->get($publication->versionId)->describe())
                    ) {
                        throw new CorruptHistoryException();
                    }
                }
            }
            if (
                $this->evidence->row('sis_courses', $id) !== $identity ||
                $this->evidence->anchor($stream) !== $anchor ||
                $this->evidence->receiptStamp($receipts, $budget) !== $stamp ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            $budget->checkTime();
            return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
    }

    private function plans(EntityId $course, array $publications): array
    {
        $rows = $this->sql->rows('sis_course_versions', ['course_id' => $course->value], count($publications) + 1);
        foreach ($rows as $row) {
            if (!isset($publications[$row['id']])) {
                throw new CorruptHistoryException();
            }
        }
        $plans = [];
        foreach ($publications as $version => $publication) {
            $before = $this->evidence->row('sis_course_versions', $version);
            if ($before !== null && $before['course_id'] !== $course->value) {
                throw new CorruptHistoryException();
            }
            $plans[] = ['sis_course_versions' => [
                'before' => $before, 'wanted' => SqlCourseVersionProjection::versionRow($publication),
            ]];
            $plans[] = ['sis_course_version_classes' => [
                'before' => $this->evidence->row('sis_course_version_classes', $version),
                'wanted' => SqlCourseVersionProjection::classificationRow($publication),
            ]];
            $subject = SqlCourseVersionProjection::subjectRow($publication);
            $subjectRow = $this->evidence->row('sis_course_version_subjects', $version);
            if ($subject !== null) {
                $plans[] = ['sis_course_version_subjects' => ['before' => $subjectRow, 'wanted' => $subject]];
            } elseif ($subjectRow !== null) {
                throw new CorruptHistoryException();
            }
        }
        return $plans;
    }
}
