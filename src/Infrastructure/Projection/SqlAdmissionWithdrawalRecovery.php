<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Access\Repository\AccessRepository;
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
use Domain\Shared\Operations\MaintenanceState;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlAdmissionWithdrawalRepository;
use Infrastructure\Persistence\SqlRecords;
use InvalidArgumentException;

final readonly class SqlAdmissionWithdrawalRecovery
{
    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(
        private SqlRecords $sql,
        HistoricalEventStore $history,
        private AdmissionsRepository $applications,
        private AdmissionDecisionLedger $ledger,
        private SqlAdmissionWithdrawalRepository $requests,
        private AccessRepository $roles,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
    }

    public function run(
        EntityId $application,
        EntityId $request,
        bool $apply,
        int $limit,
        bool $rebuildCopy = false,
    ): string {
        return $this->runBatch($application, $apply, $limit, $rebuildCopy, $request);
    }

    public function runBatch(
        EntityId $application,
        bool $apply,
        int $limit,
        bool $rebuildCopy,
        EntityId ...$requests,
    ): string {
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
        $batch = count($requests) > 1;
        return $this->transactions->run(function () use ($application, $apply, $window, $budget, $rebuildCopy, $requests, $batch): string {
            $changed = false;
            $planned = [];
            if ($batch) {
                $requests = $this->orderRequests($application, $requests, $rebuildCopy, $budget);
            }
            foreach ($requests as $request) {
                $status = $this->repair($application, $request, $apply, $window, $budget, $rebuildCopy, $batch, $planned);
                if ($status === 'not_found') {
                    if ($batch) {
                        throw new CorruptHistoryException();
                    }
                    return $status;
                }
                $changed = $status !== 'ready' || $changed;
            }
            return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
    }

    private function orderRequests(EntityId $application, array $requests, bool $rebuildCopy, HistoryReadBudget $budget): array
    {
        $resolved = $pending = [];
        foreach ($requests as $request) {
            $budget->checkTime();
            $live = $this->evidence->row(SqlAdmissionWithdrawalRepository::LIVE, $request->value);
            $copy = $this->evidence->row(SqlAdmissionWithdrawalRepository::COPIES, $request->value);
            $source = $rebuildCopy ? $live : ($copy ?? $live);
            $record = $this->requests->retained($source ?? throw new CorruptHistoryException());
            if ($record['id'] !== $request->value || $record['application_id'] !== $application->value) {
                throw new CorruptHistoryException();
            }
            if ($record['status'] === 'pending') {
                $pending[] = $request;
            } else {
                $resolved[] = $request;
            }
        }
        if (count($pending) > 1) {
            throw new CorruptHistoryException();
        }
        return [...$resolved, ...$pending];
    }

    private function repair(
        EntityId $application,
        EntityId $request,
        bool $apply,
        ?MaintenanceState $window,
        HistoryReadBudget $budget,
        bool $rebuildCopy,
        bool $batch,
        array &$planned,
    ): string {
        $live = SqlAdmissionWithdrawalRepository::LIVE;
        $copies = SqlAdmissionWithdrawalRepository::COPIES;
        $id = $request->value;
        $app = $application->value;
        if ($apply) {
            $this->roles->lock();
        }
        $route = $this->evidence->row('sis_applications', $app);
        if ($route === null) {
            return 'not_found';
        }
        $person = new EntityId($route['person_id']);
        if ($apply) {
            $this->applications->lockPerson($person);
            $this->applications->lockApplication($application);
        }
        if ($this->evidence->row('sis_applications', $app) !== $route) {
            throw new ConcurrentModificationException();
        }

        $before = $this->evidence->row($live, $id);
        $copy = $this->evidence->row($copies, $id);
        if ($before === null && ($copy === null || $rebuildCopy)) {
            return 'not_found';
        }
        $source = $rebuildCopy ? $before : ($copy ?? $before);
        $record = $this->requests->retained($source);
        $pending = $record['status'] === 'pending';
        $revision = $this->requests->revision($application);
        $recordRevision = $record['request_revision'] + $record['version'] - 1;
        $identity = $this->evidence->row('sis_persons', $person->value) ?? throw new CorruptHistoryException();
        if (
            $record['id'] !== $id || $record['application_id'] !== $app ||
            ($before !== null && $before['application_id'] !== $app) ||
            ($copy !== null && (
                $copy['application_id'] !== $app || (!$rebuildCopy && $copy['status'] !== $record['status'])
            )) ||
            $recordRevision > $revision ||
            ($pending && ($recordRevision !== $revision || !in_array($route['status'], ['submitted', 'accepted'], true)))
        ) {
            throw new CorruptHistoryException();
        }
        if ($before !== null && $before['sealed_data'] !== $source['sealed_data']) {
            $this->assertUnreadable($before);
        }
        if ($pending) {
            $this->assertPendingClaim($app, $id, $planned);
        }

        $streams = [
            'admission_decision' => new StreamReference(new AdmissionDecisionId($app), 'admission_decision'),
            'matriculation' => new StreamReference(new MatriculationId($app), 'matriculation'),
        ];
        $anchors = array_map($this->anchor(...), $streams);
        $evidence = $receipts = [];
        $inspection = $this->ledger->inspect(
            $this->applications->application($application),
            $budget,
            static function (StoredEvent $event, string $type) use (&$receipts, &$evidence, $anchors, $id): void {
                $stream = $anchors[$type]['id'] ?? throw new CorruptHistoryException();
                SqlProjectionRecoveryEvidence::registerReceipt($receipts, $event, $stream);
                if (($event->event->metaParam('admission_withdrawal')['request_id'] ?? null) === $id) {
                    $evidence[] = $event;
                }
            },
        );
        if (
            (int) ($anchors['admission_decision']['version'] ?? 0) !== $inspection['decision_position'] ||
            (int) ($anchors['matriculation']['version'] ?? 0) !== $inspection['matriculation_position']
        ) {
            throw new CorruptHistoryException();
        }
        $this->assertDecision($record, $evidence);
        $workingResolution = ($rebuildCopy || $batch) && in_array($record['status'], ['cancelled', 'declined'], true);
        $audits = $workingResolution ? $this->verifyWorkingResolutionAudits($record, $revision) : null;
        $stamp = $this->evidence->verifyReceipts($receipts, $budget);
        $wanted = array_intersect_key($record, array_flip([
            'id', 'application_id', 'owner_user_id', 'status', 'version',
        ])) + ['sealed_data' => $source['sealed_data']];
        $plan = [$live => ['before' => $before, 'wanted' => $wanted]];
        $repair = new SqlProjectionRowRepair($this->sql, $this->evidence);
        if ($rebuildCopy) {
            $plan[$copies] = [
                'before' => $copy,
                'wanted' => array_intersect_key($wanted, [
                    'id' => true, 'application_id' => true, 'status' => true, 'sealed_data' => true,
                ]),
            ];
            if (
                $copy !== null && $copy['sealed_data'] !== $wanted['sealed_data'] &&
                !$this->requests->copyFailsAuthentication($copy)
            ) {
                throw new CorruptHistoryException();
            }
        }
        $changed = $repair->changed($plan);
        if ($apply) {
            $repair->apply($plan);
        }
        $currentLive = $this->evidence->row($live, $id);
        if (
            ($apply && $repair->changed([['before' => $currentLive, 'wanted' => $wanted]])) ||
            (!$apply && $currentLive !== $before)
        ) {
            throw new ConcurrentModificationException();
        }
        if ($pending) {
            $this->assertPendingClaim($app, $id, $planned);
        }
        $currentCopy = $this->evidence->row($copies, $id);
        $copyChanged = $apply && $rebuildCopy
        ? $repair->changed([['before' => $currentCopy, 'wanted' => $plan[$copies]['wanted']]])
        : $currentCopy !== $copy;
        if (
            $copyChanged || $this->requests->revision($application) !== $revision ||
            ($workingResolution && $this->verifyWorkingResolutionAudits($record, $revision) !== $audits) ||
            $this->evidence->row('sis_applications', $app) !== $route ||
            $this->evidence->row('sis_persons', $person->value) !== $identity ||
            array_map($this->anchor(...), $streams) !== $anchors ||
            $this->evidence->receiptStamp($receipts, $budget) !== $stamp ||
            ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
        ) {
            throw new ConcurrentModificationException();
        }
        $budget->checkTime();
        if (!$apply && !$pending && $rebuildCopy) {
            $planned[$id] = [$live => $before, $copies => $copy];
        }
        return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
    }

    private function verifyWorkingResolutionAudits(#[\SensitiveParameter] array $record, int $revision): array
    {
        $q = $this->sql->quote(...);
        $count = $q('withdrawal_count');
        $opening = $q('opening_count');
        $closing = $q('closing_count');
        $action = $q('action');
        $actor = $q('actor_id');
        $audit = $this->sql->fetch(
            "SELECT COUNT(*) AS $count, "
            . "SUM(CASE WHEN $action = ? AND $actor = ? THEN 1 ELSE 0 END) AS $opening, "
            . "SUM(CASE WHEN $action = ? AND $actor = ? THEN 1 ELSE 0 END) AS $closing FROM "
            . $q('sis_audit') . ' WHERE ' . $q('subject_id') . " = ? AND $action IN (?, ?, ?, ?, ?)",
            [
                'admissions.withdrawal_request',
                $record['owner_user_id'],
                'admissions.withdrawal_' . $record['resolution']['action'],
                $record['resolution']['actor'],
                $record['application_id'],
                'admissions.withdrawal_request',
                'admissions.withdrawal_cancel',
                'admissions.withdrawal_decline',
                'admissions.withdrawal_approve',
                'admissions.withdrawal_direct',
            ],
            1,
        )[0];
        if ((int) $audit['withdrawal_count'] !== $revision || !$audit['opening_count'] || !$audit['closing_count']) {
            throw new CorruptHistoryException();
        }
        return $audit;
    }

    private function assertDecision(#[\SensitiveParameter] array $record, array $events): void
    {
        $decision = $record['resolution']['decision_id'] ?? null;
        $formal = in_array($record['status'], ['approved', 'withdrawn'], true);
        if (!$formal) {
            if ($events !== [] || $decision !== null) {
                throw new CorruptHistoryException();
            }
            return;
        }
        if (count($events) !== 1 || $decision === null) {
            throw new CorruptHistoryException();
        }

        $direct = $record['status'] === 'withdrawn';
        $event = $events[0];
        $fact = $event->event->metaParam('admission_withdrawal');
        $response = $record['resolution']['response'];
        $reason = $direct ? $response : 'Applicant request: ' . $record['reason'] . "\nStaff response: " . $response;
        if (
            $event->operation?->value !== $decision || $event->context->correlation?->value !== $decision ||
            $event->event->payload()['decision_id'] !== $decision ||
            $event->context->actor?->value !== $record['resolution']['actor'] ||
            $event->context->reason !== $reason || $fact['channel'] !== ($direct ? 'applicant' : 'staff') ||
            $fact['requested_by'] !== $record['owner_user_id'] ||
            $fact['requested_at'] !== $record['requested_at'] || $fact['policy_mode'] !== $record['policy_mode'] ||
            $fact['policy_revision'] !== $record['policy_revision']
        ) {
            throw new CorruptHistoryException();
        }
    }

    private function assertUnreadable(#[\SensitiveParameter] array $row): void
    {
        try {
            $this->requests->retained($row);
        } catch (CorruptHistoryException) {
            return;
        }
        throw new CorruptHistoryException();
    }

    private function assertPendingClaim(string $application, string $request, array $planned): void
    {
        foreach ([SqlAdmissionWithdrawalRepository::LIVE, SqlAdmissionWithdrawalRepository::COPIES] as $table) {
            foreach ($planned as $id => $snapshots) {
                if ($this->evidence->row($table, $id) !== $snapshots[$table]) {
                    throw new ConcurrentModificationException();
                }
            }
            $rows = $this->sql->rows($table, ['application_id' => $application, 'status' => 'pending'], count($planned) + 2);
            if (array_diff(array_column($rows, 'id'), [$request, ...array_keys($planned)]) !== []) {
                throw new CorruptHistoryException();
            }
        }
    }

    private function anchor(StreamReference $stream): ?array
    {
        $rows = $this->sql->rows('sis_history_streams', [
            'stream_type' => $stream->type, 'aggregate_id' => (string) $stream->aggregateId,
        ], 2);
        return $rows === [] ? null : $this->evidence->anchor($stream);
    }
}
