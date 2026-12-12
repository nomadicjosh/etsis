<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Admissions\Event\AdmissionOfferWasRecorded;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Admissions\Service\AdmissionDecisionLedger;
use Domain\Admissions\ValueObject\AdmissionDecisionId;
use Domain\Admissions\ValueObject\MatriculationId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlApplicationRevisionRepository;
use Infrastructure\Persistence\SqlRecords;
use InvalidArgumentException;

final readonly class SqlApplicationArtifactsRecovery
{
    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(
        private SqlRecords $sql,
        HistoricalEventStore $history,
        private AdmissionsRepository $applications,
        private AdmissionDecisionLedger $ledger,
        private SqlApplicationRevisionRepository $revisions,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
    }

    public function run(
        EntityId $id,
        bool $apply,
        int $limit,
        ?EntityId $answerRequest = null,
        bool $rebuildCopy = false,
    ): string {
        if ($limit < 1 || $limit > 2000 || ($rebuildCopy && $answerRequest === null)) {
            throw new InvalidArgumentException();
        }
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        return $this->recover($id, $apply, $answerRequest, $rebuildCopy, $window, $budget);
    }

    public function runRequestBatch(EntityId $id, bool $apply, int $limit, bool $rebuildCopy, EntityId ...$requests): string
    {
        if (
            $limit < 1 || $limit > 2000 || $requests === [] || count($requests) > 16 ||
            count(array_unique(array_map(static fn (EntityId $request): string => $request->value, $requests)))
                !== count($requests)
        ) {
            throw new InvalidArgumentException();
        }
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        return $this->transactions->run(function () use ($id, $apply, $requests, $window, $budget, $rebuildCopy): string {
            $requests = $this->orderRequests($id, $requests, $apply, $budget, $rebuildCopy);
            $changed = false;
            $planned = [];
            foreach ($requests as $request) {
                $status = $this->recover($id, $apply, $request, $rebuildCopy, $window, $budget, $planned, true);
                if (!in_array($status, ['ready', $apply ? 'applied' : 'needs_reconciliation'], true)) {
                    throw new CorruptHistoryException();
                }
                $changed = $changed || $status !== 'ready';
            }
            return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
    }

    private function orderRequests(
        EntityId $id,
        array $requests,
        bool $apply,
        HistoryReadBudget $budget,
        bool $rebuildCopy,
    ): array {
        $route = $this->evidence->row('sis_applications', $id->value) ?? throw new CorruptHistoryException();
        $person = new EntityId($route['person_id']);
        if ($apply) {
            $this->applications->lockPerson($person);
            $this->applications->lockApplication($id);
        }
        if ($this->evidence->row('sis_applications', $id->value) !== $route) {
            throw new ConcurrentModificationException();
        }
        $identity = $this->evidence->row('sis_persons', $person->value) ?? throw new CorruptHistoryException();
        $cancelled = $pending = [];
        foreach ($requests as $request) {
            $budget->checkTime();
            $plan = $this->requestPlan($request->value, $route, $identity, $rebuildCopy) ?? throw new CorruptHistoryException();
            if ($plan['wanted']['status'] === 'requested') {
                $pending[] = $request;
            } else {
                $cancelled[] = $request;
            }
        }
        if (count($pending) > 1) {
            throw new CorruptHistoryException();
        }
        return [...$cancelled, ...$pending];
    }

    private function recover(
        EntityId $id,
        bool $apply,
        ?EntityId $answerRequest,
        bool $rebuildCopy,
        ?\Domain\Shared\Operations\MaintenanceState $window,
        HistoryReadBudget $budget,
        array &$planned = [],
        bool $batch = false,
    ): string {
        return $this->transactions->run(function () use ($id, $apply, $window, $budget, $answerRequest, $rebuildCopy, &$planned, $batch): string {
            $route = $this->evidence->row('sis_applications', $id->value);
            if ($route === null) {
                return 'not_found';
            }
            $person = new EntityId($route['person_id']);
            if ($apply) {
                $this->applications->lockPerson($person);
                $this->applications->lockApplication($id);
            }
            if ($this->evidence->row('sis_applications', $id->value) !== $route) {
                throw new ConcurrentModificationException();
            }
            $identity = $this->evidence->row('sis_persons', $person->value) ?? throw new CorruptHistoryException();
            $streams = [
                'admission_decision' => new StreamReference(new AdmissionDecisionId($id->value), 'admission_decision'),
                'matriculation' => new StreamReference(new MatriculationId($id->value), 'matriculation'),
            ];
            $anchors = array_map($this->anchor(...), $streams);
            $receipts = $plan = [];
            $answers = new SqlApplicationAnswerEvidence($this->sql, $this->evidence, $this->revisions);
            $app = $this->applications->application($id);
            $inspection = $this->ledger->inspect(
                $app,
                $budget,
                static function (StoredEvent $event, string $type) use (&$receipts, $anchors): void {
                    $stream = $anchors[$type]['id'] ?? throw new CorruptHistoryException();
                    if ($event->event instanceof AdmissionOfferWasRecorded) {
                        $payload = $event->event->payload();
                        if (
                            $event->operation?->value !== $payload['operation_id'] ||
                            $event->context->correlation?->value !== $payload['operation_id'] ||
                            $event->context->origin !== 'command' || $event->context->actor === null ||
                            $event->context->reason === null ||
                            ($payload['channel'] === 'applicant' &&
                                $event->context->actor->value !== $payload['offer']['owner_id'])
                        ) {
                            throw new CorruptHistoryException();
                        }
                    }
                    SqlProjectionRecoveryEvidence::registerReceipt($receipts, $event, $stream);
                },
                static function (EntityId $revision) use ($answers, &$plan): array {
                    return $answers->revision($revision, $plan);
                },
                static function (array $birth, EntityId $actor) use ($answers, &$plan): ?array {
                    return $answers->submission($birth, $actor, $plan);
                },
            );
            if (
                (int) ($anchors['admission_decision']['version'] ?? 0) !== $inspection['decision_position'] ||
                (int) ($anchors['matriculation']['version'] ?? 0) !== $inspection['matriculation_position']
            ) {
                throw new CorruptHistoryException();
            }
            $requestCopyTable = SqlApplicationRevisionRepository::REQUEST_COPIES;
            $copyTables = [SqlApplicationAnswerEvidence::SUBMISSIONS => SqlApplicationAnswerEvidence::SUBMISSION_COPIES, SqlApplicationAnswerEvidence::REVISIONS => SqlApplicationAnswerEvidence::REVISION_COPIES];
            $verifyPending = false;
            $verifiedRevisions = $plan[SqlApplicationAnswerEvidence::REVISIONS] ?? [];
            if ($answerRequest !== null) {
                $requestId = $answerRequest->value;
                if (isset($plan[SqlApplicationAnswerEvidence::REVISIONS][$requestId]) || ($plan[SqlApplicationAnswerEvidence::SUBMISSIONS] ?? []) === []) {
                    throw new CorruptHistoryException();
                }
                $request = $this->requestPlan($requestId, $route, $identity, $rebuildCopy);
                if ($request === null) {
                    return 'not_found';
                }
                $verifyPending = $request['wanted']['status'] === 'requested';
                if ($batch && !$verifyPending && !$apply) {
                    $planned[$requestId] = $request;
                }
                if ($verifyPending) {
                    $this->assertPendingClaim($id->value, $requestId, $planned);
                }
                $plan = [SqlApplicationAnswerEvidence::REVISIONS => [$requestId => $request]];
                $copyTables[SqlApplicationAnswerEvidence::REVISIONS] = $requestCopyTable;
            }
            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            $repair = new SqlProjectionRowRepair($this->sql, $this->evidence);
            $cancelledRevision = $cancelledAudits = null;
            if ($answerRequest !== null && !$verifyPending && !$rebuildCopy) {
                $cancelledRevision = $this->revisions->revision($id);
                $cancelledAudits = $this->verifyRequestAudits($request['record'], $cancelledRevision);
            }
            $pendingRevision = $pendingAudits = $pendingInventory = null;
            if ($verifyPending) {
                $pendingRevision = $this->revisions->revision($id);
                $pendingAudits = $this->verifyRequestAudits($request['record'], $pendingRevision);
                $pendingInventory = $this->verifyRevisionInventory(
                    $id,
                    $pendingRevision,
                    $verifiedRevisions,
                    $request['wanted'],
                    $repair,
                    $budget,
                    $planned,
                );
            }
            if ($rebuildCopy) {
                $changed = $this->rebuildRequestCopy($id, $request, $repair, $apply);
                $plan = [];
            } else {
                $changed = false;
            }
            foreach ($plan as $table => $items) {
                $copyTable = $copyTables[$table];
                foreach ($items as $artifact => $item) {
                    $budget->checkTime();
                    $scope = [$table => $item];
                    $changed = $repair->changed($scope) || $changed;
                    if ($apply) {
                        $repair->apply($scope);
                    } elseif ($this->evidence->row($table, $artifact) !== $item['before']) {
                        throw new ConcurrentModificationException();
                    }
                    if ($this->evidence->row($copyTable, $artifact) !== $item['copy']) {
                        throw new ConcurrentModificationException();
                    }
                    if ($table === SqlApplicationAnswerEvidence::SUBMISSIONS) {
                        $answers->assertSubmissionClaim($id->value, $artifact);
                    }
                }
            }
            if ($verifyPending) {
                $this->assertPendingClaim($id->value, $answerRequest->value, $planned);
                $wanted = $request['wanted'];
                if (
                    ($apply && $repair->changed([[
                        'before' => $this->evidence->row(SqlApplicationAnswerEvidence::REVISIONS, $answerRequest->value),
                        'wanted' => $wanted,
                    ]])) ||
                    $this->revisions->revision($id) !== $pendingRevision ||
                    $this->verifyRequestAudits($request['record'], $pendingRevision) !== $pendingAudits ||
                    $this->verifyRevisionInventory($id, $pendingRevision, $verifiedRevisions, $wanted, $repair, $budget, $planned)
                        !== $pendingInventory
                ) {
                    throw new ConcurrentModificationException();
                }
            }
            if (
                ($cancelledAudits !== null && (
                    $this->revisions->revision($id) !== $cancelledRevision ||
                    $this->verifyRequestAudits($request['record'], $cancelledRevision) !== $cancelledAudits
                )) ||
                $this->evidence->row('sis_applications', $id->value) !== $route ||
                $this->evidence->row('sis_persons', $person->value) !== $identity ||
                array_map($this->anchor(...), $streams) !== $anchors ||
                $this->evidence->receiptStamp($receipts, $budget) !== $stamp ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            $budget->checkTime();
            if ($inspection['decision_position'] === 0 && $inspection['matriculation_position'] === 0) {
                return 'unrecorded';
            }
            return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
    }

    private function requestPlan(string $id, array $application, array $person, bool $rebuildCopy): ?array
    {
        $before = $this->evidence->row(SqlApplicationAnswerEvidence::REVISIONS, $id);
        $copy = $this->evidence->row(SqlApplicationRevisionRepository::REQUEST_COPIES, $id);
        if ($before === null && ($copy === null || $rebuildCopy)) {
            return null;
        }
        $source = $rebuildCopy ? $before : ($copy ?? $before);
        $record = $this->revisions->retainedRequest($source);
        if (
            $record['application_id'] !== $application['id'] ||
            $record['owner_user_id'] === null || $record['owner_user_id'] !== $person['owner_user_id'] ||
            ($record['status'] === 'requested' && $application['status'] !== 'submitted') ||
            (($before['application_id'] ?? $application['id']) !== $application['id']) ||
            ($copy !== null && (
                $copy['application_id'] !== $application['id'] || (!$rebuildCopy && $copy['status'] !== $record['status'])
            )) ||
            $this->evidence->row(SqlApplicationAnswerEvidence::REVISION_COPIES, $id) !== null
        ) {
            throw new CorruptHistoryException();
        }
        if (
            $before !== null && $before['sealed_data'] !== $source['sealed_data'] && $this->revisions->readable($before)
        ) {
            throw new CorruptHistoryException();
        }
        $wanted = array_intersect_key($record, array_flip([
            'id', 'application_id', 'owner_user_id', 'status', 'version',
        ])) + ['sealed_data' => $source['sealed_data']];
        return ['before' => $before, 'wanted' => $wanted, 'copy' => $copy, 'record' => $record];
    }

    private function rebuildRequestCopy(
        EntityId $application,
        #[\SensitiveParameter] array $request,
        SqlProjectionRowRepair $repair,
        bool $apply,
    ): bool {
        $record = $request['record'];
        $live = SqlApplicationAnswerEvidence::REVISIONS;
        $id = $record['id'];
        $revision = $this->revisions->revision($application);
        $audits = $record['status'] === 'cancelled' ? $this->verifyRequestAudits($record, $revision) : null;
        if ($this->evidence->row($live, $id) !== $request['before']) {
            throw new ConcurrentModificationException();
        }
        $table = SqlApplicationRevisionRepository::REQUEST_COPIES;
        $copy = $request['copy'];
        $wanted = array_intersect_key($request['wanted'], [
            'id' => true, 'application_id' => true, 'status' => true, 'sealed_data' => true,
        ]);
        $plan = [$live => $request, $table => ['before' => $copy, 'wanted' => $wanted]];
        $changed = $repair->changed($plan);
        if (
            $copy !== null && $copy['sealed_data'] !== $wanted['sealed_data'] &&
            !$this->revisions->copyFailsAuthentication($copy)
        ) {
            throw new CorruptHistoryException();
        }
        if ($apply) {
            $repair->apply($plan);
        } elseif ($this->evidence->row($table, $id) !== $copy) {
            throw new ConcurrentModificationException();
        }
        $currentLive = $this->evidence->row($live, $id);
        if (
            ($apply && $repair->changed([['before' => $currentLive, 'wanted' => $request['wanted']]])) ||
            (!$apply && $currentLive !== $request['before']) ||
            $this->revisions->revision($application) !== $revision ||
            ($audits !== null && $this->verifyRequestAudits($record, $revision) !== $audits)
        ) {
            throw new ConcurrentModificationException();
        }
        return $changed;
    }

    private function verifyRequestAudits(#[\SensitiveParameter] array $record, int $revision): array
    {
        $q = $this->sql->quote(...);
        $action = $q('action');
        $actor = $q('actor_id');
        $audit = $this->sql->fetch(
            'SELECT COUNT(*) AS ' . $q('save_count')
            . ", SUM(CASE WHEN $action = ? AND $actor = ? THEN 1 ELSE 0 END) AS " . $q('opening_count')
            . ", SUM(CASE WHEN $action = ? AND $actor = ? THEN 1 ELSE 0 END) AS " . $q('closing_count')
            . ' FROM ' . $q('sis_audit') . ' WHERE ' . $q('subject_id') . " = ? AND $action IN (?, ?, ?)",
            [
                'admissions.answers_request', $record['requested_by'],
                'admissions.answers_cancel', $record['cancellation']['actor'] ?? $record['requested_by'],
                $record['application_id'], 'admissions.answers_request', 'admissions.answers_cancel', 'admissions.answers_submit',
            ],
            1,
        )[0];
        if (
            (int) $audit['save_count'] !== $revision || !$audit['opening_count'] ||
            ($record['status'] === 'cancelled' && !$audit['closing_count'])
        ) {
            throw new CorruptHistoryException();
        }
        return $audit;
    }

    private function verifyRevisionInventory(
        EntityId $application,
        int $revision,
        array $submitted,
        array $pending,
        SqlProjectionRowRepair $repair,
        HistoryReadBudget $budget,
        array $planned,
    ): array {
        $table = SqlApplicationAnswerEvidence::REVISIONS;
        $q = $this->sql->quote(...);
        $rows = $this->sql->fetch(
            'SELECT ' . $q('id') . ' FROM ' . $q($table) . ' WHERE ' . $q('application_id') . ' = ? ORDER BY ' . $q('id'),
            [$application->value],
            1000,
        );
        $rows = array_column($rows, null, 'id');
        foreach ($planned as $id => $item) {
            $rows[$id] = ['id' => $id];
        }
        ksort($rows);
        if (count($rows) >= 1000) {
            throw new HistoryReadLimitException();
        }
        if (array_diff_key($submitted, array_column($rows, null, 'id')) !== []) {
            throw new CorruptHistoryException();
        }
        $saved = (int) $pending['version'] + 1;
        $bytes = strlen($pending['sealed_data']);
        $inventory = [];
        foreach ($rows as ['id' => $id]) {
            $budget->checkTime();
            if ($id === $pending['id']) {
                continue;
            }
            $row = $this->evidence->row($table, $id);
            if (isset($planned[$id])) {
                $item = $planned[$id];
                if (
                    $row !== $item['before'] ||
                    $this->evidence->row(SqlApplicationRevisionRepository::REQUEST_COPIES, $id) !== $item['copy']
                ) {
                    throw new ConcurrentModificationException();
                }
                $row = $item['wanted'];
            }
            $row ??= throw new ConcurrentModificationException();
            $bytes += strlen($row['sealed_data']);
            if ($bytes > 4_194_304) {
                throw new HistoryReadLimitException();
            }
            if ($row['application_id'] !== $application->value) {
                throw new CorruptHistoryException();
            }
            if (isset($submitted[$id])) {
                $wanted = $submitted[$id]['wanted'];
            } else {
                $record = $this->revisions->retainedRequest($row);
                $wanted = array_intersect_key($record, array_flip([
                    'id', 'application_id', 'owner_user_id', 'status', 'version',
                ])) + ['sealed_data' => $row['sealed_data']];
            }
            if ($repair->changed([['before' => $row, 'wanted' => $wanted]])) {
                throw new CorruptHistoryException();
            }
            $saved += (int) $wanted['version'] + 1;
            $inventory[$id] = hash('sha256', json_encode($row, JSON_THROW_ON_ERROR));
        }
        if ($saved !== $revision) {
            throw new CorruptHistoryException();
        }
        return $inventory;
    }

    private function assertPendingClaim(string $application, string $request, array $planned): void
    {
        foreach ([SqlApplicationAnswerEvidence::REVISIONS, SqlApplicationRevisionRepository::REQUEST_COPIES] as $table) {
            $rows = $this->sql->rows($table, ['application_id' => $application, 'status' => 'requested'], count($planned) + 2);
            if (array_diff(array_column($rows, 'id'), [$request, ...array_keys($planned)]) !== []) {
                throw new CorruptHistoryException();
            }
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
