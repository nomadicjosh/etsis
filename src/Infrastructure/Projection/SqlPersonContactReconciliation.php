<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Communications\Service\MessageCipher;
use Domain\Person\ProfileHistory;
use Domain\Person\Repository\AddressBookRepository;
use Domain\Person\Repository\PersonContactRepository;
use Domain\Person\Repository\PersonProfileRepository;
use Domain\Person\ValueObject\PersonProfileId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlPersonContactReconciliation
{
    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private AdmissionsRepository $people,
        private PersonProfileRepository $profiles,
        private PersonContactRepository $contacts,
        private AddressBookRepository $addresses,
        private MessageCipher $cipher,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
    }

    public function run(EntityId $person, bool $apply, int $limit): string
    {
        $maintenance = $apply ? $this->maintenance->status() : null;
        if ($apply && $maintenance?->status !== 'down') {
            return 'maintenance_required';
        }
        return $this->transactions->run(function () use ($person, $apply, $limit, $maintenance): string {
            if ($apply) {
                $this->profiles->lock($person);
            }
            $identity = $this->people->person($person);
            $address = $this->addresses->current($person)?->facts();
            $key = ['person_id' => $person->value];
            $original = $this->sql->rows('sis_portal_contacts', $key, 1)[0] ?? null;
            $stream = new StreamReference(new PersonProfileId($person->value), 'person_profile');
            $head = $this->history->latest($stream);
            if ($head === null) {
                return 'unrecorded';
            }
            $root = ProfileHistory::root($stream->aggregateId);
            $budget = new HistoryReadBudget(
                maximumEvents: $limit,
                maximumBytes: 4_194_304,
                maximumMilliseconds: 5000,
            );
            $cursor = null;
            do {
                $page = $budget->page($this->history, $stream, $cursor);
                foreach ($page->events as $event) {
                    $root->acceptRecorded($event);
                }
                $cursor = $page->nextCursor;
            } while ($cursor !== null);

            if ($root->playhead() !== $head->event->playhead()) {
                throw new ConcurrentModificationException('The Person profile history changed.');
            }
            if ($root->person() === null || $root->addresses()?->facts() !== $address) {
                throw new CorruptHistoryException();
            }
            $root->verifyPerson($identity);
            $contact = $root->contact();
            if ($contact === null) {
                return 'unrecorded';
            }
            if ($original === null || (string) $original['version'] !== (string) $contact->version) {
                return 'unsupported_projection';
            }

            try {
                $matches = $this->contacts->current($person)?->facts() === $contact->facts();
            } catch (CorruptHistoryException) {
                $matches = false;
            }
            $expected = $original;
            if (($this->sql->rows('sis_portal_contacts', $key, 1)[0] ?? null) !== $original) {
                throw new ConcurrentModificationException('The Person contact projection changed.');
            }
            if ($apply && !$matches) {
                $fields = $contact->facts();
                unset($fields['version']);
                $expected['encrypted_contact'] = $this->cipher->seal(json_encode($fields, JSON_THROW_ON_ERROR));
                if (
                    $this->sql->update(
                        'sis_portal_contacts',
                        ['encrypted_contact' => $expected['encrypted_contact']],
                        $key + ['id' => $original['id'], 'version' => $contact->version]
                    ) !== 1
                    || $this->contacts->current($person)?->facts() !== $contact->facts()
                ) {
                    throw new ConcurrentModificationException('The Person contact projection changed.');
                }
            }
            if (
                ($this->sql->rows('sis_portal_contacts', $key, 1)[0] ?? null) !== $expected ||
                $this->history->latest($stream)?->hash !== $head->hash ||
                $this->people->person($person) != $identity ||
                $this->addresses->current($person)?->facts() !== $address ||
                ($maintenance !== null && $this->maintenance->status()->revision() !== $maintenance->revision())
            ) {
                throw new ConcurrentModificationException('The Person recovery boundary changed.');
            }
            $budget->checkTime();

            return $matches ? 'ready' : ($apply ? 'applied' : 'needs_reconciliation');
        });
    }
}
