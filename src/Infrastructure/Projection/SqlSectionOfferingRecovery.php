<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Closure;
use Domain\Catalog\CoursePublication;
use Domain\Catalog\ValueObject\CoursePublicationId;
use Domain\Catalog\ValueObject\PublishedCourseDefinition;
use Domain\Registration\Event\SectionCourseVersionWasBound;
use Domain\Registration\SectionOfferingBinding;
use Domain\Registration\SectionPublication;
use Domain\Registration\ValueObject\PublishedSectionDefinition;
use Domain\Registration\ValueObject\SectionClassifications;
use Domain\Registration\ValueObject\SectionCourseBindingId;
use Domain\Registration\ValueObject\SectionDefinitionV1;
use Domain\Registration\ValueObject\SectionOfferingBindingId;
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
use Infrastructure\EventSourcing\ProtectedEventCodec;
use Infrastructure\Persistence\Repository\SqlCourseVersionProjection;
use Infrastructure\Persistence\Repository\SqlSectionVersionRepository;
use Infrastructure\Persistence\SqlRecords;
use InvalidArgumentException;

final readonly class SqlSectionOfferingRecovery
{
    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private SqlSectionVersionRepository $versions,
        private SqlCourseVersionProjection $courses,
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
            $id = $section->value;
            if ($this->evidence->row('sis_sections', $id) === null) {
                return 'not_found';
            }
            if ($apply) {
                $this->sql->lock('sis_sections', $id, 'id');
            }
            $identity = $this->evidence->row('sis_sections', $id) ?? throw new CorruptHistoryException();
            $plan = $anchors = $receipts = [];
            $bound = $this->binding($section, new EntityId($identity['course_id']), $budget, $anchors, $receipts);
            if ($bound !== null) {
                $this->plan($plan, 'sis_section_course_versions', ['id' => $id, 'course_version_id' => $bound]);
            } elseif ($this->evidence->row('sis_section_course_versions', $id) !== null) {
                throw new CorruptHistoryException();
            }
            $publications = $this->publications($section, $identity, $bound, $budget, $anchors, $receipts);
            $this->planPublications($section, $publications, $plan);
            $selected = $this->selection($section, $publications, $budget, $anchors, $receipts);
            if ($selected !== null) {
                $this->plan($plan, 'sis_section_offering_versions', $selected);
            } elseif ($this->evidence->row('sis_section_offering_versions', $id) !== null) {
                throw new CorruptHistoryException();
            }
            if ($plan === []) {
                return 'unrecorded';
            }

            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            $repair = new SqlProjectionRowRepair($this->sql, $this->evidence);
            $changed = false;
            foreach ($plan as $item) {
                $changed = $repair->changed($item) || $changed;
                if ($apply) {
                    $repair->apply($item);
                }
            }
            if ($apply) {
                $this->verifyProjection($section, $publications, $selected);
            }
            foreach ($anchors as [$stream, $anchor]) {
                if ($this->anchor($stream) !== $anchor) {
                    throw new ConcurrentModificationException();
                }
            }
            if (!$apply) {
                foreach ($plan as $item) {
                    $table = array_key_first($item);
                    $row = $item[$table];
                    if ($this->evidence->row($table, $row['wanted']['id']) !== $row['before']) {
                        throw new ConcurrentModificationException();
                    }
                }
            }
            if (
                $this->evidence->row('sis_sections', $id) !== $identity ||
                $this->evidence->receiptStamp($receipts, $budget) !== $stamp ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            $budget->checkTime();
            return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
    }

    private function binding(
        EntityId $section,
        EntityId $course,
        HistoryReadBudget $budget,
        array &$anchors,
        array &$receipts,
    ): ?string {
        $stream = new StreamReference(new SectionCourseBindingId($section->value), 'section_course_binding');
        $bound = null;
        $this->replay($stream, $budget, $anchors, $receipts, static function (StoredEvent $stored) use (
            $course,
            &$bound,
        ): void {
            $p = $stored->event->payload();
            if (
                !$stored->event instanceof SectionCourseVersionWasBound || $bound !== null ||
                $p['course_id'] !== $course->value
            ) {
                throw new CorruptHistoryException();
            }
            $bound = $p['course_version_id'];
        });
        if ($bound === null) {
            return null;
        }
        $root = CoursePublication::root(new CoursePublicationId($course->value));
        $source = new StreamReference($root->aggregateId(), 'course_publication');
        $found = false;
        $this->replay($source, $budget, $anchors, $receipts, function (StoredEvent $stored) use (
            $root,
            $course,
            $bound,
            &$found,
        ): void {
            $root->acceptHistorical($stored->event);
            $publication = PublishedCourseDefinition::fromPublication($course, $stored->event->payload());
            if ($publication->versionId->value === $bound) {
                if (
                    $found || ProtectedEventCodec::canonical($publication->describe()) !==
                    ProtectedEventCodec::canonical($this->courses->get($publication->versionId)->describe())
                ) {
                    throw new CorruptHistoryException();
                }
                $found = true;
            }
        });
        if (!$found) {
            throw new CorruptHistoryException();
        }
        return $bound;
    }

    private function publications(
        EntityId $section,
        array $identity,
        ?string $bound,
        HistoryReadBudget $budget,
        array &$anchors,
        array &$receipts,
    ): array {
        $root = SectionPublication::root(new SectionPublicationId($section->value));
        $stream = new StreamReference($root->aggregateId(), 'section_publication');
        $publications = [];
        $this->replay($stream, $budget, $anchors, $receipts, static function (StoredEvent $stored) use (
            $root,
            $section,
            $identity,
            $bound,
            &$publications,
        ): void {
            $root->acceptHistorical($stored->event);
            $p = $stored->event->payload();
            $d = $p['definition'];
            if (
                isset($publications[$p['version_id']]) || $bound !== $d['course_version_id'] ||
                $d['course_id'] !== $identity['course_id'] || $d['term_id'] !== $identity['term_id']
            ) {
                throw new CorruptHistoryException();
            }
            $classes = $stored->event->metaParam('offering_classifications', null);
            $publications[$p['version_id']] = new PublishedSectionDefinition(
                $section,
                new EntityId($p['version_id']),
                $stored->event->playhead(),
                new SectionDefinitionV1($d),
                $classes === null ? null : SectionClassifications::fromArray($classes),
            );
        });
        return $publications;
    }

    private function selection(
        EntityId $section,
        array $publications,
        HistoryReadBudget $budget,
        array &$anchors,
        array &$receipts,
    ): ?array {
        $root = SectionOfferingBinding::root(new SectionOfferingBindingId($section->value));
        $stream = new StreamReference($root->aggregateId(), 'section_offering_binding');
        $this->replay($stream, $budget, $anchors, $receipts, static function (StoredEvent $stored) use (
            $root,
            $publications,
        ): void {
            $root->acceptHistorical($stored->event);
            $p = $stored->event->payload();
            $publication = $publications[$p['publication_id']] ?? throw new CorruptHistoryException();
            if (!hash_equals($p['definition_hash'], $publication->fingerprint())) {
                throw new CorruptHistoryException();
            }
        });
        return $root->publication() === null ? null : [
            'id' => $section->value, 'publication_id' => $root->publication(), 'stream_version' => $root->playhead(),
        ];
    }

    private function planPublications(EntityId $section, array $publications, array &$plan): void
    {
        $rows = $this->sql->rows('sis_section_versions', ['section_id' => $section->value], count($publications) + 1);
        foreach ($rows as $row) {
            if (!isset($publications[$row['id']])) {
                throw new CorruptHistoryException();
            }
        }
        foreach ($publications as $publication) {
            $id = $publication->publication->value;
            $before = $this->evidence->row('sis_section_versions', $id);
            $hasClasses = $this->evidence->row('sis_section_version_classes', $id) !== null;
            if (
                ($before !== null && $before['section_id'] !== $section->value) ||
                ($publication->classifications === null && $hasClasses)
            ) {
                throw new CorruptHistoryException();
            }
            $route = $this->sql->rows('sis_section_versions', [
                'section_id' => $section->value, 'stream_version' => $publication->position,
            ], 1);
            if ($route !== [] && $route[0]['id'] !== $id) {
                throw new CorruptHistoryException();
            }
            foreach (SqlSectionVersionRepository::publicationRows($publication) as $table => $wanted) {
                $this->plan($plan, $table, $wanted);
            }
        }
    }

    private function plan(array &$plan, string $table, array $wanted): void
    {
        $before = $this->evidence->row($table, $wanted['id']);
        $plan[] = [$table => ['before' => $before, 'wanted' => $wanted]];
    }

    private function verifyProjection(EntityId $section, array $publications, ?array $selected): void
    {
        foreach ($publications as $publication) {
            if ($this->versions->find($publication->publication)?->fingerprint() !== $publication->fingerprint()) {
                throw new CorruptHistoryException();
            }
        }
        if ($this->versions->selected($section)?->publication->value !== ($selected['publication_id'] ?? null)) {
            throw new CorruptHistoryException();
        }
    }

    private function replay(
        StreamReference $stream,
        HistoryReadBudget $budget,
        array &$anchors,
        array &$receipts,
        Closure $accept,
    ): void {
        $anchors[] = [$stream, $anchor = $this->anchor($stream)];
        if ($anchor === null) {
            return;
        }
        $cursor = null;
        $position = 0;
        do {
            $page = $budget->page($this->history, $stream, $cursor);
            if ($page->throughVersion !== (int) $anchor['version']) {
                throw new ConcurrentModificationException();
            }
            foreach ($page->events as $stored) {
                if (
                    $stored->event->playhead() !== ++$position ||
                    $stored->context->origin !== 'command' || $stored->context->actor === null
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

    private function anchor(StreamReference $stream): ?array
    {
        $rows = $this->sql->rows('sis_history_streams', [
            'stream_type' => $stream->type, 'aggregate_id' => (string) $stream->aggregateId,
        ], 1);
        return $rows === [] ? null : $this->evidence->anchor($stream);
    }
}
