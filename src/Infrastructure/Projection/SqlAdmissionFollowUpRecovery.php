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
use Infrastructure\Persistence\Repository\SqlAdmissionChangeRequestRepository;
use Infrastructure\Persistence\SqlRecords;
use InvalidArgumentException;

final readonly class SqlAdmissionFollowUpRecovery
{
    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(
        private SqlRecords $sql,
        HistoricalEventStore $history,
        private AdmissionsRepository $applications,
        private AdmissionDecisionLedger $ledger,
        private SqlAdmissionChangeRequestRepository $requests,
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
            foreach ($requests as $request) {
                $status = $this->repair($application, $request, $apply, $window, $budget, $rebuildCopy, $batch);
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

    private function repair(
        EntityId $application,
        EntityId $request,
        bool $apply,
        ?MaintenanceState $window,
        HistoryReadBudget $budget,
        bool $rebuildCopy,
        bool $batch,
    ): string {
        $live = SqlAdmissionChangeRequestRepository::TABLE;
        $copies = SqlAdmissionChangeRequestRepository::COPIES;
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
        $item = $this->requests->retained($source);
        $record = $item->facts();
        $pending = $record['status'] === 'requested';
        $identity = $this->evidence->row('sis_persons', $person->value) ?? throw new CorruptHistoryException();
        if (
            $record['id'] !== $id || $record['application_id'] !== $app || $record['person_id'] !== $person->value ||
            ($before !== null && $before['application_id'] !== $app) ||
            ($copy !== null && (
                $copy['application_id'] !== $app || (!$rebuildCopy && $copy['status'] !== $record['status']) ||
                $copy['area'] !== $record['area']
            )) ||
            $record['application_revision'] > (int) $route['version']
        ) {
            throw new CorruptHistoryException();
        }
        foreach ($record['receipts'] as $receipt) {
            if ($receipt['application_revision'] > (int) $route['version']) {
                throw new CorruptHistoryException();
            }
        }
        if ($before !== null && $before['sealed_data'] !== $source['sealed_data']) {
            $this->assertUnreadable($before);
        }
        if ($pending) {
            $this->assertPendingClaim($app, $id, $record['area']);
        }

        $streams = [
            'admission_decision' => new StreamReference(new AdmissionDecisionId($app), 'admission_decision'),
            'matriculation' => new StreamReference(new MatriculationId($app), 'matriculation'),
        ];
        $anchors = array_map($this->anchor(...), $streams);
        $receipts = [];
        $inspection = $this->ledger->inspect(
            $this->applications->application($application),
            $budget,
            static function (StoredEvent $event, string $type) use (&$receipts, $anchors): void {
                $stream = $anchors[$type]['id'] ?? throw new CorruptHistoryException();
                SqlProjectionRecoveryEvidence::registerReceipt($receipts, $event, $stream);
            },
        );
        if (
            (int) ($anchors['admission_decision']['version'] ?? 0) !== $inspection['decision_position'] ||
            (int) ($anchors['matriculation']['version'] ?? 0) !== $inspection['matriculation_position'] ||
            ($record['area'] === 'answers' && $inspection['submission_fact']?->channel !== 'form')
        ) {
            throw new CorruptHistoryException();
        }
        $audits = $rebuildCopy || $pending || $batch ? $this->verifyRequestAudit($record) : null;
        $stamp = $this->evidence->verifyReceipts($receipts, $budget);
        $wanted = SqlAdmissionChangeRequestRepository::columns($item) + ['sealed_data' => $source['sealed_data']];
        $plan = [$live => ['before' => $before, 'wanted' => $wanted]];
        $repair = new SqlProjectionRowRepair($this->sql, $this->evidence);
        if ($rebuildCopy) {
            $plan[$copies] = [
                'before' => $copy,
                'wanted' => array_intersect_key($wanted, [
                    'id' => true, 'application_id' => true, 'area' => true, 'status' => true, 'sealed_data' => true,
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
        $current = $this->evidence->row($live, $id);
        if (
            ($apply && $repair->changed([['before' => $current, 'wanted' => $wanted]])) ||
            (!$apply && $current !== $before)
        ) {
            throw new ConcurrentModificationException();
        }
        if ($pending) {
            $this->assertPendingClaim($app, $id, $record['area']);
        }
        $currentCopy = $this->evidence->row($copies, $id);
        $copyChanged = $apply && $rebuildCopy
        ? $repair->changed([['before' => $currentCopy, 'wanted' => $plan[$copies]['wanted']]])
        : $currentCopy !== $copy;
        if (
            $copyChanged ||
            ($audits !== null && $this->verifyRequestAudit($record) !== $audits) ||
            $this->evidence->row('sis_applications', $app) !== $route ||
            $this->evidence->row('sis_persons', $person->value) !== $identity ||
            array_map($this->anchor(...), $streams) !== $anchors ||
            $this->evidence->receiptStamp($receipts, $budget) !== $stamp ||
            ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
        ) {
            throw new ConcurrentModificationException();
        }
        $budget->checkTime();
        return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
    }

    private function verifyRequestAudit(#[\SensitiveParameter] array $record): array
    {
        $expected = ['admissions.change_requested' => $record['owner_user_id']];
        if ($record['status'] !== 'requested') {
            $action = $record['status'] === 'closed' ? 'close' : 'cancel';
            $expected['admissions.change_request_' . $action] = $record['receipts'][$action]['actor_id'];
        }

        $q = $this->sql->quote(...);
        $audits = $this->sql->fetch(
            'SELECT ' . $q('id') . ', ' . $q('action') . ', ' . $q('actor_id') . ' FROM ' . $q('sis_audit')
            . ' WHERE ' . $q('subject_id') . ' = ? AND ' . $q('action') . ' IN (?, ?, ?) ORDER BY ' . $q('id'),
            [$record['id'], 'admissions.change_requested', 'admissions.change_request_close', 'admissions.change_request_cancel'],
            3,
        );
        $actual = array_column($audits, 'actor_id', 'action');
        ksort($expected);
        ksort($actual);
        if (count($audits) !== count($expected) || $actual !== $expected) {
            throw new CorruptHistoryException();
        }
        return $audits;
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

    private function assertPendingClaim(string $application, string $request, string $area): void
    {
        foreach ([SqlAdmissionChangeRequestRepository::TABLE, SqlAdmissionChangeRequestRepository::COPIES] as $table) {
            $key = ['application_id' => $application, 'status' => 'requested', 'area' => $area];
            $rows = $this->sql->rows($table, $key, 2);
            if ($rows !== [] && array_column($rows, 'id') !== [$request]) {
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
