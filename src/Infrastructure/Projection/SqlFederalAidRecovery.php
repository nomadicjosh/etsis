<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Access\Repository\AccessRepository;
use Domain\Aid\Service\EligibilityLedger;
use Domain\Aid\Service\EligibilitySources;
use Domain\Aid\Service\IsirLedger;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventEvidence;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;
use InvalidArgumentException;

final readonly class SqlFederalAidRecovery
{
    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(
        private SqlRecords $sql,
        HistoricalEventStore $history,
        private HistoricalEventEvidence $recordedEvents,
        private EligibilityLedger $eligibility,
        private EligibilitySources $sources,
        private IsirLedger $isir,
        private AccessRepository $roles,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
    }

    public function run(EntityId $id, bool $application, bool $apply, int $limit): string
    {
        if ($limit < 1 || $limit > 2000) {
            throw new InvalidArgumentException();
        }
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $table = $application ? 'sis_isir_applications' : 'sis_aid_eligibility';
        $stream = $application ? $this->isir->stream($id) : $this->eligibility->stream($id);
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);

        return $this->transactions->run(function () use ($id, $application, $apply, $window, $table, $stream, $budget) {
            if ($apply) {
                $this->roles->lock();
            }
            $before = $this->evidence->row($table, $id->value);
            $peopleBefore = $application ? $this->isir->records->people($id) : [];
            $heads = $this->sql->rows('sis_history_streams', [
                'stream_type' => $stream->type, 'aggregate_id' => $id->value,
            ], 1);
            if ($heads === []) {
                if ($before !== null || $peopleBefore !== []) {
                    throw new CorruptHistoryException();
                }
                return 'unrecorded';
            }
            $anchor = $this->evidence->anchor($stream);
            $record = $application ? $this->isir->recorded($id, $budget) : $this->eligibility->recorded($id, $budget);
            if (($record['version'] ?? null) !== (int) $anchor['version']) {
                throw new CorruptHistoryException();
            }
            $receipts = [];
            foreach ($record['history'] as $decision) {
                if (isset($receipts[$decision['operation_id']])) {
                    throw new CorruptHistoryException();
                }
                $receipts[$decision['operation_id']] = ['stream' => $anchor['id'], 'count' => 1];
            }
            $last = $record['history'][array_key_last($record['history'])];
            $people = $peopleBefore;
            if ($application) {
                $wanted = IsirLedger::header($record['state'], $record['version'], $last['event_id'])
                    + ['people_indexed' => 1];
                $people = IsirLedger::people($record['history']);
                foreach ($people as $personId) {
                    if ($this->evidence->row('sis_persons', $personId) === null) {
                        throw new CorruptHistoryException();
                    }
                }
            } else {
                $hasPell = array_any(
                    $record['history'],
                    static fn (array $item): bool => isset($item['definition']['pell_review']),
                );
                if ($hasPell) {
                    return 'unsupported_scope';
                }
                $wanted = $this->eligibilityHeader($id, $record, $budget, $apply);
            }
            $wanted = ['id' => $id->value] + $wanted;
            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            $repair = new SqlProjectionRowRepair($this->sql, $this->evidence);
            $plan = [$table => ['before' => $before, 'wanted' => $wanted]];
            $changed = $repair->changed($plan) || $peopleBefore !== $people;
            if ($apply && $changed) {
                $repair->apply($plan);
                if ($application && $peopleBefore !== $people) {
                    $this->isir->records->indexPeople($id, $people);
                }
            }
            $after = $this->evidence->row($table, $id->value);
            $projectionChanged = $apply
            ? $repair->changed([$table => ['before' => $after, 'wanted' => $wanted]])
            : $after !== $before;
            if (
                $projectionChanged ||
                ($application && $this->isir->records->people($id) !== ($apply ? $people : $peopleBefore)) ||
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

    private function eligibilityHeader(EntityId $id, array $record, HistoryReadBudget $budget, bool $apply): array
    {
        $definition = $record['definition'];
        if ($apply) {
            $this->sql->lock('sis_persons', $definition['person_id'], 'id');
            $this->sql->lock('sis_students', $definition['student_id'], 'id');
            $this->eligibility->records->lockTerm(new EntityId($definition['period']['id']));
        }
        $person = $this->evidence->row('sis_persons', $definition['person_id']);
        $student = $this->evidence->row('sis_students', $definition['student_id']);
        $period = $this->evidence->row('sis_terms', $definition['period']['id']);
        if ($person === null || $period === null || ($student['person_id'] ?? null) !== $definition['person_id']) {
            throw new CorruptHistoryException();
        }
        $routes = $this->sql->rows('sis_aid_eligibility', [
            'pursuit_id' => $definition['pursuit_id'], 'year' => $definition['year'], 'period_id' => $period['id'],
        ], 1);
        if ($routes !== [] && $routes[0]['id'] !== $id->value) {
            throw new CorruptHistoryException();
        }
        $checked = [];
        foreach ($record['history'] as $decision) {
            $saved = $decision['definition'];
            $key = LedgerSchema::hash([$saved['sources'], $saved['program']]);
            if (isset($checked[$key])) {
                continue;
            }
            $this->sources->verify($saved, $budget);
            $isir = $saved['sources']['isir'];
            $references = [$isir, ...$isir['coordination']['sources']];
            if ($saved['sources']['sap'] !== null) {
                $sap = $saved['sources']['sap'];
                array_push($references, $sap, $sap['assessment']);
            }
            foreach ($references as $reference) {
                $budget->checkTime();
                $this->recordedEvents->recordedEvent(new EntityId($reference['event_id']));
            }
            $checked[$key] = true;
        }
        $last = $record['history'][array_key_last($record['history'])];
        return EligibilityLedger::header($definition, $record['version'], $last['event_id']);
    }
}
