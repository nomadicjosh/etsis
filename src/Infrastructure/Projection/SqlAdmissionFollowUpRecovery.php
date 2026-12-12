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

    public function run(EntityId $application, EntityId $request, bool $apply, int $limit): string
    {
        if ($limit < 1 || $limit > 2000) {
            throw new InvalidArgumentException();
        }
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        return $this->transactions->run(function () use ($application, $request, $apply, $window, $budget): string {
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
            if ($copy === null && $before === null) {
                return 'not_found';
            }
            $source = $copy ?? $before;
            $item = $this->requests->retained($source);
            $record = $item->facts();
            $pending = $record['status'] === 'requested';
            $identity = $this->evidence->row('sis_persons', $person->value) ?? throw new CorruptHistoryException();
            if (
                $record['id'] !== $id || $record['application_id'] !== $app || $record['person_id'] !== $person->value ||
                ($before !== null && $before['application_id'] !== $app) ||
                ($copy !== null && (
                    $copy['application_id'] !== $app || $copy['status'] !== $record['status'] ||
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
            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            $wanted = SqlAdmissionChangeRequestRepository::columns($item) + ['sealed_data' => $source['sealed_data']];
            $plan = [$live => ['before' => $before, 'wanted' => $wanted]];
            $repair = new SqlProjectionRowRepair($this->sql, $this->evidence);
            $changed = $repair->changed($plan);
            if ($apply) {
                $repair->apply($plan);
            } elseif ($this->evidence->row($live, $id) !== $before) {
                throw new ConcurrentModificationException();
            }
            if ($pending) {
                $this->assertPendingClaim($app, $id, $record['area']);
            }
            if (
                $this->evidence->row($copies, $id) !== $copy ||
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
        });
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
