<?php

declare(strict_types=1);

namespace Domain\Transcript\Service;

use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** Internal bounded selection. The document reader/writer establishes current student authority. */
final readonly class TranscriptCalculationSource
{
    public function __construct(private TranscriptCalculationLedger $ledger)
    {
    }

    public function choices(array $scope, HistoryReadBudget $budget): array
    {
        if (($scope['purpose'] ?? 'academic') !== 'academic') {
            return [];
        }
        $state = $this->ledger->state($budget);
        return array_values(array_filter($state['definition'], static fn(array $profile): bool =>
            $profile['active'] && ($profile['levels'] === []
                || in_array($scope['academic_level']['id'] ?? null, $profile['levels'], true))));
    }

    public function select(EntityId $id, array $scope, HistoryReadBudget $budget): array
    {
        if (($scope['purpose'] ?? 'academic') === 'academic') {
            $state = $this->ledger->state($budget);
            foreach ($state['definition'] as $profile) {
                if (
                    $profile['id'] === $id->value && $profile['active'] && ($profile['levels'] === []
                    || in_array($scope['academic_level']['id'] ?? null, $profile['levels'], true))
                ) {
                    $this->ledger->assertOperation(new EntityId($state['publication_id']), $budget);
                    return ['publication_id' => $state['publication_id'], 'version' => $state['version'],
                        'profile' => $profile];
                }
            }
        }
        throw new ValidationException([['field' => 'calculation_profile_id', 'message' => trans(
            'Choose a published calculation profile available for this academic transcript.'
        )]]);
    }

    /** Retained originals use their genuine publication, including after retirement or later revisions. */
    public function retained(array $selection, HistoryReadBudget $budget): array
    {
        if (
            count($selection) !== 3 || !is_string($selection['publication_id'] ?? null)
            || !is_int($selection['version'] ?? null)
            || !is_array($selection['profile'] ?? null)
        ) {
            throw new CorruptHistoryException();
        }
        $operation = new EntityId($selection['publication_id']);
        $state = $this->ledger->state($budget, $operation);
        $publication = $state['operations'][$operation->value] ?? null;
        if (
            $publication === null || $publication['version'] !== $selection['version']
            || !in_array($selection['profile'], $publication['definition'], true)
        ) {
            throw new CorruptHistoryException();
        }
        $this->ledger->assertOperation($operation, $budget);
        return $selection;
    }
}
