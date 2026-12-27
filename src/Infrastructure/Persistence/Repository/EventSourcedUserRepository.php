<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Codefy\Domain\Aggregate\AggregateId;
use Codefy\Domain\Aggregate\AggregateNotFoundException;
use Codefy\Domain\Aggregate\RecordsEvents;
use Codefy\Domain\EventSourcing\CorruptEventStreamException;
use Codefy\Domain\EventSourcing\DomainEvent;
use Codefy\Domain\EventSourcing\TransactionalEventStore;
use Codefy\Traits\EventSourcedRepositoryAware;
use Domain\User\Repository\UserAggregateRepository;
use Domain\User\Service\UserProjection;
use Domain\User\User;
use Exception;
use Qubus\Expressive\Database;

final class EventSourcedUserRepository implements UserAggregateRepository
{
    use EventSourcedRepositoryAware;

    public function __construct(
        protected TransactionalEventStore $eventStore,
        protected UserProjection $projection,
        private readonly Database $db,
        private readonly \Domain\Shared\EventSourcing\HistoricalEventStore $history,
        private readonly \Domain\User\Service\AccountSecurityNotices $notices,
    ) {
    }

    /**
     * @throws AggregateNotFoundException
     * @throws CorruptEventStreamException
     */
    public function loadAggregateRoot(AggregateId $aggregateId): RecordsEvents
    {
        // Account decisions and their reviews must see the committed stream, including writes
        // made through another repository instance in the same request.
        $events = [];
        $cursor = null;
        $stream = new \Domain\Shared\EventSourcing\StreamReference($aggregateId, 'user');
        do {
            $page = $this->history->page($stream, $cursor, 100);
            if ($page->throughVersion > 2000) {
                throw new \Domain\Shared\EventSourcing\HistoryReadLimitException();
            }
            foreach ($page->events as $stored) {
                if (count($events) >= 2000) {
                    throw new \Domain\Shared\EventSourcing\HistoryReadLimitException();
                }
                $events[] = $stored->event;
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        $aggregateHistory = new \Codefy\Domain\EventSourcing\EventStream($aggregateId, $events);
        $eventSourcedAggregate = User::reconstituteFromEventStream(
            aggregateHistory: $aggregateHistory
        );

        if (!$eventSourcedAggregate instanceof User) {
            throw new \Domain\Shared\EventSourcing\CorruptHistoryException();
        }
        $this->verifySignIn($aggregateId, $eventSourcedAggregate);
        $this->attachToIdentityMap($eventSourcedAggregate);

        return $eventSourcedAggregate;
    }

    private function verifySignIn(AggregateId $aggregateId, User $user): void
    {
        $row = new \Infrastructure\Persistence\SqlRecords($this->db)->one(
            'users',
            ['user_id' => (string) $aggregateId]
        );
        if (
            !in_array((string) $row['sign_in_enabled'], ['0', '1'], true)
            || ((int) $row['sign_in_enabled'] === 1) !== $user->signInEnabled()
        ) {
            throw new \Domain\Shared\EventSourcing\CorruptHistoryException();
        }
    }

    /**
     * @throws Exception
     */
    public function saveAggregateRoot(RecordsEvents $aggregate): void
    {
        // Every account event needs trusted actor, effective time and correlation context.
        // Use saveProfile() with an EventContext built inside the authorized command.
        throw new \Domain\Shared\EventSourcing\CorruptHistoryException();
    }
    public function saveProfile(User $user, \Domain\Shared\EventSourcing\EventContext $context): void
    {
        if (
            $context->origin !== 'command' || $context->actor === null || $context->effectiveAt === null ||
            $context->correlation === null
        ) {
            throw new \Domain\Shared\EventSourcing\CorruptHistoryException();
        }
        $this->save($user, $context);
    }
    private function save(RecordsEvents $aggregate, \Domain\Shared\EventSourcing\EventContext $context): void
    {
        $this->attachToIdentityMap($aggregate);

        /** @var list<DomainEvent> $events */
        $events = array_values(iterator_to_array($aggregate->getRecordedEvents()));

        try {
            if ($events !== [] && $events[array_key_last($events)]->playhead() > 2000) {
                throw new \Domain\Shared\EventSourcing\HistoryReadLimitException();
            }
            $write = function () use ($events, $context, $aggregate): void {
                if ($events === []) {
                    return;
                }
                if ($aggregate instanceof User) {
                    // Read the sign-in email before the projection moves it; notices commit with the change.
                    $previous = new \Infrastructure\Persistence\SqlRecords($this->db)->rows(
                        'users',
                        ['user_id' => (string) $events[0]->aggregateId()],
                        1,
                    )[0]['email'] ?? null;
                    $this->notices->recorded(
                        new \Domain\Shared\ValueObject\EntityId((string) $events[0]->aggregateId()),
                        is_string($previous) && $previous !== '' ? $previous : null,
                        (string) $aggregate->emailAddress(),
                        $events,
                    );
                }
                $this->history->append(
                    new \Domain\Shared\EventSourcing\StreamReference($events[0]->aggregateId(), 'user'),
                    $context->correlation ?? throw new \Domain\Shared\EventSourcing\CorruptHistoryException(),
                    $events[0]->playhead() - 1,
                    $context,
                    $events
                );
                $this->projection->project(...$events);
            };
            \Infrastructure\Persistence\PortableTransactions::run($this->db, $write);
            $aggregate->clearRecordedEvents();
        } finally {
            // A failed projection must not leave an uncommitted account in the identity map.
            $this->removeFromIdentityMap($aggregate);
        }
    }
}
