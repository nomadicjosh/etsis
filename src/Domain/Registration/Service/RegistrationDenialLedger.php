<?php

declare(strict_types=1);

namespace Domain\Registration\Service;

use Domain\Registration\Enum\RegistrationDenialReason;
use Domain\Registration\Event\RegistrationRequestWasDenied;
use Domain\Registration\RegistrationRequestHistory;
use Domain\Registration\ValueObject\RegistrationRequestId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Service\Clock;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\DerivedIdentity;
use Domain\Shared\ValueObject\EntityId;

/**
 * Internal protected denial history. Callers must already have authorized the actor for this student and section;
 * the denied registration's own transaction has rolled back, so this records only the refusal.
 */
final readonly class RegistrationDenialLedger
{
    /** Later denials for one student and section are not recorded once this many are retained. */
    public const int LIMIT = 200;

    public function __construct(
        private HistoricalEventStore $history,
        private UnitOfWork $transactions,
        private Clock $clock,
    ) {
    }

    public static function stream(EntityId $student, EntityId $section): StreamReference
    {
        return new StreamReference(
            new RegistrationRequestId(
                DerivedIdentity::from($student, 'registration-request:' . $section->value)->value,
            ),
            'registration_request',
        );
    }

    /** Idempotent by the registration operation: a retried denial of the same request is recorded once. */
    public function record(
        EntityId $operation,
        EntityId $student,
        EntityId $section,
        RegistrationDenialReason $reason,
        bool $byStaff,
        EntityId $actor,
    ): void {
        try {
            $this->transactions->run(function () use ($operation, $student, $section, $reason, $byStaff, $actor): void {
                $root = $this->load($student, $section);
                if ($root->denied($operation) || $root->playhead() >= self::LIMIT) {
                    return;
                }
                $stream = self::stream($student, $section);
                $event = RegistrationRequestWasDenied::occur(
                    $stream->aggregateId,
                    [
                        'operation_id' => $operation->value,
                        'student_id' => $student->value,
                        'section_id' => $section->value,
                        'reason_code' => $reason->value,
                        'by_staff' => $byStaff,
                    ],
                    ['__aggregate_type' => 'registration_request'],
                )->withPlayhead($root->playhead() + 1);
                $this->history->append(
                    $stream,
                    DerivedIdentity::from($operation, 'registration.denied'),
                    $root->playhead(),
                    new EventContext($actor, $this->clock->now(), $operation),
                    [$event],
                );
            });
        } catch (ConcurrentModificationException) {
            // A competing retry of the same refusal won the stream head; the original denial still stands.
        }
    }

    /** @return list<array{operation_id: string, reason_code: string, by_staff: bool, recorded_at: string, position: int}> */
    public function denials(EntityId $student, EntityId $section): array
    {
        return $this->load($student, $section)->denials();
    }

    private function load(EntityId $student, EntityId $section): RegistrationRequestHistory
    {
        $stream = self::stream($student, $section);
        $root = RegistrationRequestHistory::root($stream->aggregateId);
        $budget = new HistoryReadBudget();
        $cursor = null;
        do {
            $page = $budget->page($this->history, $stream, $cursor);
            foreach ($page->events as $stored) {
                $root->accept($stored);
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        if (!$root->scopeMatches($student, $section)) {
            throw new CorruptHistoryException();
        }
        return $root;
    }
}
