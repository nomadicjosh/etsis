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
use Infrastructure\Persistence\Repository\SqlApplicationRevisionRepository;
use Infrastructure\Persistence\Repository\SqlSubmissionProjection;
use Infrastructure\Persistence\SqlApplicationRevisionCheckpoint;
use Infrastructure\Persistence\SqlRecords;
use InvalidArgumentException;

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
        private SqlApplicationRevisionCheckpoint $checkpoint,
        private SqlApplicationRevisionRepository $revisions,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
    }

    public function run(EntityId $application, bool $apply, int $limit, bool $withAnswers = false, bool $repairCopies = false): string
    {
        return $this->repair($application, $apply, $this->budget($limit), $withAnswers, $repairCopies);
    }

    public function runForOriginalPursuit(EntityId $pursuit, bool $apply, int $limit, bool $withAnswers = false, bool $repairCopies = false): string
    {
        $budget = $this->budget($limit);
        if ($apply && $this->maintenance->status()->status !== 'down') {
            return 'maintenance_required';
        }
        $route = new SqlOriginalPursuitMatriculationRoute($this->sql, $this->history, $this->evidence);
        $application = $route->application($pursuit, $budget);
        return $application === null ? 'not_found' : $this->repair($application, $apply, $budget, $withAnswers, $repairCopies, $pursuit);
    }

    public function runCoupled(
        EntityId $reference,
        bool $apply,
        int $limit,
        SqlMatriculationIdentityRecovery $identities,
        bool $byPursuit = false,
        EntityId ...$independent,
    ): string {
        if (count($independent) > 16) {
            throw new InvalidArgumentException();
        }
        $budget = $this->budget($limit);
        if ($apply && $this->maintenance->status()->status !== 'down') {
            return 'maintenance_required';
        }
        $route = new SqlOriginalPursuitMatriculationRoute($this->sql, $this->history, $this->evidence);
        $application = $byPursuit ? $route->application($reference, $budget) : $reference;
        return $application === null ? 'not_found' : $this->repair(
            $application,
            $apply,
            $budget,
            true,
            true,
            $byPursuit ? $reference : null,
            $identities,
            $independent,
        );
    }

    private function budget(int $limit): HistoryReadBudget
    {
        if ($limit < 1 || $limit > 2000) {
            throw new InvalidArgumentException();
        }
        return new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
    }

    private function repair(
        EntityId $application,
        bool $apply,
        HistoryReadBudget $budget,
        bool $withAnswers,
        bool $repairCopies,
        ?EntityId $original = null,
        ?SqlMatriculationIdentityRecovery $identities = null,
        array $independent = [],
    ): string {
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        return $this->transactions->run(function () use ($application, $apply, $window, $budget, $original, $withAnswers, $repairCopies, $identities, $independent): string {
            $id = $application->value;
            $before = $this->evidence->row(self::TABLE, $id);
            $copy = $this->evidence->row(SqlApplicationRevisionCheckpoint::TABLE, $id);
            if ($before === null && ($copy === null || ($repairCopies && !$withAnswers))) {
                return 'not_found';
            }
            $checkpoint = $copy === null ? [] : $this->checkpoint->open($copy);
            $person = new EntityId($before['person_id'] ?? $checkpoint['person_id']);
            if ($checkpoint !== [] && $checkpoint['person_id'] !== $person->value) {
                throw new CorruptHistoryException();
            }
            if ($apply) {
                $identities?->lock();
                $this->applications->lockPerson($person);
                if ($before !== null) {
                    $this->applications->lockApplication($application);
                }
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
            if (($identities !== null && $mat === null) || ($original !== null && ($mat['assignment_id'] ?? null) !== $original->value)) {
                throw new CorruptHistoryException();
            }
            $facts = $this->currentFacts($id, $person, $decision->application(), $mat, $before);
            $expected = new AdmissionApplication(
                $application,
                $person,
                new EntityId($facts['program_id']),
                new EntityId($facts['entry_term_id']),
                ApplicationStatus::from($facts['status']),
                $facts['version'],
            );

            if ($apply && $mat !== null && $identities === null) {
                $this->sql->lock('sis_students', $mat['student_id'], 'id');
            }
            $binding = $this->binding($facts, $identities === null ? $mat : null);
            $receipts = $artifacts = [];
            $recoverAnswers = $withAnswers || $repairCopies || $before === null;
            $answers = new SqlApplicationAnswerEvidence($this->sql, $this->evidence, $this->revisions);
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
                revisionArtifact: !$recoverAnswers ? null : static function (
                    EntityId $revision,
                    \Closure $verify,
                ) use (
                    $answers,
                    &$artifacts,
                    $repairCopies,
                    $withAnswers,
                ): array {
                    if ($withAnswers && $repairCopies) {
                        return $answers->selectVerified(
                            static fn (array &$plan, bool $live): array => $answers->revision($revision, $plan, $live),
                            $verify,
                            $artifacts,
                        ) ?? throw new CorruptHistoryException();
                    }
                    return $answers->revision($revision, $artifacts, $repairCopies);
                },
                submissionArtifact: !$recoverAnswers ? null : static function (
                    array $birth,
                    EntityId $actor,
                    \Closure $verify,
                ) use (
                    $answers,
                    &$artifacts,
                    $repairCopies,
                    $withAnswers,
                ): ?array {
                    if ($withAnswers && $repairCopies) {
                        return $answers->selectVerified(
                            static fn (array &$plan, bool $live): ?array => $answers->submission(
                                $birth,
                                $actor,
                                $plan,
                                $live,
                            ),
                            $verify,
                            $artifacts,
                        );
                    }
                    return $answers->submission($birth, $actor, $artifacts, $repairCopies);
                },
            );
            if (
                $check['decision_position'] !== $decision->playhead() ||
                $check['matriculation_position'] !== $matriculated->playhead()
            ) {
                throw new CorruptHistoryException();
            }
            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            $fields = array_intersect_key($facts + $checkpoint, array_flip([
                'status', 'version', 'program_id', 'entry_term_id', 'answer_revision', 'withdrawal_revision',
            ]));
            $wanted = $fields + ($before ?? $facts);
            $repair = new SqlProjectionRowRepair($this->sql, $this->evidence);
            $plan = [self::TABLE => ['before' => $before, 'wanted' => $wanted]];
            $intakePlan = [];
            $fact = $check['submission_fact'];
            if (($withAnswers || !$repairCopies) && $recoverAnswers && $fact !== null) {
                $claims = $this->sql->rows('sis_application_intake', ['source_event_id' => $fact->event->value], 2);
                if ($claims !== [] && array_column($claims, 'id') !== [$id]) {
                    throw new CorruptHistoryException();
                }
                $intakePlan['sis_application_intake'] = [
                    'before' => $this->evidence->row('sis_application_intake', $id),
                    'wanted' => SqlSubmissionProjection::snapshot($fact),
                ];
            }
            $changed = $repair->changed($plan + $intakePlan);

            if (
                $this->evidence->row(self::TABLE, $id) !== $before ||
                $this->binding($facts, $identities === null ? $mat : null) !== $binding ||
                array_map($this->anchor(...), $streams) !== $anchors
            ) {
                throw new ConcurrentModificationException();
            }
            if ($apply) {
                $repair->apply($plan);
            }
            $changed = $this->restoreAnswerEvidence($artifacts, $apply, $repair, $budget, $repairCopies, $withAnswers) || $changed;
            if ($apply) {
                $repair->apply($intakePlan);
            }
            if ($identities !== null) {
                $status = $identities->repairVerifiedApplication($expected, $apply, $budget, ...$independent);
                if (!in_array($status, $apply ? ['ready', 'applied'] : ['ready', 'needs_reconciliation'], true)) {
                    throw new CorruptHistoryException();
                }
                if ($apply) {
                    $this->binding($facts, $mat);
                }
                $changed = $status !== 'ready' || $changed;
            }
            if (
                !$apply && $intakePlan !== [] &&
                $this->evidence->row('sis_application_intake', $id) !== $intakePlan['sis_application_intake']['before']
            ) {
                throw new ConcurrentModificationException();
            }

            if (
                (!$apply && $this->evidence->row(self::TABLE, $id) !== $before) ||
                $this->evidence->row(SqlApplicationRevisionCheckpoint::TABLE, $id) !== $copy ||
                $this->binding($facts, $identities === null ? $mat : null) !== $binding ||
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

    private function currentFacts(string $id, EntityId $person, ?array $decision, ?array $mat, ?array $before): array
    {
        if ($decision !== null && ($decision['id'] !== $id || $decision['person_id'] !== $person->value)) {
            throw new CorruptHistoryException();
        }
        if ($mat === null) {
            if ($decision === null || ($before['status'] ?? null) === 'matriculated') {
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

    private function restoreAnswerEvidence(
        array $plans,
        bool $apply,
        SqlProjectionRowRepair $repair,
        HistoryReadBudget $budget,
        bool $repairCopies,
        bool $withAnswers,
    ): bool {
        $changed = false;
        foreach ($plans as $table => $items) {
            $copies = $table === SqlApplicationAnswerEvidence::SUBMISSIONS
            ? SqlApplicationAnswerEvidence::SUBMISSION_COPIES
            : SqlApplicationAnswerEvidence::REVISION_COPIES;
            foreach ($items as $id => $item) {
                $budget->checkTime();
                if (
                    $this->evidence->row($copies, $id) !== $item['copy'] ||
                    $this->evidence->row($table, $id) !== $item['before']
                ) {
                    throw new ConcurrentModificationException();
                }
                $plan = !$repairCopies || $withAnswers ? [$table => $item] : [];
                if ($repairCopies) {
                    $sealed = $table === SqlApplicationAnswerEvidence::SUBMISSIONS ? 'encrypted_answers' : 'sealed_data';
                    $plan[$copies] = ['before' => $item['copy'], 'wanted' => [
                        'id' => $id, 'sealed_data' => $item['wanted'][$sealed],
                    ]];
                }
                $changed = $repair->changed($plan) || $changed;
                if ($apply) {
                    $repair->apply($plan);
                }
            }
        }
        return $changed;
    }

    private function anchor(StreamReference $stream): ?array
    {
        $rows = $this->sql->rows('sis_history_streams', [
            'stream_type' => $stream->type, 'aggregate_id' => (string) $stream->aggregateId,
        ], 2);
        return $rows === [] ? null : $this->evidence->anchor($stream);
    }
}
