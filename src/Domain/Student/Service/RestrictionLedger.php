<?php

declare(strict_types=1);

namespace Domain\Student\Service;

use Codefy\Domain\EventSourcing\DomainEvent;
use DateTimeImmutable;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use Domain\Shared\ValueObject\DerivedIdentity;
use Domain\Student\Event\PersonRestrictionsWereRecorded;
use Domain\Student\Event\RestrictionOfficeWasChanged;
use Domain\Student\PersonRestrictions;
use Domain\Student\Repository\RestrictionRepository;
use Domain\Student\Restriction;
use Domain\Student\ValueObject\PersonRestrictionsId;

/** Internal port: callers authorize, share the person lock and own the atomic transaction. */
final readonly class RestrictionLedger
{
    public function __construct(
        private RestrictionRepository $records,
        private HistoricalEventStore $history,
        private Clock $clock,
    ) {
    }

    /** @return array{root:PersonRestrictions,repeat:bool} */
    public function open(EntityId $person, EntityId $operation, EntityId $actor, string $intent): array
    {
        $result = $this->load($person, $operation);
        $receipt = $result['receipt'];
        if (
            $receipt !== null
            && ($receipt->context->actor?->value !== $actor->value
                || $receipt->event->payload()['intent'] !== $intent)
        ) {
            throw new ConcurrentModificationException('The operation ID belongs to another request.');
        }
        return ['root' => $result['root'], 'repeat' => $receipt !== null];
    }

    public function matchesNoteOperation(
        EntityId $person,
        EntityId $operation,
        EntityId $actor,
        string $kind,
        ?string $intent = null,
    ): bool {
        $receipt = $this->load($person, $operation)['receipt'];
        // A standalone staff note must not borrow a placement, end or handoff reason.
        if ($intent === null) {
            return $receipt === null;
        }
        return $receipt !== null && $receipt->context->actor?->value === $actor->value
        && ($receipt->event->payload()['action'] ?? null) === $kind
        && hash_equals($receipt->event->payload()['intent'], $intent);
    }

    public function handoffRecord(Restriction $hold, EntityId $operation, EntityId $actor): ?array
    {
        $stored = $this->load($hold->personId, $operation)['receipt'];
        if (
            $stored === null || !$stored->event instanceof RestrictionOfficeWasChanged
            || $stored->context->actor?->value !== $actor->value
        ) {
            return null;
        }
        $facts = $stored->event->payload();
        if ($facts['restriction_id'] !== $hold->id->value) {
            return null;
        }
        if ($stored->operation?->value !== $operation->value || $this->history->verifyOperation($operation) !== 1) {
            throw new CorruptHistoryException();
        }
        return [
            'id' => $hold->id->value,
            'operation_id' => $operation->value,
            'from_office_id' => $facts['from_authority']['office_id'],
            'to_office_id' => $facts['to_authority']['office_id'],
            'from_office' => $facts['from_authority']['office_name'],
            'to_office' => $facts['to_authority']['office_name'],
            'recorded_at' => $stored->recordedAt->format(DATE_ATOM),
        ];
    }

    public function verify(EntityId $person): int
    {
        return $this->load($person)['root']->playhead();
    }

    /** The recorded current office of one hold, for owner guidance. Returns no notes, codes or history. */
    public function currentOffice(EntityId $person, EntityId $hold, HistoryReadBudget $budget): ?EntityId
    {
        $office = $this->load($person, budget: $budget)['root']->offices()[$hold->value] ?? null;
        return $office === null ? null : new EntityId($office);
    }

    /**
     * Active holds whose code is in the given comparison list, with each hold's recorded current office. Callers
     * authorize and decide what to show; this returns no notes, reasons or history.
     *
     * @param list<string> $codes Upper-case, trimmed codes.
     * @return list<array{id:string,code:string,office_id:?string}>
     */
    public function activeHolds(EntityId $person, DateTimeImmutable $on, array $codes, HistoryReadBudget $budget): array
    {
        if ($codes === []) {
            return [];
        }
        $loaded = $this->load($person, budget: $budget);
        $offices = $loaded['root']->offices();
        $holds = [];
        foreach ($loaded['current']['holds'] as $hold) {
            if (
                $hold->state($on) === 'active'
                && in_array(mb_strtoupper(trim($hold->code)), $codes, true)
            ) {
                $holds[] = [
                    'id' => $hold->id->value,
                    'code' => mb_strtoupper(trim($hold->code)),
                    'office_id' => $offices[$hold->id->value]
                        ?? $loaded['current']['offices'][$hold->id->value]
                        ?? null,
                ];
            }
        }
        usort($holds, static fn(array $a, array $b): int => strcmp($a['id'], $b['id']));
        $budget->checkTime();
        return $holds;
    }

    /** Internal privacy notice; never returns office details, notes or raw history. */
    public function directorySnapshot(EntityId $person, DateTimeImmutable $on, HistoryReadBudget $budget): array
    {
        $loaded = $this->load($person, budget: $budget);
        $facts = [];
        $active = false;
        $recorded = false;
        $unverified = false;
        $directoryHolds = [];
        $directorySources = [];
        $directoryDates = [];
        $pendingDirectoryHolds = [];
        $root = $loaded['root'];
        foreach ($loaded['current']['holds'] as $hold) {
            $facts[$hold->id->value] = $hold->facts();
            if (strtoupper(trim($hold->code)) === 'FERPA') {
                $recorded = true;
                $directoryHolds[] = $hold->id->value;
                $directoryDates[$hold->id->value] = [
                    'starts_on' => $facts[$hold->id->value]['starts_on'],
                    'ends_on' => $facts[$hold->id->value]['ends_on'],
                ];
                $directorySources[$hold->id->value] = hash(
                    'sha256',
                    json_encode($facts[$hold->id->value], JSON_THROW_ON_ERROR)
                );
                if ($root->hasPlacement($hold->id)) {
                    $active = $active || $hold->state($on) === 'active';
                } else {
                    $unverified = true;
                    $pendingDirectoryHolds[] = $hold->id->value;
                }
            }
        }
        ksort($facts);
        sort($directoryHolds);
        sort($pendingDirectoryHolds);
        ksort($directorySources);
        ksort($directoryDates);
        $status = match (true) {
            $active => 'restricted',
            $unverified => 'needs_review',
            $recorded => 'not_current',
            default => 'none_recorded',
        };
        $budget->checkTime();
        return [
            'status' => $status,
            'review_required' => $unverified,
            'directory_hold_ids' => $directoryHolds,
            'directory_hold_revisions' => $directorySources,
            'directory_hold_dates' => $directoryDates,
            'pending_directory_holds' => $pendingDirectoryHolds,
            'revision' => hash('sha256', json_encode(
                [$root->playhead(), $root->lastOperation(), $facts, $status, $unverified],
                JSON_THROW_ON_ERROR
            )),
        ];
    }

    /** Called only for an accepted real decision; no history is invented during reads.
     * @param array<string,mixed> $authority */
    public function record(
        PersonRestrictions $root,
        EntityId $operation,
        EntityId $actor,
        string $action,
        Restriction $restriction,
        string $intent,
        #[\SensitiveParameter] string $reason,
        array $authority,
    ): void {
        $effectiveDate = match ($action) {
            'placed' => $restriction->dates->start,
            'ended' => $restriction->dates->end ?? throw new \InvalidArgumentException('An end date is required.'),
            default => throw new \InvalidArgumentException('A valid hold decision is required.'),
        };
        $events = $this->initialEvents($root, $operation, $restriction->personId);
        if ($action === 'placed' && count($root->restrictions()) >= PersonRestrictions::MAX_RESTRICTIONS) {
            throw new HistoryReadLimitException();
        }
        $events[] = $this->event($root, $operation, $action, [$restriction->facts()], $intent, $authority);
        $effective = new DateTimeImmutable($effectiveDate->format('Y-m-d'), $this->clock->now()->getTimezone());
        $this->persist($restriction->personId, $operation, $actor, $events, $effective, $reason);
    }

    /** @param array<string,mixed> $from
     * @param array<string,mixed> $to */
    public function handoff(
        PersonRestrictions $root,
        Restriction $hold,
        EntityId $operation,
        EntityId $actor,
        array $from,
        array $to,
        string $intent,
        #[\SensitiveParameter] string $reason,
    ): void {
        $events = $this->initialEvents($root, $operation, $hold->personId);
        $event = RestrictionOfficeWasChanged::occur($root->aggregateId(), [
            'operation_id' => $operation->value, 'previous_operation_id' => $root->lastOperation(),
            'restriction_id' => $hold->id->value, 'from_authority' => $from, 'to_authority' => $to, 'intent' => $intent,
        ], ['__aggregate_type' => 'person_restrictions'])->withPlayhead($root->playhead() + 1);
        $root->acceptHistorical($event);
        $events[] = $event;
        $this->persist($hold->personId, $operation, $actor, $events, $this->clock->now(), $reason);
    }

    /** @return list<DomainEvent> */
    private function initialEvents(PersonRestrictions $root, EntityId $operation, EntityId $person): array
    {
        $expected = $root->playhead();
        if ($expected + ($expected === 0 ? 2 : 1) > PersonRestrictions::MAX_EVENTS) {
            throw new HistoryReadLimitException();
        }
        if ($expected !== 0) {
            return [];
        }
        return [$this->event(
            $root,
            DerivedIdentity::from($operation, 'restriction.observation'),
            'observed',
            array_map(static fn (Restriction $r): array => $r->facts(), $this->current($person)['holds']),
            null,
            null
        )];
    }

    /** @param list<DomainEvent> $events */
    private function persist(
        EntityId $person,
        EntityId $operation,
        EntityId $actor,
        array $events,
        DateTimeImmutable $effective,
        #[\SensitiveParameter] string $reason,
    ): void {
        foreach ($events as $event) {
            $p = $event->payload();
            $observation = $event instanceof PersonRestrictionsWereRecorded && $p['action'] === 'observed';
            $this->history->append(
                $this->stream($person),
                new EntityId($p['operation_id']),
                $event->playhead() - 1,
                new EventContext(
                    $actor,
                    $observation ? $this->clock->now() : $effective,
                    $operation,
                    $p['previous_operation_id'] === null ? null : new EntityId($p['previous_operation_id']),
                    $observation ? 'Current restrictions observed before a real decision; earlier history is unknown.'
                    : $reason
                ),
                [$event]
            );
        }
    }

    /** Curated, paged staff history; encrypted reasons, notes and raw envelopes stay private.
     * @return array<string,mixed> */
    public function timeline(EntityId $person, EntityId $restriction, ?string $cursor = null): array
    {
        $this->verify($person);
        $page = $this->history->page($this->stream($person), $cursor, 20);
        $items = [];
        foreach ($page->events as $stored) {
            $p = $stored->event->payload();
            if ($stored->event instanceof RestrictionOfficeWasChanged) {
                if ($p['restriction_id'] === $restriction->value) {
                    $items[] = ['action' => 'office_changed', 'facts' => null,
                        'from_office' => $p['from_authority']['office_name'],
                        'to_office' => $p['to_authority']['office_name'],
                        'recorded_at' => $stored->recordedAt->format(DATE_ATOM),
                        'effective_on' => $stored->context->effectiveAt?->format('Y-m-d')];
                }
                continue;
            }
            foreach ($p['facts'] as $facts) {
                if ($facts['id'] === $restriction->value) {
                    $items[] = ['action' => $p['action'], 'facts' => $facts,
                        'office_name' => $p['authority']['office_name'] ?? null,
                        'recorded_at' => $stored->recordedAt->format(DATE_ATOM),
                        'effective_on' => $stored->context->effectiveAt?->format('Y-m-d')];
                }
            }
        }
        return ['items' => $items, 'next_cursor' => $page->nextCursor];
    }

    /** @return array{
     *     root:PersonRestrictions,
     *     receipt:?\Domain\Shared\EventSourcing\StoredEvent,
     *     current:array{holds:list<Restriction>,offices:array<string,?string>}
     * } */
    private function load(
        EntityId $person,
        ?EntityId $operation = null,
        ?HistoryReadBudget $budget = null,
    ): array {
        $root = PersonRestrictions::root(new PersonRestrictionsId($person->value));
        $cursor = null;
        $receipt = null;
        do {
            $page = $budget === null
            ? $this->history->page($this->stream($person), $cursor, 50)
            : $budget->page($this->history, $this->stream($person), $cursor);
            if ($page->throughVersion > PersonRestrictions::MAX_EVENTS) {
                throw new HistoryReadLimitException();
            }
            foreach ($page->events as $stored) {
                $root->acceptHistorical($stored->event);
                if ($operation !== null && $stored->event->payload()['operation_id'] === $operation->value) {
                    if ($receipt !== null) {
                        throw new CorruptHistoryException();
                    }
                    $receipt = $stored;
                }
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        $current = $this->current($person);
        if ($root->playhead() > 0) {
            $expected = array_map(static fn (Restriction $r): array => $r->facts(), $root->restrictions());
            $observed = [];
            foreach ($current['holds'] as $hold) {
                $observed[$hold->id->value] = $hold->facts();
            }
            ksort($expected);
            ksort($observed);
            if ($expected !== $observed) {
                throw new CorruptHistoryException();
            }
            foreach ($root->offices() as $hold => $office) {
                if (($current['offices'][$hold] ?? null) !== $office) {
                    throw new CorruptHistoryException();
                }
            }
        }
        return ['root' => $root, 'receipt' => $receipt, 'current' => $current];
    }

    /** @return array{holds:list<Restriction>,offices:array<string,?string>} */
    private function current(EntityId $person): array
    {
        $rows = $this->records->page($person, null, PersonRestrictions::MAX_RESTRICTIONS + 1);
        if (count($rows) > PersonRestrictions::MAX_RESTRICTIONS) {
            throw new HistoryReadLimitException();
        }
        $offices = [];
        foreach ($rows as $row) {
            $offices[$row['id']] = $row['office_id'];
        }
        $holds = array_map(static function (array $row): Restriction {
            return Restriction::fromFacts(['id' => $row['id'], 'person_id' => $row['person_id'],
                'code' => $row['code'], 'severity' => (int) $row['severity'],
                'starts_on' => $row['starts_on'], 'ends_on' => $row['ends_on'],
                'blocks_staff' => (bool) $row['blocks_staff']]);
        }, $rows);
        return ['holds' => $holds, 'offices' => $offices];
    }

    /** @param list<array<string,mixed>> $facts
     * @param array<string,mixed>|null $authority */
    private function event(
        PersonRestrictions $root,
        EntityId $operation,
        string $action,
        array $facts,
        ?string $intent,
        ?array $authority,
    ): DomainEvent {
        $event = PersonRestrictionsWereRecorded::occur($root->aggregateId(), [
            'operation_id' => $operation->value, 'previous_operation_id' => $root->lastOperation(),
            'action' => $action, 'facts' => $facts, 'intent' => $intent, 'authority' => $authority,
        ], ['__aggregate_type' => 'person_restrictions'])->withPlayhead($root->playhead() + 1);
        $root->acceptHistorical($event);
        return $event;
    }

    private function stream(EntityId $person): StreamReference
    {
        return new StreamReference(new PersonRestrictionsId($person->value), 'person_restrictions');
    }
}
