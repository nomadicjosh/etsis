<?php

declare(strict_types=1);

namespace Domain\Gradebook;

use Codefy\Domain\Aggregate\EventSourcedAggregate;
use Domain\Gradebook\Event\ArchivedMarkAttributionWasVoided;
use Domain\Gradebook\Event\ArchivedMarkWasAttributed;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\ValueObject\EntityId;

final class ArchivedMarkAttribution extends EventSourcedAggregate
{
    public const array FIELDS = [
        'mark_id', 'student_id', 'section_id', 'enrollment_id', 'kind', 'source_hash',
        'evidence_reference', 'reason',
    ];

    public const array VOID_FIELDS = [...self::FIELDS, 'target_operation_id'];

    private ?StoredEvent $last = null;

    public function accept(StoredEvent $stored): void
    {
        $event = $stored->event;
        $void = $event instanceof ArchivedMarkAttributionWasVoided;
        if (
            (!$void && !$event instanceof ArchivedMarkWasAttributed)
            || !$event->aggregateId()->equals($this->aggregateId())
            || $event->playhead() !== $this->playhead() + 1 || $event->playhead() > 2000
            || $stored->context->actor === null || $stored->context->origin !== 'command'
            || $stored->operation === null || $stored->context->correlation?->value !== $stored->operation->value
        ) {
            throw new CorruptHistoryException();
        }
        $facts = $event->payload();
        self::validate($facts, $void);
        if ($facts['mark_id'] !== (string) $this->aggregateId() || $stored->context->reason !== $facts['reason']) {
            throw new CorruptHistoryException();
        }
        $previous = $this->last?->event;
        if ($previous !== null) {
            $before = $previous->payload();
            foreach (['mark_id', 'student_id', 'section_id', 'kind', 'source_hash'] as $field) {
                if ($before[$field] !== $facts[$field]) {
                    throw new CorruptHistoryException();
                }
            }
        }
        $hasAttribution = $previous instanceof ArchivedMarkWasAttributed;
        if (
            $hasAttribution !== $void || ($void && (
                $this->last->context->correlation?->value !== $facts['target_operation_id']
                || $previous->payload()['enrollment_id'] !== $facts['enrollment_id']
            ))
        ) {
            throw new CorruptHistoryException();
        }
        $this->last = $stored;
        $this->playhead = $event->playhead();
    }

    public function last(): ?StoredEvent
    {
        return $this->last;
    }

    public static function validate(#[\SensitiveParameter] array $data, bool $void = false): void
    {
        try {
            $expected = $void ? self::VOID_FIELDS : self::FIELDS;
            if (count($data) !== count($expected) || array_diff($expected, array_keys($data)) !== []) {
                throw new CorruptHistoryException();
            }
            $ids = ['mark_id', 'student_id', 'section_id', 'enrollment_id'];
            if ($void) {
                $ids[] = 'target_operation_id';
            }
            foreach ($ids as $field) {
                if (new EntityId($data[$field])->value !== $data[$field]) {
                    throw new CorruptHistoryException();
                }
            }
            if (
                !in_array($data['kind'], ['unassigned_scores', 'unassigned_attendance'], true)
                || preg_match('/^[a-f0-9]{64}$/D', $data['source_hash']) !== 1
                || !self::validText($data['evidence_reference'], 200)
                || !self::validText($data['reason'], 1000)
            ) {
                throw new CorruptHistoryException();
            }
        } catch (\Throwable) {
            throw new CorruptHistoryException();
        }
    }

    public static function validText(string $text, int $limit): bool
    {
        return $text !== ''
        && trim($text) === $text
        && mb_check_encoding($text, 'UTF-8')
        && mb_strlen($text) <= $limit
        && preg_match('/[\x00-\x1F\x7F]/', $text) === 0;
    }
}
