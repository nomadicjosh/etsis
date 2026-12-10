<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Communications\Service\MessageCipher;
use Domain\Person\ProfileHistory;
use Domain\Person\Repository\AddressBookRepository;
use Domain\Person\Repository\EducationBackgroundRepository;
use Domain\Person\Repository\EmergencyContactsRepository;
use Domain\Person\Repository\PersonContactRepository;
use Domain\Person\Repository\PersonProfileRepository;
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

    public function run(EntityId $person, PersonRepairComponent $component, bool $apply, int $limit): string
    {
        $maintenance = $apply ? $this->maintenance->status() : null;
        if ($apply && $maintenance?->status !== 'down') {
            return 'maintenance_required';
        }
        return $this->transactions->run(function () use ($person, $component, $apply, $limit, $maintenance): string {
            if ($apply) {
                $this->profiles->lock($person);
            }
            $identity = $this->people->person($person);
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
            foreach ($component->targets() as $target) {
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
            $operations = [];
            $cursor = null;
            do {
                $page = $budget->page($this->history, $stream, $cursor);
                if ($page->throughVersion !== $head->event->playhead()) {
                    throw new ConcurrentModificationException('The Person profile history changed.');
                }
                foreach ($page->events as $event) {
                    $root->acceptRecorded($event);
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
            $root->verifyPerson($identity);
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
            $missing = false;
            $allMatch = true;
            foreach ($component->targets() as $target) {
                $original = $originals[$target->value];
                $recorded = match ($target) {
                    PersonRepairComponent::Contact => $root->contact(),
                    PersonRepairComponent::Addresses => $root->addresses(),
                    PersonRepairComponent::EmergencyContacts => $root->emergency(),
                    PersonRepairComponent::Education => $root->education(),
                    PersonRepairComponent::ContactAndAddresses,
                    PersonRepairComponent::AllProfileViews => throw new \LogicException(
                        'Expected a single projection.',
                    ),
                };
                $read = match ($target) {
                    PersonRepairComponent::Contact => $this->contacts->current(...),
                    PersonRepairComponent::Addresses => $this->addresses->current(...),
                    PersonRepairComponent::EmergencyContacts => $this->emergency->current(...),
                    PersonRepairComponent::Education => $this->education->current(...),
                    PersonRepairComponent::ContactAndAddresses,
                    PersonRepairComponent::AllProfileViews => throw new \LogicException(
                        'Expected a single projection.',
                    ),
                };
                if ($recorded === null) {
                    return 'unrecorded';
                }
                if ($original !== null && (string) $original['version'] !== (string) $recorded->version) {
                    return 'unsupported_projection';
                }

                try {
                    $matches = $read($person)?->facts() === $recorded->facts();
                } catch (CorruptHistoryException) {
                    $matches = false;
                }
                $plans[] = [$target, $original, $recorded, $read, $matches];
                $missing = $missing || $original === null;
                $allMatch = $allMatch && $matches;
            }
            $expectedRows = [];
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
                        $expected[$column] = $sealed;
                        $written = $this->sql->update(
                            $table,
                            [$column => $sealed],
                            $key + ['id' => $original['id'], 'version' => $recorded->version],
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
                $this->people->person($person) != $identity ||
                $this->singleRow('sis_person_identifiers', $key) !== $identityRow ||
                ($relatedTable !== null && $this->singleRow($relatedTable, $key) !== $relatedRow) ||
                ($related !== null && $related($person)?->facts() !== $relatedFacts) ||
                ($maintenance !== null && $this->maintenance->status()->revision() !== $maintenance->revision())
            ) {
                throw new ConcurrentModificationException('The Person recovery boundary changed.');
            }
            $budget->checkTime();

            if ($missing) {
                return $apply ? 'restored' : 'missing_projection';
            }
            return $allMatch ? 'ready' : ($apply ? 'applied' : 'needs_reconciliation');
        });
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
