<?php

declare(strict_types=1);

namespace Domain\Person\Service;

use Domain\Audit\Repository\AuditTrail;
use Domain\Person\Person;
use Domain\Person\Repository\AddressBookRepository;
use Domain\Person\Repository\EmergencyContactsRepository;
use Domain\Person\Repository\PersonContactRepository;
use Domain\Person\Repository\PersonProfileRepository;
use Domain\Person\ValueObject\AddressBook;
use Domain\Person\ValueObject\EmergencyContacts;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

final readonly class ContactChangeReceipts
{
    public function __construct(
        private PersonProfileAccess $authorization,
        private PersonProfileRepository $rows,
        private PersonContactRepository $contacts,
        private AddressBookRepository $addresses,
        private EmergencyContactsRepository $emergency,
        private ProfileLedger $history,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
    ) {
    }

    public function find(
        EntityId $person,
        bool $staff,
        string $area,
        int $version,
        #[\SensitiveParameter] ?array $submission = null,
    ): ?array {
        $actor = $this->authorization->actor();
        $this->authorization->person($actor, $person, $staff);
        if (
            $version < 1 || $version > ProfileLedger::MAX_EVENTS || !in_array(
                $area,
                ['contact', 'addresses', 'emergency'],
                true
            )
        ) {
            throw new InvalidArgumentException('Choose a contact area and revision.');
        }
        if (
            is_array($submission) && array_key_exists('person_id', $submission)
            && $submission['person_id'] !== $person->value
        ) {
            return null;
        }
        $intent = $submission === null ? null : $this->intent($area, $version, $submission);
        return $this->transactions->run(function () use ($actor, $person, $staff, $area, $version, $intent): ?array {
            if ($staff) {
                $this->authorization->lockStaffRoles();
            }
            $this->rows->lock($person);
            $current = $this->authorization->person($actor, $person, $staff);
            $receipt = $this->verifiedReceipt($current, $actor, $area, $version, $intent);
            if ($receipt !== null) {
                $this->audit->record($actor, 'person.contact_change_receipt', $person);
            }
            $current = $this->authorization->person($actor, $person, $staff);
            if ($receipt !== null && $this->verifiedReceipt($current, $actor, $area, $version, $intent) !== $receipt) {
                throw new CorruptHistoryException();
            }
            return $receipt;
        });
    }

    private function verifiedReceipt(
        Person $person,
        EntityId $actor,
        string $area,
        int $version,
        ?string $intent,
    ): ?array {
        $emergency = $area === 'emergency';
        return $this->history->contactChange(
            $person,
            $actor,
            $area,
            $version,
            $emergency ? null : $this->contacts->current($person->id),
            $emergency ? null : $this->addresses->current($person->id),
            $emergency ? $this->emergency->current($person->id) : null,
            $intent,
        );
    }

    private function intent(string $area, int $version, #[\SensitiveParameter] array $data): string
    {
        if (($data['version'] ?? null) !== $version - 1) {
            throw new InvalidArgumentException('Check the original contact revision.');
        }
        if ($area === 'contact') {
            foreach (['preferred_name', 'phone', 'address'] as $field) {
                if (!is_string($data[$field] ?? null)) {
                    throw new InvalidArgumentException('Supply the original contact information.');
                }
            }
            return PersonContactService::instruction(
                $data['preferred_name'],
                $data['phone'],
                $data['address'],
                $version - 1,
            )['intent'];
        }
        $input = $data[$area === 'addresses' ? 'addresses' : 'contacts'] ?? null;
        if (!is_array($input)) {
            throw new InvalidArgumentException('Supply the original contact list.');
        }
        return ProfileLedger::intent([
            $version - 1,
            $area === 'addresses' ? AddressBook::fromInput($input, $version, false)->addresses
                : EmergencyContacts::fromInput($input, $version)->facts(),
        ]);
    }
}
