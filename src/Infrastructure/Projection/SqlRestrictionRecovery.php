<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\PersonRestrictions;
use Domain\Student\Repository\RestrictionRepository;
use Domain\Student\ValueObject\PersonRestrictionsId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlRestrictionRecovery
{
    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private RestrictionRepository $restrictions,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
    }

    public function run(EntityId $person, bool $apply, int $limit): string
    {
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        return $this->transactions->run(function () use ($person, $apply, $window, $budget): string {
            if ($apply) {
                $this->restrictions->lockPerson($person);
            }
            $identity = $this->evidence->row('sis_persons', $person->value) ?? throw new CorruptHistoryException();
            $stream = new StreamReference(new PersonRestrictionsId($person->value), 'person_restrictions');
            $heads = $this->sql->rows('sis_history_streams', [
                'stream_type' => $stream->type, 'aggregate_id' => $person->value,
            ], 1);
            if ($heads === []) {
                return 'unrecorded';
            }

            $anchor = $this->evidence->anchor($stream);
            $root = PersonRestrictions::root($stream->aggregateId);
            $cursor = null;
            $receipts = [];
            do {
                $page = $budget->page($this->history, $stream, $cursor);
                if ($page->throughVersion !== (int) $anchor['version']) {
                    throw new ConcurrentModificationException('The restriction history changed.');
                }
                if ($page->throughVersion > PersonRestrictions::MAX_EVENTS) {
                    throw new HistoryReadLimitException();
                }
                foreach ($page->events as $event) {
                    $root->acceptHistorical($event->event);
                    SqlProjectionRecoveryEvidence::registerReceipt($receipts, $event, $anchor['id']);
                }
                $cursor = $page->nextCursor;
            } while ($cursor !== null);
            if ($root->playhead() !== (int) $anchor['version']) {
                throw new CorruptHistoryException();
            }
            $receiptStamp = $this->evidence->verifyReceipts($receipts, $budget);
            $before = $this->inventory($person);
            $wanted = $root->restrictions();
            if (array_diff_key($before, $wanted) !== []) {
                throw new CorruptHistoryException();
            }
            $officeRoutes = [];
            $plan = [];
            foreach ($wanted as $id => $restriction) {
                $budget->checkTime();
                $row = $this->evidence->row('sis_restrictions', $id);
                if ($row !== ($before[$id] ?? null)) {
                    throw new CorruptHistoryException();
                }
                $office = $this->evidence->row('sis_restriction_offices', $id);
                $officeRoutes[$id] = $office;
                $recordedOffice = $root->offices()[$id] ?? null;
                if ($recordedOffice !== null && ($office['office_id'] ?? null) !== $recordedOffice) {
                    // Working assignment, follow-up and its review history are not fully represented in this stream.
                    throw new CorruptHistoryException();
                }
                $facts = $restriction->facts();
                $facts['blocks_staff'] = (int) $facts['blocks_staff'];
                $plan[$id] = $facts;
            }

            $changed = false;
            foreach ($plan as $id => $facts) {
                $budget->checkTime();
                $old = $before[$id] ?? null;
                if ($this->matches($old, $facts)) {
                    continue;
                }
                $changed = true;
                if ($apply) {
                    if ($this->evidence->row('sis_restrictions', $id) !== $old) {
                        throw new ConcurrentModificationException('A restriction view changed.');
                    }
                    if ($old === null) {
                        $this->sql->insert('sis_restrictions', $facts);
                    } elseif ($this->sql->update('sis_restrictions', $facts, ['id' => $id]) !== 1) {
                        throw new ConcurrentModificationException('A restriction view changed.');
                    }
                }
            }
            $after = $this->inventory($person);
            if ($apply) {
                if (array_keys($after) !== array_keys($this->sorted($plan))) {
                    throw new ConcurrentModificationException('The restriction inventory changed.');
                }
                foreach ($plan as $id => $facts) {
                    if (!$this->matches($after[$id], $facts)) {
                        throw new ConcurrentModificationException('A restriction view changed.');
                    }
                }
            } elseif ($after !== $before) {
                throw new ConcurrentModificationException('The restriction inventory changed.');
            }
            foreach ($officeRoutes as $id => $office) {
                $budget->checkTime();
                if ($this->evidence->row('sis_restriction_offices', $id) !== $office) {
                    throw new ConcurrentModificationException('An office route changed.');
                }
            }
            if (
                $this->evidence->anchor($stream) !== $anchor ||
                $this->evidence->receiptStamp($receipts, $budget) !== $receiptStamp ||
                $this->evidence->row('sis_persons', $person->value) !== $identity ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException('The restriction recovery boundary changed.');
            }
            $budget->checkTime();
            return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
    }

    private function inventory(EntityId $person): array
    {
        $rows = $this->sql->rows(
            'sis_restrictions',
            ['person_id' => $person->value],
            PersonRestrictions::MAX_RESTRICTIONS + 1,
        );
        if (count($rows) > PersonRestrictions::MAX_RESTRICTIONS) {
            throw new HistoryReadLimitException();
        }
        $byId = array_column($rows, null, 'id');
        if (count($byId) !== count($rows)) {
            throw new CorruptHistoryException();
        }
        return $this->sorted($byId);
    }

    private function sorted(array $rows): array
    {
        ksort($rows);
        return $rows;
    }

    private function matches(?array $row, array $facts): bool
    {
        if ($row === null) {
            return false;
        }
        foreach ($facts as $key => $value) {
            if (!array_key_exists($key, $row)) {
                return false;
            }
            if (is_int($value) ? (string) $row[$key] !== (string) $value : $row[$key] !== $value) {
                return false;
            }
        }
        return true;
    }
}
