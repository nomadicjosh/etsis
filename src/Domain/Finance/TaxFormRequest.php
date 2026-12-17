<?php

declare(strict_types=1);

namespace Domain\Finance;

use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

/** Private office correspondence. No tax amounts, identifiers, address or form content. */
final readonly class TaxFormRequest
{
    public function __construct(
        public EntityId $id,
        public EntityId $student,
        public EntityId $person,
        public EntityId $owner,
        public int $year,
        public string $kind,
        public string $requestedAt,
        public string $status = 'open',
        public ?EntityId $resolvedBy = null,
        public ?string $resolvedAt = null,
    ) {
        if (
            !in_array($kind, ['copy', 'correction'], true) || $year < 1000 || $year > 9999 ||
            !self::timestamp($requestedAt) || $year > (int) substr($requestedAt, 0, 4) ||
            ($status === 'open' ? $resolvedBy !== null || $resolvedAt !== null :
                !$this->allows($status) || $resolvedBy === null || $resolvedAt === null ||
                !self::timestamp($resolvedAt) || $resolvedAt < $requestedAt ||
                (($resolvedBy->value === $owner->value) !== ($status === 'cancelled')))
        ) {
            throw new InvalidArgumentException('Invalid tax form request.');
        }
    }

    private static function timestamp(string $time): bool
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $time);
        return $date !== false && $date->format('Y-m-d\TH:i:s\Z') === $time;
    }

    private function allows(string $status): bool
    {
        return in_array($status, ['cancelled', 'contact', $this->kind === 'copy' ? 'mailed' : 'reviewed'], true);
    }

    public function finish(EntityId $actor, string $status, string $at): self
    {
        if ($this->status !== 'open') {
            if ($this->status === $status && $this->resolvedBy?->value === $actor->value) {
                return $this;
            }
            throw new ConcurrentModificationException('Reopen the tax form request.');
        }
        return new self(
            $this->id,
            $this->student,
            $this->person,
            $this->owner,
            $this->year,
            $this->kind,
            $this->requestedAt,
            $status,
            $actor,
            $at,
        );
    }

    public function view(): array
    {
        return [
            'id' => $this->id->value,
            'student_id' => $this->student->value,
            'year' => $this->year,
            'kind' => $this->kind,
            'requested_at' => $this->requestedAt,
            'status' => $this->status,
            'resolved_at' => $this->resolvedAt,
        ];
    }

    public function facts(): array
    {
        return $this->view() + [
            'purpose' => '1098-t-request',
            'person_id' => $this->person->value,
            'owner_user_id' => $this->owner->value,
            'resolved_by' => $this->resolvedBy?->value,
        ];
    }

    public static function restore(#[\SensitiveParameter] array $facts): self
    {
        $fields = [
            'id', 'student_id', 'year', 'kind', 'requested_at', 'status', 'resolved_at',
            'purpose', 'person_id', 'owner_user_id', 'resolved_by',
        ];
        if (array_keys($facts) !== $fields) {
            throw new CorruptHistoryException();
        }
        $record = new self(
            new EntityId($facts['id']),
            new EntityId($facts['student_id']),
            new EntityId($facts['person_id']),
            new EntityId($facts['owner_user_id']),
            $facts['year'],
            $facts['kind'],
            $facts['requested_at'],
            $facts['status'],
            $facts['resolved_by'] === null ? null : new EntityId($facts['resolved_by']),
            $facts['resolved_at'],
        );
        if ($record->facts() !== $facts) {
            throw new CorruptHistoryException();
        }
        return $record;
    }
}
