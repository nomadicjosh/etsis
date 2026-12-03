<?php

declare(strict_types=1);

namespace Domain\User\Service;

use Codefy\Domain\EventSourcing\EventStream;
use Domain\Person\Person;
use Domain\Person\Service\ProfileLedger;
use Domain\Shared\EventSourcing\{HistoricalEventStore, HistoryReadBudget, StreamReference, CorruptHistoryException};
use Domain\User\Repository\{InstitutionalAccountReader, LoginAccountStateReader};
use Domain\User\User;
use Domain\User\ValueObject\UserId;

/** Internal, under the caller's person/access locks and shared bounded replay budget. */
final readonly class InstitutionalAccountVerifier
{
    public function __construct(
        private InstitutionalAccountReader $accounts,
        private LoginAccountStateReader $credentials,
        private ProfileLedger $profiles,
        private HistoricalEventStore $history,
    ) {
    }

    public function current(Person $person, HistoryReadBudget $budget): array
    {
        if ($person->ownerUserId === null) {
            throw new CorruptHistoryException();
        }
        $core = $this->profiles->coreReference($person, $budget);
        $account = $this->accounts->current($person->ownerUserId);
        if ($account === null || $account->person->value !== $person->id->value) {
            throw new CorruptHistoryException();
        }
        $events = [];
        $cursor = null;
        $stream = new StreamReference(new UserId($person->ownerUserId->value), 'user');
        do {
            $page = $budget->page($this->history, $stream, $cursor);
            foreach ($page->events as $stored) {
                $events[] = $stored->event;
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        $user = User::reconstituteFromEventStream(new EventStream($stream->aggregateId, $events));
        if (
            !$user instanceof User || (string) $user->userId() !== $person->ownerUserId->value
            || strtolower((string) $user->emailAddress()) !== $account->email
            || $user->signInEnabled() !== $account->signInEnabled
            || ($account->signInEnabled && $this->credentials->current($person->ownerUserId)?->revision !==
                hash('sha256', json_encode([(string) $user->token(), (string) $user->password()], JSON_THROW_ON_ERROR)))
        ) {
            throw new CorruptHistoryException();
        }
        return ['account' => $account, 'core' => $core, 'user_version' => $user->playhead()];
    }
}
