<?php

declare(strict_types=1);

namespace Domain\Person\Service;

use Domain\Shared\ValueObject\DerivedIdentity;
use Domain\Person\Event\PersonProfileWasRecorded;
use Domain\Person\Event\PersonContactWasRecorded;
use Domain\Person\Event\PersonEmergencyContactsWereRecorded;
use Domain\Person\ValueObject\EmergencyContacts;
use Domain\Person\Event\PersonEducationWasRecorded;
use Domain\Person\ValueObject\EducationBackground;
use Domain\Person\ValueObject\AddressBook;
use Domain\Person\Event\PersonAddressesWereRecorded;
use Domain\Person\ValueObject\ContactDetails;
use Codefy\Domain\EventSourcing\DomainEvent;
use Domain\Person\Person;
use Domain\Person\ProfileHistory;
use Domain\Person\ValueObject\PersonProfileId;
use Domain\Person\ValueObject\ProfileFacts;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;

/** Internal: authorized entry points own person locks, projection writes, audits and the enclosing transaction. */
final readonly class ProfileLedger
{
    public const int MAX_EVENTS = 2000;

    public function __construct(private HistoricalEventStore $history, private Clock $clock)
    {
    }
    public function accountContext(
        EntityId $actor,
        EntityId $operation,
        #[\SensitiveParameter] ?string $reason = null,
    ): EventContext {
        return new EventContext($actor, $this->clock->now(), $operation, reason: $reason);
    }
    /** @param array<array-key,mixed> $values */
    public static function intent(#[\SensitiveParameter] array $values): string
    {
        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
    }
    public static function operation(EntityId $person, EntityId $actor, string $intent): EntityId
    {
        return DerivedIdentity::from($person, 'person.profile:' . $actor->value . ':' . $intent);
    }
    public function verify(Person $person): int
    {
        $root = $this->load($person->id)['root'];
        $root->verifyPerson($person);
        return $root->playhead();
    }
    /** Core identity evidence; separate contact updates do not change this reference.
     * Calling services authorize and hold the person lock.
     * @return array{person_id:string,core_version:int,history_recorded:bool,earlier_history_unknown:bool}
     */
    public function coreReference(Person $person, HistoryReadBudget $budget): array
    {
        $root = $this->load($person->id, budget: $budget)['root'];
        $root->verifyPerson($person);
        return ['person_id' => $person->id->value, 'core_version' => $root->coreVersion(),
            'history_recorded' => $root->coreVersion() > 0,
            'earlier_history_unknown' => $root->earlierHistoryUnknown()];
    }
    public function receipt(EntityId $person, EntityId $operation, EntityId $actor, string $intent): ?Person
    {
        return $this->load($person, $operation, $actor, $intent)['receipt'];
    }
    public function contactReceipt(
        EntityId $person,
        EntityId $operation,
        EntityId $actor,
        string $intent
    ): ?ContactDetails {
        return $this->load($person, $operation, $actor, $intent)['contact_receipt'];
    }
    public function emergencyReceipt(
        EntityId $person,
        EntityId $operation,
        EntityId $actor,
        string $intent
    ): ?EmergencyContacts {
        return $this->load($person, $operation, $actor, $intent)['emergency_receipt'];
    }
    public function profileCorrection(
        Person $person,
        EntityId $actor,
        int $version,
        ?string $intent = null,
        bool $identification = false,
    ): ?array {
        $selected = null;
        $prior = null;
        $observe = static function (StoredEvent $stored) use ($version, $identification, &$selected, &$prior): void {
            if (!$stored->event instanceof PersonProfileWasRecorded) {
                return;
            }
            $identity = $stored->event->payload()['facts']['identity_version'];
            $changed = $prior !== null && $prior !== $identity;
            $prior = $identity;
            if ($identification === $changed && ($changed ? $identity : $stored->event->playhead()) === $version) {
                $selected = $stored;
            }
        };
        $this->load($person->id, observe: $observe)['root']->verifyPerson($person);
        if (
            $selected?->context->actor?->value !== $actor->value
            || (!$identification && $selected->context->reason === null)
        ) {
            return null;
        }
        $payload = $selected->event->payload();
        $operation = self::operation($person->id, $actor, $payload['intent']);
        if (
            $payload['provenance'] !== 'changed' || $payload['operation_id'] !== $operation->value
            || $payload['facts']['owner_user_id'] !== $person->ownerUserId?->value
            || ($intent !== null && !hash_equals($payload['intent'], $intent))
        ) {
            return null;
        }
        if ($selected->operation?->value !== $operation->value || $this->history->verifyOperation($operation) !== 1) {
            throw new CorruptHistoryException();
        }
        return [
            'person_id' => $person->id->value,
            'area' => $identification ? 'institutional_id' : 'profile',
            'version' => $version,
            'recorded_at' => $selected->recordedAt->format(DATE_ATOM),
        ];
    }

    public function contactChange(
        Person $person,
        EntityId $actor,
        string $area,
        int $version,
        ?ContactDetails $contact,
        ?AddressBook $addresses,
        ?EmergencyContacts $emergency,
        ?string $intent = null,
    ): ?array {
        $type = match ($area) {
            'contact' => PersonContactWasRecorded::class,
            'addresses' => PersonAddressesWereRecorded::class,
            'emergency' => PersonEmergencyContactsWereRecorded::class,
        };
        $selected = null;
        $observe = static function (StoredEvent $stored) use ($type, $version, &$selected): void {
            if ($stored->event instanceof $type && $stored->event->payload()['facts']['version'] === $version) {
                if ($selected !== null) {
                    throw new CorruptHistoryException();
                }
                $selected = $stored;
            }
        };
        $root = $this->load($person->id, observe: $observe)['root'];
        if ($area === 'emergency') {
            $this->checkEmergency($root, $person, $emergency);
        } else {
            $this->checkContact($root, $person, $contact);
            $this->checkAddresses($root, $addresses);
        }
        if ($selected?->context->actor?->value !== $actor->value) {
            return null;
        }
        $payload = $selected->event->payload();
        if ($intent !== null && !hash_equals($payload['intent'], $intent)) {
            return null;
        }
        $operation = DerivedIdentity::from(
            $person->id,
            'person.' . $area . ':' . $actor->value . ':' . $payload['intent']
        );
        // Observations and mailing-source retirement belong to another operation.
        if ($payload['operation_id'] !== $operation->value) {
            return null;
        }
        if (
            $selected->operation?->value !== $operation->value ||
            $selected->context->correlation?->value !== $operation->value ||
            $this->history->verifyOperation($operation) !== 1
        ) {
            throw new CorruptHistoryException();
        }
        return [
            'person_id' => $person->id->value,
            'area' => $area,
            'version' => $version,
            'recorded_at' => $selected->recordedAt->format(DATE_ATOM),
        ];
    }

    public function verifyEmergency(Person $person, ?EmergencyContacts $current): void
    {
        $this->checkEmergency($this->load($person->id)['root'], $person, $current);
    }
    private function checkEmergency(ProfileHistory $root, Person $person, ?EmergencyContacts $current): void
    {
        $root->verifyPerson($person);
        if ($root->emergency()?->facts() !== $current?->facts()) {
            throw new CorruptHistoryException();
        }
    }
    public function recordEmergency(
        Person $person,
        ?EmergencyContacts $before,
        EmergencyContacts $after,
        EntityId $operation,
        EntityId $actor,
        string $intent
    ): bool {
        $root = $this->load($person->id)['root'];
        $this->checkEmergency($root, $person, $before);
        if ($after->version !== ($before === null ? 1 : $before->version + 1)) {
            throw new ConcurrentModificationException('Reload the emergency contacts.');
        }
        if ($before !== null && $before->contacts === $after->contacts) {
            return false;
        }
        $this->observePerson($root, $person, $operation, $actor, $intent);
        $event = PersonEmergencyContactsWereRecorded::occur($root->aggregateId(), [
            'operation_id' => $operation->value, 'previous_operation_id' => $root->operation(),
            'facts' => $after->facts(), 'intent' => $intent,
        ], ['__aggregate_type' => 'person_profile'])->withPlayhead($root->playhead() + 1);
        $this->commit($root, $event, $operation, $actor, 'changed');
        return true;
    }
    public function educationReceipt(
        EntityId $person,
        EntityId $operation,
        EntityId $actor,
        string $intent
    ): ?EducationBackground {
        return $this->load($person, $operation, $actor, $intent)['education_receipt'];
    }
    public function educationDecision(
        Person $person,
        ?EducationBackground $current,
        EntityId $actor,
        int $version,
        bool $staff,
        ?string $expectedIntent = null,
    ): ?array {
        $selected = null;
        $observe = static function (StoredEvent $stored) use ($version, &$selected): void {
            if (!$stored->event instanceof PersonEducationWasRecorded) {
                return;
            }
            if ($stored->event->payload()['facts']['version'] === $version) {
                if ($selected !== null) {
                    throw new CorruptHistoryException();
                }
                $selected = $stored;
            }
        };
        $this->checkEducation($this->load($person->id, observe: $observe)['root'], $person, $current);
        if ($selected?->context->actor?->value !== $actor->value) {
            return null;
        }
        $payload = $selected->event->payload();
        $input = null;
        if ($payload['action'] === 'details_updated') {
            // The original instruction excludes any retained feedback on unchanged institutions.
            $entries = array_map(
                static fn (array $entry): array => array_intersect_key($entry, array_flip(EducationBackground::FIELDS)),
                $payload['facts']['entries']
            );
            $input = EducationBackground::fromInput($entries, $version);
        } elseif (!$staff) {
            return null;
        }
        $intent = self::intent([
            $version - 1, $input?->facts(), $payload['action'], $payload['entry_key'], $payload['reason'], $staff,
        ]);
        if (
            !hash_equals($payload['intent'], $intent) ||
            ($expectedIntent !== null && !hash_equals($expectedIntent, $intent))
        ) {
            return null;
        }
        $operation = DerivedIdentity::from($person->id, 'person.education:' . $actor->value . ':' . $intent);
        if (
            $payload['operation_id'] !== $operation->value || $selected->operation?->value !== $operation->value ||
            $selected->context->correlation?->value !== $operation->value ||
            $this->history->verifyOperation($operation) !== 1
        ) {
            throw new CorruptHistoryException();
        }
        return [
            'version' => $version,
            'action' => $payload['action'],
            'recorded_at' => $selected->recordedAt->format(DATE_ATOM),
        ];
    }

    public function verifyEducation(Person $person, ?EducationBackground $current): void
    {
        $this->checkEducation($this->load($person->id)['root'], $person, $current);
    }
    private function checkEducation(ProfileHistory $root, Person $person, ?EducationBackground $current): void
    {
        $root->verifyPerson($person);
        if ($root->education()?->facts() !== $current?->facts()) {
            throw new CorruptHistoryException();
        }
    }
    public function recordEducation(
        Person $person,
        ?EducationBackground $before,
        EducationBackground $after,
        EntityId $operation,
        EntityId $actor,
        string $intent,
        string $action,
        string $entryKey,
        #[\SensitiveParameter] string $reason
    ): bool {
        $root = $this->load($person->id)['root'];
        $this->checkEducation($root, $person, $before);
        if ($after->version !== ($before?->version ?? 0) + 1) {
            throw new ConcurrentModificationException('Reload the educational background.');
        }
        if ($after->entries === ($before?->entries ?? [])) {
            return false;
        }
        $after->assertTransition($before, $action, $entryKey, $reason);
        $this->observePerson($root, $person, $operation, $actor, $intent);
        $event = PersonEducationWasRecorded::occur($root->aggregateId(), [
            'operation_id' => $operation->value, 'previous_operation_id' => $root->operation(),
            'facts' => $after->facts(), 'intent' => $intent, 'action' => $action,
            'entry_key' => $entryKey, 'reason' => $reason,
        ], ['__aggregate_type' => 'person_profile'])->withPlayhead($root->playhead() + 1);
        $this->commit($root, $event, $operation, $actor, 'changed');
        return true;
    }
    public function addressReceipt(EntityId $person, EntityId $operation, EntityId $actor, string $intent): ?AddressBook
    {
        return $this->load($person, $operation, $actor, $intent)['address_receipt'];
    }
    public function verifyAddresses(Person $person, ?ContactDetails $contact, ?AddressBook $addresses): void
    {
        $root = $this->load($person->id)['root'];
        $this->checkContact($root, $person, $contact);
        $this->checkAddresses($root, $addresses);
    }
    private function checkAddresses(ProfileHistory $root, ?AddressBook $addresses): void
    {
        if ($root->addresses()?->facts() !== $addresses?->facts()) {
            throw new CorruptHistoryException();
        }
    }
    /** @return array{changed:bool,retired_contact:?ContactDetails} */
    public function recordAddresses(
        Person $person,
        ?ContactDetails $contact,
        ?AddressBook $before,
        AddressBook $after,
        EntityId $operation,
        EntityId $actor,
        string $intent
    ): array {
        $root = $this->load($person->id)['root'];
        $this->checkContact($root, $person, $contact);
        $this->checkAddresses($root, $before);
        if ($after->version !== ($before === null ? 1 : $before->version + 1)) {
            throw new ConcurrentModificationException('Reload the addresses.');
        }
        if (
            ($before === null && $after->addresses === [])
            || ($before !== null && $before->addresses === $after->addresses)
        ) {
            return ['changed' => false, 'retired_contact' => null];
        }
        $this->observePerson($root, $person, $operation, $actor, $intent);
        if ($contact !== null && $root->contact() === null) {
            $this->appendContact(
                $root,
                $contact,
                DerivedIdentity::from($operation, 'person.contact.observation'),
                $actor,
                $intent,
                'observed'
            );
        }
        $retired = null;
        if ($after->mailingManaged && $contact !== null && $contact->address !== '') {
            $retired = new ContactDetails($contact->preferredName, $contact->phone, '', $contact->version + 1);
            $this->appendContact(
                $root,
                $retired,
                DerivedIdentity::from($operation, 'person.mailing.source'),
                $actor,
                $intent,
                'changed'
            );
        }
        $event = PersonAddressesWereRecorded::occur($root->aggregateId(), [
            'operation_id' => $operation->value, 'previous_operation_id' => $root->operation(),
            'facts' => $after->facts(), 'intent' => $intent,
        ], ['__aggregate_type' => 'person_profile'])->withPlayhead($root->playhead() + 1);
        $this->commit($root, $event, $operation, $actor, 'changed');
        return ['changed' => true, 'retired_contact' => $retired];
    }
    public function verifyContact(Person $person, ?ContactDetails $current, ?AddressBook $addresses = null): int
    {
        $root = $this->load($person->id)['root'];
        $this->checkContact($root, $person, $current);
        $this->checkAddresses($root, $addresses);
        return $root->playhead();
    }
    private function checkContact(ProfileHistory $root, Person $person, ?ContactDetails $current): void
    {
        $root->verifyPerson($person);
        if ($root->contact() !== null && $root->contact()->facts() !== $current?->facts()) {
            throw new CorruptHistoryException();
        }
    }
    public function recordContact(
        Person $person,
        ?ContactDetails $before,
        ContactDetails $after,
        EntityId $operation,
        EntityId $actor,
        string $intent,
        ?AddressBook $addresses = null
    ): bool {
        $root = $this->load($person->id)['root'];
        $this->checkContact($root, $person, $before);
        $this->checkAddresses($root, $addresses);
        if ($after->version !== ($before === null ? 1 : $before->version + 1)) {
            throw new ConcurrentModificationException('Reload your current contact information.');
        }
        if (
            $before !== null && [$before->preferredName, $before->phone, $before->address]
            === [$after->preferredName, $after->phone, $after->address]
        ) {
            return false;
        }
        $this->observePerson($root, $person, $operation, $actor, $intent);
        if ($before !== null && $root->contact() === null) {
            $this->appendContact(
                $root,
                $before,
                DerivedIdentity::from($operation, 'person.contact.observation'),
                $actor,
                $intent,
                'observed'
            );
        }
        $this->appendContact($root, $after, $operation, $actor, $intent, $before === null ? 'created' : 'changed');
        return true;
    }
    private function observePerson(
        ProfileHistory $root,
        Person $person,
        EntityId $operation,
        EntityId $actor,
        string $intent
    ): void {
        if ($root->playhead() === 0) {
            $this->append(
                $root,
                $person,
                DerivedIdentity::from($operation, 'person.observation'),
                $actor,
                $intent,
                'observed'
            );
        }
    }
    private function appendContact(
        ProfileHistory $root,
        ContactDetails $contact,
        EntityId $operation,
        EntityId $actor,
        string $intent,
        string $provenance
    ): void {
        $event = PersonContactWasRecorded::occur($root->aggregateId(), [
            'operation_id' => $operation->value, 'previous_operation_id' => $root->operation(),
            'provenance' => $provenance, 'facts' => $contact->facts(), 'intent' => $intent,
        ], ['__aggregate_type' => 'person_profile'])->withPlayhead($root->playhead() + 1);
        $this->commit($root, $event, $operation, $actor, $provenance);
    }
    public function create(Person $person, EntityId $operation, EntityId $actor, string $intent): void
    {
        $root = $this->load($person->id)['root'];
        if ($root->playhead() !== 0) {
            throw new CorruptHistoryException();
        }
        $this->append($root, $person, $operation, $actor, $intent, 'created');
    }
    public function record(
        Person $before,
        Person $after,
        EntityId $operation,
        EntityId $actor,
        string $intent,
        #[\SensitiveParameter] ?string $reason = null,
    ): void {
        $root = $this->load($before->id)['root'];
        if (
            $before->id->value !== $after->id->value || ($root->person() !== null &&
            ProfileFacts::of($root->person()) !== ProfileFacts::of($before))
        ) {
            throw new CorruptHistoryException();
        }
        if (ProfileFacts::of($before) === ProfileFacts::of($after)) {
            return;
        }
        if ($root->playhead() === 0) {
            $baseline = DerivedIdentity::from($operation, 'person.observation');
            $this->append($root, $before, $baseline, $actor, $intent, 'observed');
        }
        $this->append($root, $after, $operation, $actor, $intent, 'changed', $reason);
    }
    private function append(
        ProfileHistory $root,
        Person $p,
        EntityId $operation,
        EntityId $actor,
        string $intent,
        string $provenance,
        #[\SensitiveParameter] ?string $reason = null,
    ): void {
        $version = $root->playhead();
        $e = PersonProfileWasRecorded::occur(
            $root->aggregateId(),
            ['operation_id' => $operation->value,
            'previous_operation_id' => $root->operation(), 'provenance' => $provenance,
            'facts' => ProfileFacts::of($p),
                'intent' => $intent],
            ['__aggregate_type' => 'person_profile']
        )->withPlayhead($version + 1);
        $this->commit($root, $e, $operation, $actor, $provenance, $reason);
    }
    private function commit(
        ProfileHistory $root,
        DomainEvent $event,
        EntityId $operation,
        EntityId $actor,
        string $provenance,
        #[\SensitiveParameter] ?string $reason = null,
    ): void {
        $version = $root->playhead();
        if ($version >= self::MAX_EVENTS) {
            throw new HistoryReadLimitException();
        }
        $root->acceptHistorical($event);
        $this->history->append(
            new StreamReference($root->aggregateId(), 'person_profile'),
            $operation,
            $version,
            new EventContext(
                $actor,
                $this->clock->now(),
                $operation,
                reason: $provenance === 'observed'
                    ? 'Current profile observed; earlier personal history is unknown.'
                    : $reason
            ),
            [$event]
        );
    }
    /** @return array{
     * root:ProfileHistory, receipt:?Person, contact_receipt:?ContactDetails,
     * emergency_receipt:?EmergencyContacts, address_receipt:?AddressBook, education_receipt:?EducationBackground
     * } */
    private function load(
        EntityId $id,
        ?EntityId $operation = null,
        ?EntityId $actor = null,
        ?string $intent = null,
        ?HistoryReadBudget $budget = null,
        ?callable $observe = null,
    ): array {
        $budget ??= new HistoryReadBudget();
        $root = ProfileHistory::root(new PersonProfileId($id->value));
        $receipt = null;
        $contactReceipt = null;
        $emergencyReceipt = null;
        $addressReceipt = null;
        $educationReceipt = null;
        $cursor = null;
        $count = 0;
        do {
            $page = $budget->page($this->history, new StreamReference($root->aggregateId(), 'person_profile'), $cursor);
            foreach ($page->events as $stored) {
                if (++$count > self::MAX_EVENTS) {
                    throw new HistoryReadLimitException();
                }
                $root->acceptRecorded($stored);
                if ($observe !== null) {
                    $observe($stored);
                }
                $p = $stored->event->payload();
                if ($p['operation_id'] === $operation?->value) {
                    if ($stored->context->actor?->value !== $actor?->value || $p['intent'] !== $intent) {
                        throw new AccessDeniedException('This profile operation has another actor or intent.');
                    }
                    if ($stored->event instanceof PersonEducationWasRecorded) {
                        $educationReceipt = $root->education();
                    } elseif ($stored->event instanceof PersonAddressesWereRecorded) {
                        $addressReceipt = $root->addresses();
                    } elseif ($stored->event instanceof PersonContactWasRecorded) {
                        $contactReceipt = $root->contact();
                    } elseif ($stored->event instanceof PersonEmergencyContactsWereRecorded) {
                        $emergencyReceipt = $root->emergency();
                    } else {
                        $receipt = $root->person();
                    }
                }
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        return ['root' => $root, 'receipt' => $receipt,
            'contact_receipt' => $contactReceipt, 'emergency_receipt' => $emergencyReceipt,
            'address_receipt' => $addressReceipt, 'education_receipt' => $educationReceipt];
    }
}
