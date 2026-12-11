<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\DegreeAudit\Repository\StudentRequirementsRepository;
use Domain\DegreeAudit\Service\PublishedRequirementsReader;
use Domain\DegreeAudit\StudentRequirements;
use Domain\DegreeAudit\ValueObject\RequirementsPublicationId;
use Domain\DegreeAudit\ValueObject\StudentRequirementsId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlRequirementSelectionRecovery
{
    private const string TABLE = 'sis_student_requirements';
    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private StudentRequirementsRepository $selections,
        private PublishedRequirementsReader $publications,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
    }

    public function run(EntityId $pursuit, bool $apply, int $limit): string
    {
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        return $this->transactions->run(function () use ($pursuit, $apply, $window, $budget): string {
            $binding = $this->binding($pursuit);
            if ($apply) {
                $this->sql->lock('sis_students', $binding[0]['student_id'], 'id');
            }
            $original = $this->evidence->row(self::TABLE, $pursuit->value);
            $scope = new StudentRequirementsId($pursuit->value);
            $stream = new StreamReference($scope, 'student_degree_requirements');
            if ($original === null && $this->history->latest($stream) === null) {
                return 'unrecorded';
            }
            if (
                $original !== null && (
                $original['student_id'] !== $binding[0]['student_id'] ||
                $original['program_id'] !== $binding[0]['program_id']
                )
            ) {
                throw new CorruptHistoryException();
            }
            $anchor = $this->evidence->anchor($stream);
            $root = StudentRequirements::root($scope);
            $receipts = [];
            $seen = [];
            $cursor = null;
            do {
                $page = $budget->page($this->history, $stream, $cursor);
                if ($page->throughVersion !== (int) $anchor['version']) {
                    throw new ConcurrentModificationException();
                }
                foreach ($page->events as $stored) {
                    $budget->checkTime();
                    $root->acceptHistorical($stored->event);
                    $selected = $root->selection();
                    $decision = $selected['decision_id'];
                    if (
                        $stored->operation?->value !== $decision || isset($seen[$decision]) ||
                        $stored->context->correlation?->value !== $decision ||
                        $stored->context->actor === null || $stored->context->effectiveAt === null ||
                        $stored->context->origin !== 'command' || $stored->context->reason === null
                    ) {
                        throw new CorruptHistoryException();
                    }
                    $seen[$decision] = true;
                    SqlProjectionRecoveryEvidence::registerReceipt($receipts, $stored, $anchor['id']);
                }
                $cursor = $page->nextCursor;
            } while ($cursor !== null);
            $selection = $root->selection() ?? throw new CorruptHistoryException();
            if (
                $root->playhead() !== (int) $anchor['version'] ||
                $selection['student_id'] !== $binding[0]['student_id'] ||
                $selection['program_id'] !== $binding[0]['program_id']
            ) {
                throw new CorruptHistoryException();
            }

            $catalog = $this->catalog($selection);
            $template = new EntityId($selection['template_id']);
            $version = new EntityId($selection['requirements_version_id']);
            $publicationStream = new StreamReference(
                new RequirementsPublicationId($template->value),
                'degree_audit_requirements',
            );
            $publicationAnchor = $this->evidence->anchor($publicationStream);
            $published = $this->publications->version($template, $version, $budget);
            if (
                $published['specialization_id'] !== null || $published['program_id'] !== $selection['program_id'] ||
                $published['academic_year_id'] !== $selection['academic_year_id'] ||
                !in_array($published['schema_version'], [3, 4], true) ||
                ($published['program_version_id'] !== null &&
                    $published['program_version_id'] !== $selection['cohort_catalog_id']) ||
                isset($receipts[$version->value])
            ) {
                throw new CorruptHistoryException();
            }
            $receipts[$version->value] = ['stream' => $publicationAnchor['id'], 'count' => 1];
            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            $expected = ['id' => $pursuit->value, 'position' => $root->playhead()] + $selection;
            unset($expected['previous_decision_id']);
            $changed = !$this->matches($pursuit, $expected);
            if (
                $this->evidence->row(self::TABLE, $pursuit->value) !== $original ||
                $this->binding($pursuit) !== $binding ||
                $this->catalog($selection) !== $catalog
            ) {
                throw new ConcurrentModificationException();
            }
            if ($apply && $changed) {
                $this->selections->project($pursuit, $selection, $root->playhead());
            }
            if (
                ($apply ? !$this->matches($pursuit, $expected)
                    : $this->evidence->row(self::TABLE, $pursuit->value) !== $original) ||
                $this->binding($pursuit) !== $binding ||
                $this->catalog($selection) !== $catalog ||
                $this->evidence->anchor($stream) !== $anchor ||
                $this->evidence->anchor($publicationStream) !== $publicationAnchor ||
                $this->evidence->receiptStamp($receipts, $budget) !== $stamp ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            $budget->checkTime();
            return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
    }

    private function binding(EntityId $pursuit): array
    {
        $route = $this->evidence->row('sis_student_programs', $pursuit->value) ?? throw new CorruptHistoryException();
        $student = $this->evidence->row('sis_students', $route['student_id']) ?? throw new CorruptHistoryException();
        $person = $this->sql->fetch(
            'SELECT id, owner_user_id FROM sis_persons WHERE id = ?',
            [$student['person_id']],
            1,
        )[0] ?? throw new CorruptHistoryException();
        return [$route, $student, $person];
    }

    private function catalog(array $selection): array
    {
        $row = $this->evidence->row('sis_program_catalogs', $selection['cohort_catalog_id'])
        ?? throw new CorruptHistoryException();
        if ($row['program_id'] !== $selection['program_id'] || $row['year_id'] !== $selection['academic_year_id']) {
            throw new CorruptHistoryException();
        }
        return $row;
    }

    private function matches(EntityId $pursuit, array $expected): bool
    {
        $row = $this->selections->get($pursuit);
        if ($row === null) {
            return false;
        }
        ksort($row);
        ksort($expected);
        return $row === $expected;
    }
}
