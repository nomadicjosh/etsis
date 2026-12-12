<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Codefy\Domain\EventSourcing\EventStream;
use Domain\Person\Person;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\DerivedIdentity;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Event\UserWasCreated;
use Domain\User\Event\UserWasDeleted;
use Domain\User\User;
use Domain\User\ValueObject\UserId;
use Infrastructure\EventSourcing\SqlStreamPositionBoundary;
use Infrastructure\Persistence\SqlRecords;

/** Evidence for one existing account. Account projection values stay inside the repair transaction. */
final class SqlPersonAccountLinkEvidence
{
    private StreamReference $stream;
    private EntityId $person;
    private EntityId $owner;
    private array $head;
    private array $receipt;
    private string $accountFingerprint;

    public function __construct(
        private readonly SqlRecords $sql,
        private readonly HistoricalEventStore $history,
    ) {
    }

    public function verify(
        Person $person,
        StoredEvent $opening,
        bool $linked,
        bool $apply,
        HistoryReadBudget $budget,
    ): bool {
        $this->person = $person->id;
        $this->owner = $person->ownerUserId ?? throw new CorruptHistoryException();
        $operation = $opening->context->correlation ?? throw new CorruptHistoryException();
        if (
            ($opening->event->payload()['provenance'] ?? null) !== 'created' ||
            DerivedIdentity::from($operation, 'person.identity')->value !== $this->person->value ||
            DerivedIdentity::from($operation, 'person.account')->value !== $this->owner->value
        ) {
            throw new CorruptHistoryException();
        }
        if ($apply) {
            $this->sql->lock('users', $this->owner->value, 'user_id', 'user_id');
        }
        $this->stream = new StreamReference(UserId::fromString($this->owner->value), 'user');
        $this->head = $this->head();
        $receiptId = DerivedIdentity::from($operation, 'person.account.created');
        $this->receipt = $this->sql->one('sis_history_operations', ['id' => $receiptId->value]);
        if (
            $this->receipt['stream_id'] !== $this->head['id'] ||
            $this->history->verifyOperation($receiptId) !== 1
        ) {
            throw new CorruptHistoryException();
        }
        $cursor = null;
        $events = [];
        do {
            $page = $budget->page($this->history, $this->stream, $cursor);
            if ((string) $page->throughVersion !== (string) $this->head['version']) {
                throw new ConcurrentModificationException('The original account history changed during recovery.');
            }
            foreach ($page->events as $record) {
                if ($record->event instanceof UserWasDeleted) {
                    throw new CorruptHistoryException();
                }
                if (
                    $events === [] && (
                    !$record->event instanceof UserWasCreated ||
                    ($record->event->payload()['person_id'] ?? null) !== $this->person->value ||
                    $record->context->actor?->value !== $opening->context->actor?->value ||
                    $record->context->correlation?->value !== $receiptId->value
                    )
                ) {
                    throw new CorruptHistoryException();
                }
                $events[] = $record->event;
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        if ($events === [] || (string) count($events) !== (string) $this->head['version']) {
            throw new CorruptHistoryException();
        }
        $user = User::reconstituteFromEventStream(new EventStream($this->stream->aggregateId, $events));
        $account = $this->account();
        if (
            $account['user_id'] !== $this->owner->value || $account['username'] !== (string) $user->username() ||
            $account['email'] !== (string) $user->emailAddress() || $account['role'] !== (string) $user->role() ||
            $account['first_name'] !== $person->givenName || $account['last_name'] !== $person->familyName ||
            $account['first_name'] !== (string) $user->name()->getFirstName() ||
            $account['last_name'] !== (string) $user->name()->getLastName() ||
            !hash_equals((string) $user->password(), $account['password']) ||
            !hash_equals((string) $user->token(), $account['token']) ||
            (string) $account['sign_in_enabled'] !== (string) (int) $user->signInEnabled() ||
            !$this->linkMatches($linked)
        ) {
            return false;
        }
        $this->accountFingerprint = $this->fingerprint($account);
        $this->assertCurrent($linked);
        return true;
    }

    public function assertCurrent(bool $linked): void
    {
        SqlStreamPositionBoundary::assertCommitted($this->sql, new EntityId($this->head['id']));
        if (
            $this->head() !== $this->head ||
            $this->sql->one('sis_history_operations', ['id' => $this->receipt['id']]) !== $this->receipt ||
            !hash_equals($this->accountFingerprint, $this->fingerprint($this->account())) ||
            !$this->linkMatches($linked)
        ) {
            throw new ConcurrentModificationException('The original account evidence changed during recovery.');
        }
    }

    private function head(): array
    {
        return $this->sql->one('sis_history_streams', [
            'stream_type' => $this->stream->type, 'aggregate_id' => $this->owner->value,
        ]);
    }

    private function account(): array
    {
        $q = $this->sql->quote(...);
        $columns = ['user_id', 'username', 'email', 'role', 'first_name', 'last_name',
            'password', 'token', 'sign_in_enabled'];
        $rows = $this->sql->fetch(
            'SELECT ' . implode(', ', array_map($q, $columns)) . ' FROM ' . $q('users')
            . ' WHERE ' . $q('user_id') . ' = ?',
            [$this->owner->value],
            2,
        );
        if (count($rows) !== 1) {
            throw new CorruptHistoryException();
        }
        return $rows[0];
    }

    private function linkMatches(bool $linked): bool
    {
        $q = $this->sql->quote(...);
        return $this->sql->fetch(
            'SELECT ' . $q('id') . ' FROM ' . $q('sis_persons') . ' WHERE ' . $q('owner_user_id') . ' = ?',
            [$this->owner->value],
            2,
        ) === ($linked ? [['id' => $this->person->value]] : []);
    }

    private function fingerprint(#[\SensitiveParameter] array $account): string
    {
        return hash('sha256', serialize($account));
    }
}
