<?php

declare(strict_types=1);

namespace Domain\HumanResources\ValueObject;

use DateTimeImmutable;
use DateTimeZone;
use Domain\HumanResources\TimeEntry;
use Domain\Scheduling\TimeSlot;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\ValueObject\EntityId;

/** Protected original receipt for working time; subsequent decisions remain separate facts. */
final readonly class TimeSubmission
{
    public function __construct(public EntityId $actor, public string $intent, public TimeEntry $entry)
    {
        if (
            preg_match('/^[a-f0-9]{64}$/D', $intent) !== 1 || $entry->status !== 'pending'
            || $entry->version !== 0 || $entry->approvedBy !== null
        ) {
            throw new CorruptHistoryException();
        }
    }

    public static function intent(
        EntityId $employee,
        TimeSlot $work,
        ?EntityId $position,
        ?int $positionVersion,
    ): string {
        return TimeApprovalRules::hash([
            $employee->value, self::instant($work->startsAt), self::instant($work->endsAt),
            $position?->value, $positionVersion,
        ]);
    }

    private static function instant(DateTimeImmutable $at): string
    {
        return $at->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:sP');
    }

    public function data(): array
    {
        return ['actor_id' => $this->actor->value, 'intent' => $this->intent, 'entry' => [
            'id' => $this->entry->id->value, 'employee_id' => $this->entry->employeeId->value,
            'starts_at' => self::instant($this->entry->work->startsAt),
            'ends_at' => self::instant($this->entry->work->endsAt),
            'position_id' => $this->entry->positionId?->value, 'position_version' => $this->entry->positionVersion,
        ]];
    }

    public static function restore(array $data): self
    {
        self::keys($data, ['actor_id', 'intent', 'entry']);
        $entry = $data['entry'];
        self::keys($entry, ['id', 'employee_id', 'starts_at', 'ends_at', 'position_id', 'position_version']);
        foreach (['starts_at', 'ends_at'] as $field) {
            if (!is_string($entry[$field])) {
                throw new CorruptHistoryException();
            }
            $at = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', $entry[$field]);
            if ($at === false || self::instant($at) !== $entry[$field]) {
                throw new CorruptHistoryException();
            }
        }
        return new self(new EntityId($data['actor_id']), $data['intent'], new TimeEntry(
            new EntityId($entry['id']),
            new EntityId($entry['employee_id']),
            new TimeSlot(new DateTimeImmutable($entry['starts_at']), new DateTimeImmutable($entry['ends_at'])),
            positionId: $entry['position_id'] === null ? null : new EntityId($entry['position_id']),
            positionVersion: $entry['position_version'],
        ));
    }

    public function verify(TimeEntry $current): void
    {
        if (
            $current->id->value !== $this->entry->id->value
            || $current->employeeId->value !== $this->entry->employeeId->value
            || self::instant($current->work->startsAt) !== self::instant($this->entry->work->startsAt)
            || self::instant($current->work->endsAt) !== self::instant($this->entry->work->endsAt)
            || $current->positionId?->value !== $this->entry->positionId?->value
            || $current->positionVersion !== $this->entry->positionVersion
        ) {
            throw new CorruptHistoryException();
        }
    }

    private static function keys(array $data, array $expected): void
    {
        $actual = array_keys($data);
        sort($actual);
        sort($expected);
        if ($actual !== $expected) {
            throw new CorruptHistoryException();
        }
    }
}
