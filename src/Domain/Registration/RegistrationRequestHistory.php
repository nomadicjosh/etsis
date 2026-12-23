<?php

declare(strict_types=1);

namespace Domain\Registration;

use Codefy\Domain\Aggregate\EventSourcedAggregate;
use Domain\Registration\Enum\RegistrationDenialReason;
use Domain\Registration\Event\RegistrationRequestWasDenied;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\ValueObject\EntityId;

/** Denied registration confirmations for one student and one section, in accepted journal order. */
final class RegistrationRequestHistory extends EventSourcedAggregate
{
    public const array FIELDS = ['operation_id', 'student_id', 'section_id', 'reason_code', 'by_staff'];

    private ?array $scope = null;
    /** @var array<string, true> */
    private array $seen = [];
    /** @var list<array<string, mixed>> */
    private array $denials = [];

    public static function validate(#[\SensitiveParameter] array $data): void
    {
        try {
            if (count($data) !== count(self::FIELDS) || array_diff(array_keys($data), self::FIELDS) !== []) {
                throw new CorruptHistoryException();
            }
            foreach (['operation_id', 'student_id', 'section_id'] as $key) {
                if (!is_string($data[$key])) {
                    throw new CorruptHistoryException();
                }
                new EntityId($data[$key]);
            }
            if (!is_string($data['reason_code']) || !is_bool($data['by_staff'])) {
                throw new CorruptHistoryException();
            }
            RegistrationDenialReason::from($data['reason_code']);
        } catch (\Throwable) {
            throw new CorruptHistoryException();
        }
    }

    public function accept(StoredEvent $stored): void
    {
        $event = $stored->event;
        if (
            !($event instanceof RegistrationRequestWasDenied) ||
            !$event->aggregateId()->equals($this->aggregateId()) ||
            $event->playhead() !== $this->playhead() + 1 ||
            $stored->context->origin !== 'command' ||
            $stored->context->actor === null ||
            $stored->context->effectiveAt === null ||
            $stored->context->correlation?->value !== ($event->payload()['operation_id'] ?? null)
        ) {
            throw new CorruptHistoryException();
        }
        $this->applyThat($event);
        $this->playhead = $event->playhead();
        $this->denials[] = [
            'operation_id' => $event->payload()['operation_id'],
            'reason_code' => $event->payload()['reason_code'],
            'by_staff' => $event->payload()['by_staff'],
            'recorded_at' => $stored->context->effectiveAt->format(DATE_ATOM),
            'position' => $event->playhead(),
        ];
    }

    public function whenRegistrationRequestWasDenied(RegistrationRequestWasDenied $event): void
    {
        self::validate($data = $event->payload());
        $scope = ['student_id' => $data['student_id'], 'section_id' => $data['section_id']];
        if (($this->scope !== null && $scope !== $this->scope) || isset($this->seen[$data['operation_id']])) {
            throw new CorruptHistoryException();
        }
        $this->scope = $scope;
        $this->seen[$data['operation_id']] = true;
    }

    public function denied(EntityId $operation): bool
    {
        return isset($this->seen[$operation->value]);
    }

    public function scopeMatches(EntityId $student, EntityId $section): bool
    {
        return $this->scope === null
        || $this->scope === ['student_id' => $student->value, 'section_id' => $section->value];
    }

    /** @return list<array<string, mixed>> newest first */
    public function denials(): array
    {
        return array_reverse($this->denials);
    }
}
