<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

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
use Infrastructure\Persistence\Repository\SqlSubmissionProjection;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlApplicationIntakeRecovery
{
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
            $route = $this->evidence->row('sis_applications', $application->value);
            if ($route === null) {
                return 'not_found';
            }
            $person = new EntityId($route['person_id']);
            if ($apply) {
                $this->applications->lockPerson($person);
                $this->applications->lockApplication($application);
            }
            if ($this->evidence->row('sis_applications', $application->value) !== $route) {
                throw new ConcurrentModificationException('The application route changed.');
            }
            $identity = $this->evidence->row('sis_persons', $person->value) ?? throw new CorruptHistoryException();
            $before = $this->evidence->row('sis_application_intake', $application->value);
            $streams = [
                'admission_decision' => new StreamReference(
                    new AdmissionDecisionId($application->value),
                    'admission_decision',
                ),
                'matriculation' => new StreamReference(new MatriculationId($application->value), 'matriculation'),
            ];
            $anchors = array_map($this->anchor(...), $streams);
            $current = $this->applications->application($application);
            $receipts = [];
            $inspection = $this->ledger->inspect(
                $current,
                $budget,
                static function (StoredEvent $event, string $type) use (&$receipts, $anchors): void {
                    $stream = $anchors[$type]['id'] ?? throw new CorruptHistoryException();
                    SqlProjectionRecoveryEvidence::registerReceipt($receipts, $event, $stream);
                },
            );
            if (
                (int) ($anchors['admission_decision']['version'] ?? 0) !== $inspection['decision_position'] ||
                (int) ($anchors['matriculation']['version'] ?? 0) !== $inspection['matriculation_position']
            ) {
                throw new CorruptHistoryException();
            }
            $receiptStamp = $this->evidence->verifyReceipts($receipts, $budget);
            $fact = $inspection['submission_fact'];
            if ($fact === null && $before !== null) {
                throw new CorruptHistoryException();
            }
            $wanted = $fact === null ? null : SqlSubmissionProjection::snapshot($fact);
            $changed = !$this->same($before, $wanted);
            if ($fact !== null) {
                $this->verifySourceClaim($application, $fact->event);
            }
            if ($this->evidence->row('sis_application_intake', $application->value) !== $before) {
                throw new ConcurrentModificationException('The intake view changed.');
            }
            if ($apply && $changed) {
                if ($before === null) {
                    $this->sql->insert('sis_application_intake', $wanted);
                } elseif ($this->sql->update('sis_application_intake', $wanted, ['id' => $application->value]) !== 1) {
                    throw new ConcurrentModificationException('The intake view changed.');
                }
                new SqlSubmissionProjection($this->sql)->verify($fact);
            }
            $after = $this->evidence->row('sis_application_intake', $application->value);
            if (
                !$this->same($after, $apply ? $wanted : $before) ||
                $anchors !== array_map($this->anchor(...), $streams) ||
                $receiptStamp !== $this->evidence->receiptStamp($receipts, $budget) ||
                $this->evidence->row('sis_applications', $application->value) !== $route ||
                $this->evidence->row('sis_persons', $person->value) !== $identity ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException('The intake recovery boundary changed.');
            }
            if ($fact !== null) {
                $this->verifySourceClaim($application, $fact->event);
            }
            $budget->checkTime();
            return match (true) {
                $fact === null => 'unrecorded',
                !$changed => 'ready',
                $apply => 'applied',
                default => 'needs_reconciliation',
            };
        });
    }

    private function same(?array $actual, ?array $expected): bool
    {
        if ($actual === null || $expected === null) {
            return $actual === $expected;
        }
        ksort($actual);
        ksort($expected);
        return $actual === $expected;
    }

    private function anchor(StreamReference $stream): ?array
    {
        $rows = $this->sql->rows('sis_history_streams', [
            'stream_type' => $stream->type, 'aggregate_id' => (string) $stream->aggregateId,
        ], 2);
        if ($rows === []) {
            return null;
        }
        return $this->evidence->anchor($stream);
    }

    private function verifySourceClaim(EntityId $application, EntityId $source): void
    {
        $claims = $this->sql->rows('sis_application_intake', ['source_event_id' => $source->value], 2);
        if (count($claims) > 1 || ($claims !== [] && $claims[0]['id'] !== $application->value)) {
            throw new CorruptHistoryException();
        }
    }
}
