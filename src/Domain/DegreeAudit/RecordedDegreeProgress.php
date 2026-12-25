<?php

declare(strict_types=1);

namespace Domain\DegreeAudit;

use Codefy\Domain\Aggregate\EventSourcedAggregate;
use Domain\DegreeAudit\Event\DegreeProgressWasRecorded;
use Domain\DegreeAudit\ValueObject\DegreeProgressSnapshot;
use Domain\DegreeAudit\ValueObject\SavedAuditExplanations;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\StoredEvent;

/**
 * An immutable reviewed progress observation; later progress never replaces this fact. Reviews saved since
 * explanations were introduced also carry the readable audit frozen at save time ("explanations"); earlier
 * reviews have none and are never given one.
 */
final class RecordedDegreeProgress extends EventSourcedAggregate
{
    public const array FIELDS = ["operation_id", "snapshot", "intent"];
    public const string EXPLANATIONS = "explanations";
    private ?array $data = null;
    public static function validate(array $data): void
    {
        $fields = array_key_exists(self::EXPLANATIONS, $data) ? [...self::FIELDS, self::EXPLANATIONS] : self::FIELDS;
        if (
            count($data) !== count($fields) ||
            array_diff(array_keys($data), $fields) !== [] ||
            !is_string($data["intent"]) ||
            preg_match('/^[a-f0-9]{64}$/D', $data["intent"]) !== 1
        ) {
            throw new CorruptHistoryException();
        }
        new \Domain\Shared\ValueObject\EntityId($data["operation_id"]);
        $snapshot = new DegreeProgressSnapshot($data["snapshot"]);
        if (array_key_exists(self::EXPLANATIONS, $data)) {
            SavedAuditExplanations::validate($data[self::EXPLANATIONS], $snapshot);
        }
    }
    public function accept(StoredEvent $stored): void
    {
        $event = $stored->event;
        if (
            !($event instanceof DegreeProgressWasRecorded) ||
            !$event->aggregateId()->equals($this->aggregateId()) ||
            $event->playhead() !== 1 ||
            $this->playhead() !== 0 ||
            $stored->context->origin !== "command" ||
            $stored->context->actor === null ||
            $stored->context->reason === null ||
            $stored->context->effectiveAt === null ||
            $stored->context->correlation?->value !== (string) $this->aggregateId() ||
            $stored->context->effectiveAt->format("Y-m-d") !==
                $event->payload()["snapshot"]["as_of_date"]
        ) {
            throw new CorruptHistoryException();
        }
        $snapshot = new DegreeProgressSnapshot($event->payload()["snapshot"]);
        $d = $snapshot->data;
        $intent = hash(
            "sha256",
            json_encode(
                [
                    $d["student_id"],
                    $d["pursuit_id"],
                    $snapshot->fingerprint(),
                    trim($stored->context->reason),
                ],
                JSON_THROW_ON_ERROR,
            ),
        );
        if (!hash_equals($intent, $event->payload()["intent"])) {
            throw new CorruptHistoryException();
        }
        $this->applyThat($event);
        $this->playhead = 1;
    }
    public function whenDegreeProgressWasRecorded(DegreeProgressWasRecorded $event): void
    {
        self::validate($data = $event->payload());
        if ($this->data !== null || $data["operation_id"] !== (string) $this->aggregateId()) {
            throw new CorruptHistoryException();
        }
        $this->data = $data;
    }
    public function snapshot(): ?DegreeProgressSnapshot
    {
        return $this->data === null ? null : new DegreeProgressSnapshot($this->data["snapshot"]);
    }

    /** The audit frozen at save time, or null for a review saved before explanations were kept. */
    public function explanations(): ?array
    {
        return $this->data[self::EXPLANATIONS] ?? null;
    }
}
