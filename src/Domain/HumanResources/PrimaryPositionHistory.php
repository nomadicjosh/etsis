<?php

declare(strict_types=1);

namespace Domain\HumanResources;

use Codefy\Domain\Aggregate\EventSourcedAggregate;
use Domain\HumanResources\Event\PrimaryPositionWasRecorded;
use Domain\HumanResources\Event\PrimaryPositionScheduleWasRecorded;
use Domain\HumanResources\ValueObject\PrimaryPosition;
use Domain\HumanResources\ValueObject\PrimaryPositionPlan;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\ValueObject\EntityId;

final class PrimaryPositionHistory extends EventSourcedAggregate implements \JsonSerializable
{
    private ?PrimaryPosition $designation = null;
    private ?string $operation = null;
    private ?array $planned = null;
    private ?string $applyingOn = null;
    private int $designationVersion = 0;
    private array $operations = [];
    private array $planReceipts = [];

    /** @param array<string,mixed> $payload */
    public static function validate(#[\SensitiveParameter] array $payload): void
    {
        if (
            count($payload) !== 4 ||
            array_diff(array_keys($payload), [
                "operation_id",
                "previous_operation_id",
                "facts",
                "intent",
            ]) !== [] ||
            !is_string($payload["intent"]) ||
            preg_match('/^[a-f0-9]{64}$/D', $payload["intent"]) !== 1
        ) {
            throw new CorruptHistoryException();
        }
        new EntityId($payload["operation_id"]);
        if ($payload["previous_operation_id"] !== null) {
            new EntityId($payload["previous_operation_id"]);
        }
        PrimaryPosition::restore($payload["facts"]);
    }
    public function accept(StoredEvent $stored): void
    {
        if (
            !($stored->event instanceof PrimaryPositionWasRecorded
                || $stored->event instanceof PrimaryPositionScheduleWasRecorded)
            || $stored->context->origin !== "command"
            || $stored->context->actor === null
            || $stored->context->reason === null
            || $stored->context->effectiveAt === null
            || $stored->context->correlation?->value !==
                ($stored->event->payload()["operation_id"] ?? null)
            || isset($this->operations[$stored->event->payload()['operation_id'] ?? ''])
        ) {
            throw new CorruptHistoryException();
        }
        $on = $stored->context->effectiveAt->format('Y-m-d');
        if ($stored->event instanceof PrimaryPositionScheduleWasRecorded) {
            $data = $stored->event->payload();
            PrimaryPositionPlan::validate($data);
            if (
                $stored->context->causation?->value !== $data['replaces_operation_id']
                || $data['intent'] !== PrimaryPositionPlan::intent(
                    new EntityId($data['employee_id']),
                    $stored->context->actor,
                    $data['version'] - 1,
                    $data['action'],
                    $data['action'] === 'scheduled' && $data['selection'] !== null
                    ? new EntityId($data['selection']['id']) : null,
                    $data['action'] === 'scheduled' ? ($data['selection']['version'] ?? null) : null,
                    $data['action'] === 'scheduled' ? $data['effective_on'] : null,
                    $stored->context->reason,
                )
            ) {
                throw new CorruptHistoryException();
            }
            $this->applySchedule($stored->event, $on);
            $this->planReceipts[$data['operation_id']] = ['data' => $data, 'actor' => $stored->context->actor];
        } else {
            $this->applyRecord($stored->event, $on);
        }
        $this->operations[$stored->event->payload()['operation_id']] = true;
    }
    public function applyRecord(PrimaryPositionWasRecorded $event, string $on): void
    {
        if (
            !$event->aggregateId()->equals($this->aggregateId()) ||
            $event->playhead() !== $this->playhead() + 1
        ) {
            throw new CorruptHistoryException();
        }
        self::validate($event->payload());
        $this->applyingOn = $on;
        $this->applyThat($event);
        $this->playhead = $event->playhead();
    }
    public function whenPrimaryPositionWasRecorded(PrimaryPositionWasRecorded $event): void
    {
        $payload = $event->payload();
        $next = PrimaryPosition::restore($payload["facts"]);
        if (
            $next->employee->value !== (string) $this->aggregateId() ||
            $next->version !== $event->playhead() ||
            $payload["previous_operation_id"] !== $this->operation ||
            $payload["operation_id"] === $this->operation ||
            $next->selection === ($this->applyingOn === null
                ? $this->designation()->selection : $this->currentOn($this->applyingOn)->selection)
        ) {
            throw new CorruptHistoryException();
        }
        $this->designation = $next;
        $this->designationVersion = $next->version;
        if ($this->planned !== null && $this->planned['effective_on'] <= $this->applyingOn) {
            $this->planned = null;
        }
        $this->operation = $payload["operation_id"];
    }
    public function designation(): PrimaryPosition
    {
        return $this->designation ??
        new PrimaryPosition(new EntityId((string) $this->aggregateId()), null, 0);
    }
    public function operation(): ?string
    {
        return $this->operation;
    }

    /** Internal current/future resolution from this complete prefix, not a general past-date query. */
    public function currentOn(string $on): PrimaryPosition
    {
        \Domain\HumanResources\EmployeePosition::date($on, 'on');
        $due = $this->planned !== null && $this->planned['effective_on'] <= $on;
        return new PrimaryPosition(
            new EntityId((string) $this->aggregateId()),
            $due ? $this->planned['selection'] : $this->designation()->selection,
            $due ? $this->planned['version'] : $this->designationVersion
        );
    }

    public function futureOn(string $on): ?array
    {
        return $this->planned !== null && $this->planned['effective_on'] > $on ? $this->planned : null;
    }

    public function applySchedule(PrimaryPositionScheduleWasRecorded $event, string $on): void
    {
        $data = $event->payload();
        PrimaryPositionPlan::validate($data);
        $selection = (new PrimaryPosition(
            new EntityId($data['employee_id']),
            $data['selection'],
            $data['version']
        ))->selection;
        $future = $this->futureOn($on);
        if (
            !$event->aggregateId()->equals($this->aggregateId()) || $event->playhead() !== $this->playhead() + 1
            || $data['version'] !== $event->playhead() || $data['recorded_on'] !== $on
            || $data['employee_id'] !== (string) $this->aggregateId()
            || $data['previous_operation_id'] !== $this->operation || $data['operation_id'] === $this->operation
            || $data['replaces_operation_id'] !== ($future['operation_id'] ?? null)
            || ($data['action'] === 'cancelled' && ($future === null
                || $data['effective_on'] !== $future['effective_on'] || $selection !== $future['selection']))
            || ($data['action'] === 'scheduled' && ($selection === $this->currentOn($on)->selection
                || ($future !== null && $selection === $future['selection']
                    && $data['effective_on'] === $future['effective_on'])))
        ) {
            throw new CorruptHistoryException();
        }
        $base = $this->currentOn($on);
        $this->designation = new PrimaryPosition(
            new EntityId($data['employee_id']),
            $base->selection,
            $data['version'],
        );
        $this->designationVersion = $base->version;
        $this->planned = $data['action'] === 'scheduled'
        ? ['operation_id' => $data['operation_id'], 'effective_on' => $data['effective_on'],
                'selection' => $selection, 'version' => $data['version']] : null;
        $this->operation = $data['operation_id'];
        $this->playhead = $data['version'];
    }

    public function planReceipt(EntityId $operation): ?array
    {
        return $this->planReceipts[$operation->value] ?? null;
    }

    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    public function __debugInfo(): array
    {
        return ['primary_position_history' => '[protected]'];
    }
}
