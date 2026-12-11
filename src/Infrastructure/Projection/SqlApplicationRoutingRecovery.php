<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Admissions\AdmissionApplication;
use Domain\Admissions\AdmissionDecision;
use Domain\Admissions\Enum\ApplicationStatus;
use Domain\Admissions\Matriculation;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Admissions\Service\AdmissionDecisionLedger;
use Domain\Admissions\ValueObject\AdmissionDecisionId;
use Domain\Admissions\ValueObject\AdmissionDecisionSchema;
use Domain\Admissions\ValueObject\MatriculationId;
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

final readonly class SqlApplicationRoutingRecovery
{
    private const string TABLE = 'sis_applications';
    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private AdmissionsRepository $applications,
        private AdmissionDecisionLedger $ledger,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
    }

    public function run(EntityId $application, bool $apply, int $limit): string
    {
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        return $this->transactions->run(function () use ($application, $apply, $window, $budget): string {
            $id = $application->value;
            $before = $this->evidence->row(self::TABLE, $id);
            if ($before === null) {
                return 'not_found';
            }
            $person = new EntityId($before['person_id']);
            if ($apply) {
                $this->applications->lockPerson($person);
                $this->applications->lockApplication($application);
            }
            $streams = [
                'admission_decision' => new StreamReference(new AdmissionDecisionId($id), 'admission_decision'),
                'matriculation' => new StreamReference(new MatriculationId($id), 'matriculation'),
            ];
            $anchors = array_map($this->anchor(...), $streams);
            if ($anchors['admission_decision'] === null && $anchors['matriculation'] === null) {
                return 'unrecorded';
            }
            $decision = AdmissionDecision::root($streams['admission_decision']->aggregateId);
            $matriculated = Matriculation::root($streams['matriculation']->aggregateId);
            foreach (['admission_decision' => $decision, 'matriculation' => $matriculated] as $type => $root) {
                if ($anchors[$type] === null) {
                    continue;
                }
                $cursor = null;
                do {
                    $page = $budget->page($this->history, $streams[$type], $cursor);
                    if ($page->throughVersion !== (int) $anchors[$type]['version']) {
                        throw new ConcurrentModificationException();
                    }
                    foreach ($page->events as $stored) {
                        $budget->checkTime();
                        $root->acceptHistorical($stored->event);
                    }
                    $cursor = $page->nextCursor;
                } while ($cursor !== null);
                if ($root->playhead() < 1 || $root->playhead() !== (int) $anchors[$type]['version']) {
                    throw new CorruptHistoryException();
                }
            }
            $mat = $matriculated->facts();
            $facts = $this->currentFacts($id, $person, $decision->application(), $mat, $before);
            $expected = new AdmissionApplication(
                $application,
                $person,
                new EntityId($facts['program_id']),
                new EntityId($facts['entry_term_id']),
                ApplicationStatus::from($facts['status']),
                $facts['version'],
            );

            if ($apply && $mat !== null) {
                $this->sql->lock('sis_students', $mat['student_id'], 'id');
            }
            $binding = $this->binding($facts, $mat);
            $receipts = [];
            $check = $this->ledger->inspect(
                $expected,
                $budget,
                static function (StoredEvent $event, string $type) use (&$receipts, $anchors, $mat): void {
                    if (
                        $type === 'matriculation' && (
                        $event->operation?->value !== $mat['decision_id'] ||
                        $event->context->correlation?->value !== $mat['decision_id'] ||
                        $event->context->actor === null || $event->context->effectiveAt === null
                        )
                    ) {
                        throw new CorruptHistoryException();
                    }
                    SqlProjectionRecoveryEvidence::registerReceipt(
                        $receipts,
                        $event,
                        $anchors[$type]['id'] ?? throw new CorruptHistoryException(),
                    );
                },
            );
            if (
                $check['decision_position'] !== $decision->playhead() ||
                $check['matriculation_position'] !== $matriculated->playhead()
            ) {
                throw new CorruptHistoryException();
            }
            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            $changed = !$this->matches($before, $expected);
            if (
                $this->evidence->row(self::TABLE, $id) !== $before ||
                $this->binding($facts, $mat) !== $binding ||
                array_map($this->anchor(...), $streams) !== $anchors
            ) {
                throw new ConcurrentModificationException();
            }
            $fields = array_intersect_key($facts, array_flip(['status', 'version', 'program_id', 'entry_term_id']));
            if ($apply && $changed) {
                $saved = $this->sql->update(self::TABLE, $fields, array_intersect_key($before, $facts));
                if ($saved !== 1) {
                    throw new ConcurrentModificationException();
                }
            }

            $after = $this->evidence->row(self::TABLE, $id);
            if (
                $after === null ||
                ($apply ? !$this->matches($after, $expected) : $after !== $before) ||
                array_diff_key($after, $fields) !== array_diff_key($before, $fields) ||
                $this->binding($facts, $mat) !== $binding ||
                array_map($this->anchor(...), $streams) !== $anchors ||
                $this->evidence->receiptStamp($receipts, $budget) !== $stamp ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            $budget->checkTime();
            return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
    }

    private function currentFacts(string $id, EntityId $person, ?array $decision, ?array $mat, array $before): array
    {
        if ($decision !== null && ($decision['id'] !== $id || $decision['person_id'] !== $person->value)) {
            throw new CorruptHistoryException();
        }
        if ($mat === null) {
            if ($decision === null || $before['status'] === 'matriculated') {
                throw new CorruptHistoryException();
            }
            return $decision;
        }
        if (
            $mat['person_id'] !== $person->value || ($decision !== null && (
            $decision['status'] !== 'accepted' || $decision['version'] !== $mat['accepted_version'] ||
            $decision['program_id'] !== $mat['program_id'] || $decision['entry_term_id'] !== $mat['entry_term_id']
            ))
        ) {
            throw new CorruptHistoryException();
        }
        return [
            'id' => $id, 'person_id' => $person->value, 'program_id' => $mat['program_id'],
            'entry_term_id' => $mat['entry_term_id'], 'version' => $mat['accepted_version'] + 1,
            'status' => 'matriculated',
        ];
    }

    private function binding(array $facts, ?array $mat): array
    {
        $person = $this->evidence->row('sis_persons', $facts['person_id']) ?? throw new CorruptHistoryException();
        $program = $this->evidence->row('sis_programs', $facts['program_id']) ?? throw new CorruptHistoryException();
        $term = $this->evidence->row('sis_terms', $facts['entry_term_id']) ?? throw new CorruptHistoryException();
        if ($mat === null) {
            return [$person, $program, $term];
        }
        $students = $this->sql->rows('sis_students', ['person_id' => $mat['person_id']], 2);
        $pursuit = $this->evidence->row('sis_student_programs', $mat['assignment_id'])
        ?? throw new CorruptHistoryException();
        if (
            count($students) !== 1 || $students[0]['id'] !== $mat['student_id'] ||
            $students[0]['entry_term_id'] !== $mat['entry_term_id'] ||
            $pursuit['student_id'] !== $mat['student_id'] || $pursuit['program_id'] !== $mat['program_id'] ||
            $pursuit['entry_term_id'] !== $mat['entry_term_id']
        ) {
            throw new CorruptHistoryException();
        }
        return [$person, $program, $term, $students[0], $pursuit];
    }

    private function matches(?array $actual, AdmissionApplication $expected): bool
    {
        if ($actual === null) {
            return false;
        }
        foreach (AdmissionDecisionSchema::facts($expected) as $field => $value) {
            if ($field === 'version' ? (string) $actual[$field] !== (string) $value : $actual[$field] !== $value) {
                return false;
            }
        }
        return true;
    }

    private function anchor(StreamReference $stream): ?array
    {
        $rows = $this->sql->rows('sis_history_streams', [
            'stream_type' => $stream->type, 'aggregate_id' => (string) $stream->aggregateId,
        ], 2);
        return $rows === [] ? null : $this->evidence->anchor($stream);
    }
}
