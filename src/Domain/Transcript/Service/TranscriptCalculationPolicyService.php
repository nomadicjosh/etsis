<?php

declare(strict_types=1);

namespace Domain\Transcript\Service;

use Domain\Access\Repository\AccessRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Catalog\Enum\ClassificationKind;
use Domain\Catalog\Repository\ClassificationRepository;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transcript\ValueObject\TranscriptCalculationDefinition;

use function Codefy\Framework\Helpers\trans;

/** Institution-controlled publication; never converts or changes a student's academic facts. */
final readonly class TranscriptCalculationPolicyService
{
    public function __construct(
        private TranscriptCalculationLedger $ledger,
        private StudentAccess $access,
        private AccessRepository $roles,
        private ClassificationRepository $levels,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private ReviewProof $proof,
    ) {
    }

    private function authorize(bool $write, ?EntityId $expected = null): EntityId
    {
        $actor = $this->access->requirePermission('sis:transcript:manage');
        if (
            $this->access->requirePermission('sis:student:read')->value !== $actor->value
            || $this->access->authenticatedUserId()->value !== $actor->value
            || ($write && $this->access->requirePermission('sis:transcript:policy')->value !== $actor->value)
            || ($expected !== null && $expected->value !== $actor->value)
        ) {
            throw new AccessDeniedException();
        }
        return $actor;
    }

    private function budget(): HistoryReadBudget
    {
        return new HistoryReadBudget(maximumBytes: 4194304, maximumMilliseconds: 5000);
    }

    public function current(): array
    {
        $actor = $this->authorize(false);
        $state = $this->ledger->state($this->budget());
        $this->authorize(false, $actor);
        return array_intersect_key($state, array_flip(['version', 'publication_id', 'definition']));
    }

    public function publicationReceipt(EntityId $operation): array
    {
        $actor = $this->authorize(true);
        return $this->transactions->run(function () use ($operation, $actor): array {
            $this->roles->lock();
            $this->authorize(true, $actor);
            $budget = $this->budget();
            $state = $this->ledger->state($budget, $operation);
            $original = $state['operations'][$operation->value] ?? null;
            if ($original === null || $original['actor_id'] !== $actor->value) {
                throw new RecordNotFoundException(trans('Saved calculation publication not found.'));
            }
            $this->audit->record($actor, 'transcript.calculation_policy_receipt_read', $operation);
            $this->authorize(true, $actor);
            if ($state !== $this->ledger->state($budget, $operation)) {
                throw new ConcurrentModificationException();
            }
            $this->ledger->assertOperation($operation, $budget);
            if ($state['publication_id'] !== $operation->value) {
                $this->ledger->assertOperation(new EntityId($state['publication_id']), $budget);
            }
            $this->authorize(true, $actor);
            return [
                'publication_id' => $operation->value,
                'version' => $original['version'],
                'definition' => $original['definition'],
                'recorded_at' => $original['recorded_at'],
                'current' => array_intersect_key($state, array_flip(['version', 'publication_id', 'definition'])),
            ];
        });
    }

    public function profileId(): EntityId
    {
        $actor = $this->authorize(true);
        $id = EntityId::generate();
        $this->authorize(true, $actor);
        return $id;
    }

    public function editor(): array
    {
        $actor = $this->authorize(true);
        $budget = $this->budget();
        $state = $this->ledger->state($budget);
        $selected = [];
        foreach ($state['definition'] as $profile) {
            foreach ($profile['levels'] as $id) {
                $selected[$id] = true;
            }
        }
        $labels = [];
        foreach (array_keys($selected) as $id) {
            $budget->checkTime();
            try {
                $level = $this->levels->get(new EntityId($id));
                $labels[] = array_intersect_key($level, array_flip(['id', 'code', 'title', 'active']));
            } catch (RecordNotFoundException) {
                $labels[] = ['id' => $id, 'active' => false];
            }
        }
        $this->authorize(true, $actor);
        return array_intersect_key($state, array_flip(['version', 'publication_id', 'definition'])) + [
            'level_labels' => $labels,
        ];
    }

    public function levels(string $search = '', ?EntityId $after = null): array
    {
        $actor = $this->authorize(true);
        if (
            mb_strlen($search) > 80 || !mb_check_encoding($search, 'UTF-8')
            || preg_match('/[\x00-\x1F\x7F]/', $search)
        ) {
            throw new ValidationException([[
                'field' => 'search', 'message' => trans('Use a search of up to eighty characters.'),
            ]]);
        }
        $search = trim($search);
        $rows = $this->levels->page(ClassificationKind::AcademicLevel, $search, $after);
        $this->authorize(true, $actor);
        return [
            'search' => $search,
            'after' => $after?->value,
            'items' => array_map(static fn(array $row): array => array_intersect_key(
                $row,
                array_flip(['id', 'code', 'title', 'active'])
            ), array_slice($rows, 0, 20)),
            'next_after' => count($rows) > 20 ? $rows[19]['id'] : null,
        ];
    }

    private function validate(array $definition, string $reason, array $state, HistoryReadBudget $budget): string
    {
        TranscriptCalculationDefinition::validate($definition);
        $reason = trim($reason);
        if (
            $reason === '' || !mb_check_encoding($reason, 'UTF-8') || mb_strlen($reason) > 10000
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $reason)
        ) {
            throw new ValidationException([[
                'field' => 'reason', 'message' => trans('Enter a reason of up to 10,000 characters.'),
            ]]);
        }
        $selected = [];
        foreach ($definition as $profile) {
            if (
                isset($state['identities'][$profile['id']])
                && $state['identities'][$profile['id']] !== $profile['code']
            ) {
                throw new ValidationException([['field' => 'code', 'message' => trans(
                    'Keep the original code for an existing calculation profile. '
                        . 'Create a new profile for a new identity.'
                )]]);
            }
            foreach ($profile['active'] ? $profile['levels'] : [] as $id) {
                $selected[$id] = new EntityId($id);
            }
        }
        ksort($selected);
        foreach ($selected as $id) {
            $budget->checkTime();
            try {
                $this->levels->lock($id);
                $level = $this->levels->get($id);
            } catch (RecordNotFoundException) {
                $level = null;
            }
            if ($level === null || $level['kind'] !== 'academic_level' || !(bool) $level['active']) {
                throw new ValidationException([['field' => 'levels', 'message' => trans(
                    'Choose available academic-level references for new calculation-policy publications.'
                )]]);
            }
        }
        $budget->checkTime();
        return $reason;
    }

    public function review(int $version, array $definition, #[\SensitiveParameter] string $reason): array
    {
        $actor = $this->authorize(true);
        return $this->transactions->run(function () use ($version, $definition, $reason, $actor): array {
            $budget = $this->budget();
            $state = $this->ledger->state($budget);
            if ($version !== $state['version']) {
                throw new ConcurrentModificationException();
            }
            $reason = $this->validate($definition, $reason, $state, $budget);
            $revision = LedgerSchema::hash([$definition, $reason, TranscriptCalculationLedger::basis($state)]);
            $operation = EntityId::generate();
            $this->audit->record(
                $actor,
                'transcript.calculation_policy_reviewed',
                new EntityId(TranscriptCalculationLedger::ID)
            );
            $this->authorize(true, $actor);
            if (
                TranscriptCalculationLedger::basis($state)
                !== TranscriptCalculationLedger::basis($this->ledger->state($budget))
            ) {
                throw new ConcurrentModificationException();
            }
            $this->validate($definition, $reason, $state, $budget);
            return [
                'version' => $version, 'definition' => $definition, 'reason' => $reason,
                'before' => $state['definition'],
                'operation_id' => $operation->value, 'revision' => $revision,
                'review_token' => $this->proof->issue(
                    'transcript_calculation',
                    'publish',
                    new EntityId(TranscriptCalculationLedger::ID),
                    $actor,
                    $operation,
                    $revision
                ),
            ];
        });
    }

    public function confirm(
        EntityId $operation,
        int $version,
        array $definition,
        #[\SensitiveParameter] string $reason,
        string $revision,
        #[\SensitiveParameter] string $token,
    ): array {
        return $this->confirming($operation, $version, $definition, $reason, $revision, $token, false);
    }

    /**
     * Reads back a confirmed publication with the confirmation's own checks. Records nothing.
     */
    public function confirmed(
        EntityId $operation,
        int $version,
        array $definition,
        #[\SensitiveParameter] string $reason,
        string $revision,
        #[\SensitiveParameter] string $token,
    ): array {
        return $this->confirming($operation, $version, $definition, $reason, $revision, $token, true);
    }

    private function confirming(
        EntityId $operation,
        int $version,
        array $definition,
        #[\SensitiveParameter] string $reason,
        string $revision,
        #[\SensitiveParameter] string $token,
        bool $replay,
    ): array {
        $actor = $this->authorize(true);
        TranscriptCalculationDefinition::validate($definition);
        return $this->transactions->run(function () use (
            $operation,
            $version,
            $definition,
            $reason,
            $revision,
            $token,
            $actor,
            $replay,
        ): array {
            $this->roles->lock();
            $this->authorize(true, $actor);
            $budget = $this->budget();
            $state = $this->ledger->state($budget, $operation);
            $accepted = $state['operations'][$operation->value] ?? null;
            if ($accepted !== null) {
                if (
                    $accepted['actor_id'] !== $actor->value || $accepted['version'] !== $version + 1
                    || $accepted['intent'] !== $revision
                    || $revision !== LedgerSchema::hash([$definition, trim($reason), $accepted['basis_hash']])
                ) {
                    throw new ConcurrentModificationException();
                }
                $this->proof->validate(
                    $token,
                    'transcript_calculation',
                    'publish',
                    new EntityId(TranscriptCalculationLedger::ID),
                    $actor,
                    $operation,
                    $revision,
                    true
                );
                $this->ledger->assertOperation($operation, $budget);
                $this->authorize(true, $actor);
                return ['publication_id' => $operation->value, 'version' => $accepted['version']];
            }
            if ($replay) {
                throw new RecordNotFoundException(trans('Saved calculation publication not found.'));
            }
            $reason = $this->validate($definition, $reason, $state, $budget);
            if (
                $state['version'] !== $version
                || LedgerSchema::hash([$definition, $reason, TranscriptCalculationLedger::basis($state)]) !== $revision
            ) {
                throw new ConcurrentModificationException();
            }
            $this->proof->validate(
                $token,
                'transcript_calculation',
                'publish',
                new EntityId(TranscriptCalculationLedger::ID),
                $actor,
                $operation,
                $revision
            );
            $this->ledger->publish($state, $definition, new EventContext(
                $actor,
                $this->clock->now(),
                $operation,
                reason: $reason
            ));
            $this->audit->record(
                $actor,
                'transcript.calculation_policy_published',
                new EntityId(TranscriptCalculationLedger::ID)
            );
            $this->authorize(true, $actor);
            $current = $this->ledger->state($budget, $operation);
            if (
                $current['version'] !== $version + 1 || $current['publication_id'] !== $operation->value
                || LedgerSchema::hash($current['definition']) !== LedgerSchema::hash($definition)
            ) {
                throw new ConcurrentModificationException();
            }
            $this->validate($definition, $reason, $current, $budget);
            $this->ledger->assertOperation($operation, $budget);
            $this->proof->validate(
                $token,
                'transcript_calculation',
                'publish',
                new EntityId(TranscriptCalculationLedger::ID),
                $actor,
                $operation,
                $revision
            );
            $this->authorize(true, $actor);
            return ['publication_id' => $operation->value, 'version' => $current['version']];
        });
    }
}
