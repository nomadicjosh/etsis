<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Communications\Service\MessageCipher;
use Domain\Person\Person;
use Domain\Person\ProfileHistory;
use Domain\Person\Repository\AddressBookRepository;
use Domain\Person\Repository\EducationBackgroundRepository;
use Domain\Person\Repository\EmergencyContactsRepository;
use Domain\Person\Repository\PersonContactRepository;
use Domain\Person\Repository\PersonProfileRepository;
use Domain\Person\ValueObject\AddressBook;
use Domain\Person\ValueObject\ContactDetails;
use Domain\Person\ValueObject\EducationBackground;
use Domain\Person\ValueObject\EmergencyContacts;
use Domain\Person\ValueObject\PersonProfileId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryVerificationFailedException;
use Domain\Shared\EventSourcing\HistoryVerificationStage;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\EventSourcing\SqlStreamPositionBoundary;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlPersonProfileReconciliation
{
    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private AdmissionsRepository $people,
        private PersonProfileRepository $profiles,
        private PersonContactRepository $contacts,
        private AddressBookRepository $addresses,
        private EmergencyContactsRepository $emergency,
        private EducationBackgroundRepository $education,
        private MessageCipher $cipher,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
    }

    public function run(
        EntityId $person,
        PersonRepairComponent $component,
        bool $apply,
        int $limit,
        bool $restoreStale = false,
    ): string {
        $maintenance = $apply ? $this->maintenance->status() : null;
        if ($apply && $maintenance?->status !== 'down') {
            return 'maintenance_required';
        }
        return $this->transactions->run(function () use (
            $person,
            $component,
            $apply,
            $limit,
            $maintenance,
            $restoreStale,
        ): string {
            $canonical = $component === PersonRepairComponent::Person;
            if ($apply && !$canonical) {
                $this->profiles->lock($person);
            }
            $identifierOnly = $component === PersonRepairComponent::Identifier;
            $accountLink = $component === PersonRepairComponent::AccountLink;
            $coreRepair = $identifierOnly || $accountLink || $canonical;
            $identity = $coreRepair ? null : $this->people->person($person);
            $personKey = ['id' => $person->value];
            $personRow = $coreRepair ? $this->singleRow('sis_persons', $personKey) : null;
            if ($coreRepair && !$canonical && $personRow === null) {
                return 'not_verified';
            }
            $related = match ($component) {
                PersonRepairComponent::Contact => $this->addresses->current(...),
                PersonRepairComponent::Addresses => $this->contacts->current(...),
                default => null,
            };
            $relatedTable = match ($component) {
                PersonRepairComponent::Contact => PersonRepairComponent::Addresses->storage()[0],
                PersonRepairComponent::Addresses => PersonRepairComponent::Contact->storage()[0],
                default => null,
            };
            $key = ['person_id' => $person->value];
            $identityRow = $this->singleRow('sis_person_identifiers', $key);
            $relatedRow = $relatedTable === null ? null : $this->singleRow($relatedTable, $key);
            $relatedFacts = $related === null ? null : $related($person)?->facts();
            $originals = [];
            $targets = $coreRepair ? [] : $component->targets();
            foreach ($targets as $target) {
                [$table] = $target->storage();
                $originals[$target->value] = $this->singleRow($table, $key);
            }
            $stream = new StreamReference(new PersonProfileId($person->value), 'person_profile');
            $streamKey = ['stream_type' => $stream->type, 'aggregate_id' => $person->value];
            $streamRow = $this->singleRow('sis_history_streams', $streamKey);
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
            $operations = $earlierFacts = [];
            $verifiedEarlierIdentifier = false;
            $opening = null;
            $cursor = null;
            do {
                $page = $budget->page($this->history, $stream, $cursor);
                if ($page->throughVersion !== $head->event->playhead()) {
                    throw new ConcurrentModificationException('The Person profile history changed.');
                }
                foreach ($page->events as $event) {
                    $root->acceptRecorded($event);
                    $opening ??= $event;
                    if ($restoreStale) {
                        if (($identifierOnly || $canonical) && $identityRow !== null) {
                            $verifiedEarlierIdentifier = $verifiedEarlierIdentifier ||
                                $this->identifierMatches($root->person(), $identityRow);
                        }
                        foreach ($targets as $target) {
                            $recorded = $this->recorded($root, $target);
                            if (
                                $recorded !== null &&
                                (string) $recorded->version === (string) ($originals[$target->value]['version'] ?? '')
                            ) {
                                $earlierFacts[$target->value] = $recorded->facts();
                            }
                        }
                    }
                    $operation = $root->operation() ?? throw new CorruptHistoryException();
                    if (isset($operations[$operation])) {
                        throw new CorruptHistoryException();
                    }
                    $operations[$operation] = true;
                }
                $cursor = $page->nextCursor;
            } while ($cursor !== null);

            if (
                $streamRow === null || (string) $streamRow['version'] !== (string) $root->playhead() ||
                $root->playhead() !== $head->event->playhead()
            ) {
                throw new ConcurrentModificationException('The Person profile history changed.');
            }
            $streamId = new EntityId($streamRow['id']);
            SqlStreamPositionBoundary::assertCommitted($this->sql, $streamId);
            $recordedRelated = match ($component) {
                PersonRepairComponent::Contact => $root->addresses()?->facts(),
                PersonRepairComponent::Addresses => $root->contact()?->facts(),
                default => null,
            };
            if ($root->person() === null || $recordedRelated !== $relatedFacts) {
                throw new CorruptHistoryException();
            }
            if ($identity !== null) {
                $root->verifyPerson($identity);
            }
            foreach (array_keys($operations) as $operation) {
                $budget->checkTime();
                try {
                    $receipt = $this->singleRow('sis_history_operations', ['id' => $operation]);
                    if ($receipt === null || $receipt['stream_id'] !== $streamId->value) {
                        throw new CorruptHistoryException();
                    }
                    if ($this->history->verifyOperation(new EntityId($operation)) !== 1) {
                        throw new CorruptHistoryException();
                    }
                } catch (CorruptHistoryException $failure) {
                    throw new HistoryVerificationFailedException(
                        kind: $failure->kind,
                        stage: HistoryVerificationStage::OperationReceipt,
                    );
                }
                $operations[$operation] = hash('sha256', $receipt['sealed_receipt']);
            }
            $budget->checkTime();
            $plans = [];
            $expectedRows = [];
            $repairIdentifier = $identifierOnly || ($canonical && $personRow !== null);
            $missing = $repairIdentifier && $identityRow === null;
            $allMatch = true;
            $accountEvidence = null;
            if ($canonical && $personRow === null) {
                $recordedPerson = $root->person();
                if ($identityRow !== null) {
                    return 'unsupported_projection';
                }
                $this->verifyIdentifierAvailability($recordedPerson, null);
                $accountEvidence = new SqlPersonAccountLinkEvidence($this->sql, $this->history);
                if (!$accountEvidence->verify($recordedPerson, $opening, false, $apply, $budget)) {
                    return 'unsupported_projection';
                }
                $missing = true;
                if ($apply) {
                    $this->people->addPerson($recordedPerson);
                    $personRow = $this->singleRow('sis_persons', $personKey);
                    $expectedRows['sis_person_identifiers'] = $this->singleRow('sis_person_identifiers', $key);
                    $root->verifyPerson($this->people->person($person));
                }
            } elseif ($accountLink || $canonical) {
                $recordedPerson = $root->person();
                if ($canonical && $apply) {
                    $this->profiles->lock($person);
                }
                $linked = $personRow['owner_user_id'];
                if ($linked !== null && $linked !== $recordedPerson->ownerUserId?->value) {
                    return 'unsupported_projection';
                }
                $expectedPerson = array_replace($personRow, ['owner_user_id' => $recordedPerson->ownerUserId?->value]);
                $this->verifyIdentifierRoute($recordedPerson, $expectedPerson, $identityRow);
                if ($identityRow === null && !$repairIdentifier) {
                    return 'unsupported_projection';
                }
                if (
                    $identityRow !== null && !$this->identifierMatches($recordedPerson, $identityRow) &&
                    !$verifiedEarlierIdentifier
                ) {
                    return 'unsupported_projection';
                }
                $accountEvidence = new SqlPersonAccountLinkEvidence($this->sql, $this->history);
                if (!$accountEvidence->verify($recordedPerson, $opening, $linked !== null, $apply, $budget)) {
                    return 'unsupported_projection';
                }
                $missing = $missing || $linked === null;
                if ($linked === null && $apply) {
                    $q = $this->sql->quote(...);
                    if (
                        $this->sql->execute(
                            'UPDATE ' . $q('sis_persons') . ' SET ' . $q('owner_user_id') . ' = ? WHERE '
                            . $q('id') . ' = ? AND ' . $q('owner_user_id') . ' IS NULL',
                            [$expectedPerson['owner_user_id'], $person->value],
                        ) !== 1
                    ) {
                        throw new ConcurrentModificationException('The Person account link changed during recovery.');
                    }
                    $personRow = $expectedPerson;
                }
            }
            if ($repairIdentifier) {
                $recordedPerson = $root->person();
                if ($identifierOnly) {
                    $this->verifyIdentifierRoute($recordedPerson, $personRow, $identityRow);
                }
                $allMatch = $identityRow !== null && $this->identifierMatches($recordedPerson, $identityRow);
                if ($identityRow !== null && !$allMatch && !$verifiedEarlierIdentifier) {
                    return 'unsupported_projection';
                }
                if ($apply && !$allMatch) {
                    $fields = [
                        'institutional_id' => $recordedPerson->institutionalId->value,
                        'version' => $recordedPerson->identityVersion,
                    ];
                    if ($identityRow === null) {
                        $expectedRows['sis_person_identifiers'] = ['id' => EntityId::generate()->value]
                            + $key + $fields;
                        $this->sql->insert('sis_person_identifiers', $expectedRows['sis_person_identifiers']);
                    } else {
                        $expectedRows['sis_person_identifiers'] = array_replace($identityRow, $fields);
                        if ($this->sql->update('sis_person_identifiers', $fields, $identityRow) !== 1) {
                            throw new ConcurrentModificationException('The Person identifier changed during recovery.');
                        }
                    }
                }
            }
            foreach ($targets as $target) {
                $original = $originals[$target->value];
                $recorded = $this->recorded($root, $target);
                $read = match ($target) {
                    PersonRepairComponent::Contact => $this->contacts->current(...),
                    PersonRepairComponent::Addresses => $this->addresses->current(...),
                    PersonRepairComponent::EmergencyContacts => $this->emergency->current(...),
                    PersonRepairComponent::Education => $this->education->current(...),
                    PersonRepairComponent::Identifier,
                    PersonRepairComponent::AccountLink,
                    PersonRepairComponent::Person,
                    PersonRepairComponent::ContactAndAddresses,
                    PersonRepairComponent::AllProfileViews => throw new \LogicException(
                        'Expected a single projection.',
                    ),
                };
                if ($recorded === null) {
                    return 'unrecorded';
                }
                $stale = $original !== null && (string) $original['version'] !== (string) $recorded->version;
                if ($stale && !$restoreStale) {
                    return 'unsupported_projection';
                }
                try {
                    $current = $read($person)?->facts();
                } catch (CorruptHistoryException) {
                    $current = null;
                }
                if (
                    $stale && ($current === null ||
                    $current !== ($earlierFacts[$target->value] ?? null))
                ) {
                    return 'unsupported_projection';
                }
                $matches = $current === $recorded->facts();
                $plans[] = [$target, $original, $recorded, $read, $matches];
                $missing = $missing || $original === null;
                $allMatch = $allMatch && $matches;
            }
            foreach ($plans as [$target, $original, $recorded, $read, $matches]) {
                [$table, $column] = $target->storage();
                $expected = $original;
                if ($this->singleRow($table, $key) !== $original) {
                    throw new ConcurrentModificationException('The selected Person projection changed.');
                }
                if ($apply && !$matches) {
                    $fields = $recorded->facts();
                    $payload = match ($target) {
                        PersonRepairComponent::Contact => array_diff_key($fields, ['version' => true]),
                        PersonRepairComponent::Addresses => [
                            'purpose' => 'person.addresses.v1', 'person_id' => $person->value, 'facts' => $fields,
                        ],
                        PersonRepairComponent::EmergencyContacts => $fields['contacts'],
                        PersonRepairComponent::Education => $fields['entries'],
                        PersonRepairComponent::Identifier,
                        PersonRepairComponent::AccountLink,
                        PersonRepairComponent::Person,
                        PersonRepairComponent::ContactAndAddresses,
                        PersonRepairComponent::AllProfileViews => throw new \LogicException(
                            'Expected a single projection.',
                        ),
                    };
                    $sealed = $this->cipher->seal(json_encode($payload, JSON_THROW_ON_ERROR));
                    if ($original === null) {
                        // The missing row is disposable. Its ID is not part of the recorded Person facts.
                        $expected = ['id' => EntityId::generate()->value] + $key
                            + [$column => $sealed, 'version' => $recorded->version];
                        $this->sql->insert($table, $expected);
                    } else {
                        $fields = [$column => $sealed, 'version' => $recorded->version];
                        $expected = array_replace($expected, $fields);
                        $written = $this->sql->update(
                            $table,
                            $fields,
                            $key + ['id' => $original['id'], 'version' => $original['version']],
                        );
                        if ($written !== 1) {
                            throw new ConcurrentModificationException('The selected Person projection changed.');
                        }
                    }
                    if ($read($person)?->facts() !== $recorded->facts()) {
                        throw new ConcurrentModificationException('The selected Person projection changed.');
                    }
                }
                $expectedRows[$table] = $expected;
            }

            foreach ($expectedRows as $table => $expected) {
                $current = $this->singleRow($table, $key);
                if ($current !== null && $expected !== null) {
                    $current['version'] = (string) $current['version'];
                    $expected['version'] = (string) $expected['version'];
                    ksort($current);
                    ksort($expected);
                }
                if ($current !== $expected) {
                    throw new ConcurrentModificationException('The selected Person projection changed.');
                }
            }
            SqlStreamPositionBoundary::assertCommitted($this->sql, $streamId);
            foreach ($operations as $operation => $receiptHash) {
                $budget->checkTime();
                $receipt = $this->singleRow('sis_history_operations', ['id' => $operation]);
                if (
                    $receipt === null || $receipt['stream_id'] !== $streamId->value ||
                    !hash_equals($receiptHash, hash('sha256', $receipt['sealed_receipt']))
                ) {
                    throw new ConcurrentModificationException('A Person operation receipt changed during recovery.');
                }
            }
            if (
                $this->singleRow('sis_history_streams', $streamKey) !== $streamRow ||
                $this->history->latest($stream)?->hash !== $head->hash ||
                ($coreRepair && $this->singleRow('sis_persons', $personKey) !== $personRow) ||
                (!$coreRepair && $this->people->person($person) != $identity) ||
                (!isset($expectedRows['sis_person_identifiers']) &&
                    $this->singleRow('sis_person_identifiers', $key) !== $identityRow) ||
                ($relatedTable !== null && $this->singleRow($relatedTable, $key) !== $relatedRow) ||
                ($related !== null && $related($person)?->facts() !== $relatedFacts) ||
                ($maintenance !== null && $this->maintenance->status()->revision() !== $maintenance->revision())
            ) {
                throw new ConcurrentModificationException('The Person recovery boundary changed.');
            }
            if ($accountEvidence !== null) {
                $accountEvidence->assertCurrent(isset($personRow['owner_user_id']));
            }
            $budget->checkTime();

            if ($missing) {
                return $apply ? 'restored' : 'missing_projection';
            }
            return $allMatch ? 'ready' : ($apply ? 'applied' : 'needs_reconciliation');
        });
    }

    private function recorded(
        ProfileHistory $root,
        PersonRepairComponent $target,
    ): AddressBook|ContactDetails|EducationBackground|EmergencyContacts|null {
        return match ($target) {
            PersonRepairComponent::Contact => $root->contact(),
            PersonRepairComponent::Addresses => $root->addresses(),
            PersonRepairComponent::EmergencyContacts => $root->emergency(),
            PersonRepairComponent::Education => $root->education(),
            PersonRepairComponent::Identifier,
            PersonRepairComponent::AccountLink,
            PersonRepairComponent::Person,
            PersonRepairComponent::ContactAndAddresses,
            PersonRepairComponent::AllProfileViews => throw new \LogicException('Expected a single projection.'),
        };
    }

    /**
     * @param array<string,mixed> $person
     * @param array<string,mixed>|null $identifier
     */
    private function verifyIdentifierRoute(
        Person $recorded,
        #[\SensitiveParameter] array $person,
        #[\SensitiveParameter] ?array $identifier,
    ): void {
        if (
            $person['owner_user_id'] !== $recorded->ownerUserId?->value ||
            $person['given_name'] !== $recorded->givenName ||
            $person['family_name'] !== $recorded->familyName ||
            !in_array($person['directory_restricted'], [0, 1, '0', '1', false, true], true) ||
            (bool) $person['directory_restricted'] !== $recorded->directoryRestricted
        ) {
            throw new CorruptHistoryException();
        }
        $this->verifyIdentifierAvailability($recorded, $identifier);
    }

    /** @param array<string,mixed>|null $identifier */
    private function verifyIdentifierAvailability(
        Person $recorded,
        #[\SensitiveParameter] ?array $identifier,
    ): void {
        $route = $this->singleRow('sis_person_identifiers', [
            'institutional_id' => $recorded->institutionalId->value,
        ]);
        if ($route !== null && $route !== $identifier) {
            throw new CorruptHistoryException();
        }
    }

    /** @param array<string,mixed> $identifier */
    private function identifierMatches(?Person $recorded, #[\SensitiveParameter] array $identifier): bool
    {
        return $recorded !== null && $identifier['institutional_id'] === $recorded->institutionalId->value
        && (string) $identifier['version'] === (string) $recorded->identityVersion;
    }

    /** @param array<string, string> $key
     * @return array<string, mixed>|null */
    private function singleRow(string $table, array $key): ?array
    {
        $rows = $this->sql->rows($table, $key, 2);
        if (count($rows) > 1) {
            throw new CorruptHistoryException();
        }
        return $rows[0] ?? null;
    }
}
