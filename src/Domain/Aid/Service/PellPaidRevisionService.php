<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Aid\ValueObject\PellPaidRevisionRules;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\Service\LedgerControl;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Service\Clock;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** Records a genuine revised calculation; old money and the outstanding clearance remain separate facts. */
final readonly class PellPaidRevisionService
{
    public function __construct(
        private PellAwardLedger $awards,
        private PellAwardService $authorizations,
        private EligibilityService $eligibility,
        private PellDisbursementSources $financial,
        private PellFederalFence $fence,
        private LedgerControl $control,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private ReviewProof $proof
    ) {
    }

    private function scope(EntityId $student): array
    {
        $scope = $this->authorizations->paidRevisionAuthority($student);
        $this->control->records->lock();
        return $scope;
    }

    private function root(EntityId $student, int $year, array $scope): array
    {
        $r = $this->awards->load(PellAwardLedger::id($student, $year)) ?? throw new RecordNotFoundException();
        if ($r['definition']['person_id'] !== $scope['person_id']) {
            throw new AccessDeniedException();
        }
        if ($r['definition']['financial_actions'] === [] || $r['definition']['cancelled']) {
            throw new InvalidArgumentException(trans('Select the genuine paid Pell award for this revision.'));
        }
        return $r;
    }

    private function capture(EntityId $student, int $year, #[\SensitiveParameter] array $r): array
    {
        return ['award' => PellAwardLedger::position($r),
            'calculations' => $this->eligibility->paidRevisionSources($student, $year),
            'financial' => $this->financial->capture($r),
            'peers' => array_map(PellFederalReportChain::position(...), $this->fence->inspect($r))];
    }

    private static function sameCalculation(#[\SensitiveParameter] array $a, #[\SensitiveParameter] array $b): bool
    {
        return LedgerSchema::hash(array_diff_key($a, ['reviewed_on' => true])) ===
        LedgerSchema::hash(array_diff_key($b, ['reviewed_on' => true]));
    }

    /** Restricted allocation boundary. A historical source root is reconstructed from actual recorded events. */
    public function paidAllocationSources(EntityId $student, int $year, ?int $atVersion = null): array
    {
        return $this->transactions->run(function () use ($student, $year, $atVersion): array {
            $scope = $this->scope($student);
            $current = $this->root($student, $year, $scope);
            $r = $current;
            if ($atVersion !== null) {
                if ($atVersion < 1 || $atVersion > $current['version']) {
                    throw new ConcurrentModificationException();
                }
                $r = array_replace($current, ['version' => $atVersion,
                    'definition' => $current['history'][$atVersion - 1]['definition'],
                    'history' => array_slice($current['history'], 0, $atVersion)]);
            }
            $revision = $r['definition']['paid_revision'] ?? throw new InvalidArgumentException(
                trans('Record the actual revised calculation before allocating a paid award.')
            );
            $basis = $this->capture($student, $year, $r);
            if (
                !self::sameCalculation($revision['basis']['calculations'], $basis['calculations']) ||
                $scope !== $this->scope($student) ||
                $current['version'] !== $this->root($student, $year, $scope)['version']
            ) {
                throw new ConcurrentModificationException(
                    trans('Record the current changed calculation before allocating.')
                );
            }
            return ['scope' => $scope, 'root' => $current, 'source_root' => $r, 'basis' => $basis];
        });
    }

    /** Historical allocation receipts retain genuine earlier sources without requiring them to be current. */
    public function paidAllocationReceiptRoot(EntityId $student, int $year): array
    {
        return $this->transactions->run(function () use ($student, $year): array {
            $scope = $this->scope($student);
            return ['scope' => $scope, 'root' => $this->root($student, $year, $scope)];
        });
    }

    /** Historical allocation receipts retain genuine earlier sources without requiring them to be current. */
    public function verifyPaidAllocationSources(
        EntityId $student,
        int $year,
        #[\SensitiveParameter] array $allocation
    ): array {
        return $this->transactions->run(function () use ($student, $year, $allocation): array {
            $scope = $this->scope($student);
            $this->verifyRecorded($student, $year, $this->root($student, $year, $scope), $allocation);
            if ($scope !== $this->scope($student)) {
                throw new ConcurrentModificationException();
            }
            return $scope;
        });
    }

    private function verifyRecorded(
        EntityId $student,
        int $year,
        #[\SensitiveParameter] array $r,
        #[\SensitiveParameter] array $revision
    ): void {
        $basis = $revision['basis'];
        $this->eligibility->verifyPaidRevisionSources($student, $year, $basis['calculations']);
        PellPaidRevisionSources::verifyRetainedFinancial(
            $basis['financial']['items'],
            $this->financial->capture($r)['items']
        );
        $peers = array_column($this->fence->inspect($r), null, 'id');
        foreach ($basis['peers'] as $position) {
            $peer = $peers[$position['id']] ?? throw new CorruptHistoryException();
            $original = $peer['history'][$position['version'] - 1] ?? throw new CorruptHistoryException();
            if ($original['event_id'] !== $position['event_id']) {
                throw new CorruptHistoryException();
            }
            $state = null;
            foreach (array_slice($peer['history'], 0, $position['version']) as $fact) {
                $state = \Domain\Aid\ValueObject\FederalExchangeRules::apply(
                    $state,
                    $fact['action'],
                    array_intersect_key($fact, array_flip([
                        'version', 'event_id', 'actor_id', 'on', 'effective_at', 'recorded_at',
                    ]))
                );
            }
            if (LedgerSchema::hash($state) !== $position['source_hash']) {
                throw new CorruptHistoryException();
            }
        }
    }

    public function context(EntityId $student, int $year): array
    {
        return $this->transactions->run(function () use ($student, $year): array {
            $scope = $this->scope($student);
            $r = $this->root($student, $year, $scope);
            $basis = $this->capture($student, $year, $r);
            $preview = PellPaidRevisionSources::preview(
                $r['definition'],
                $basis['calculations'],
                $basis['financial']['items']
            );
            $this->audit->record(
                new EntityId($scope['actor_id']),
                'pell_paid_revision.context_read',
                new EntityId($r['id'])
            );
            $after = $this->root($student, $year, $this->scope($student));
            if (
                $scope !== $this->scope($student) || LedgerSchema::hash($basis) !==
                LedgerSchema::hash($this->capture($student, $year, $after))
            ) {
                throw new ConcurrentModificationException();
            }
            $context = EntityId::generate();
            $revision = $r['definition']['paid_revision'];
            return ['id' => $r['id'], 'student_id' => $student->value, 'year' => $year, 'version' => $r['version'],
                'reviewed_on' => $this->clock->now()->format('Y-m-d'), 'preview' => $preview,
                'current_revision' => $revision === null ? null : PellPaidRevisionRules::publicView($revision),
                'revision_needed' => $revision === null ||
                    !self::sameCalculation($revision['basis']['calculations'], $basis['calculations']),
                'context_id' => $context->value, 'source_token' => $this->proof->issue(
                    'pell_paid_revision_context',
                    'capture',
                    new EntityId($r['id']),
                    new EntityId($scope['actor_id']),
                    $context,
                    LedgerSchema::hash([$scope, $basis])
                )];
        });
    }

    private function proposal(
        EntityId $student,
        int $year,
        int $version,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] array $r,
        array $scope
    ): array {
        PellPaidRevisionRules::input($input);
        \Domain\Aid\ValueObject\SapRules::text($reason, 1000, multiline: true);
        if ($r['version'] !== $version || $version < 1 || $version >= 64) {
            throw new ConcurrentModificationException();
        }
        $basis = $this->capture($student, $year, $r);
        $this->proof->validate(
            $input['source_token'],
            'pell_paid_revision_context',
            'capture',
            new EntityId($r['id']),
            new EntityId($scope['actor_id']),
            new EntityId($input['context_id']),
            LedgerSchema::hash([$scope, $basis])
        );
        $prior = $r['definition']['paid_revision'];
        if ($prior !== null && self::sameCalculation($prior['basis']['calculations'], $basis['calculations'])) {
            throw new InvalidArgumentException(
                trans('Follow up the recorded revised calculation instead of recording it again.')
            );
        }
        $revision = ['id' => $operation->value, 'on' => $this->clock->now()->format('Y-m-d'),
            'effective_on' => $input['effective_on'], 'supersedes_id' => $prior['id'] ?? null,
            'reference' => $input['reference'],
            'qualifications' => array_intersect_key($input, array_flip(PellPaidRevisionRules::FLAGS)),
            'basis' => $basis,
            'preview' => PellPaidRevisionSources::preview(
                $r['definition'],
                $basis['calculations'],
                $basis['financial']['items']
            )];
        $d = array_replace($r['definition'], ['paid_revision' => $revision, 'paid_allocation' => null,
            'action_on' => $revision['on']]);
        \Domain\Aid\ValueObject\PellAwardRules::transition($r['definition'], $d, 'revise_paid');
        return ['id' => $r['id'], 'version' => $version, 'kind' => 'revise_paid', 'definition' => $d,
            'reason' => $reason, 'basis_hash' => LedgerSchema::hash([$scope, $basis]),
            'input_hash' => LedgerSchema::hash($input)];
    }

    public function review(
        EntityId $student,
        int $year,
        int $version,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason
    ): array {
        return $this->transactions->run(function () use ($student, $year, $version, $input, $reason): array {
            $scope = $this->scope($student);
            $r = $this->root($student, $year, $scope);
            $operation = EntityId::generate();
            $p = $this->proposal($student, $year, $version, $input, $reason, $operation, $r, $scope);
            $this->audit->record(
                new EntityId($scope['actor_id']),
                'pell_paid_revision.reviewed',
                new EntityId($r['id'])
            );
            $afterScope = $this->scope($student);
            if (
                $scope !== $afterScope || LedgerSchema::hash($p) !== LedgerSchema::hash($this->proposal(
                    $student,
                    $year,
                    $version,
                    $input,
                    $reason,
                    $operation,
                    $this->root($student, $year, $afterScope),
                    $afterScope
                ))
            ) {
                throw new ConcurrentModificationException();
            }
            return ['proposal' => ['id' => $r['id'], 'version' => $version, 'effective_on' => $input['effective_on'],
                'preview' => $p['definition']['paid_revision']['preview'], 'reason' => $reason,
                'reference' => $input['reference']],
                'operation_id' => $operation->value, 'review_token' => $this->proof->issue(
                    'pell_paid_revision',
                    'record',
                    new EntityId($r['id']),
                    new EntityId($scope['actor_id']),
                    $operation,
                    LedgerSchema::hash($p)
                )];
        });
    }

    public function confirm(
        EntityId $student,
        int $year,
        int $version,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token,
    ): array {
        return $this->confirming($student, $year, $version, $input, $reason, $operation, $token, false);
    }

    /** Reads back a confirmed operation by its id; records no new fact and throws when none was recorded. */
    public function confirmed(
        EntityId $student,
        int $year,
        int $version,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token,
    ): array {
        return $this->confirming($student, $year, $version, $input, $reason, $operation, $token, true);
    }

    private function confirming(
        EntityId $student,
        int $year,
        int $version,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token,
        bool $replay,
    ): array {
        return $this->transactions->run(function () use (
            $student,
            $year,
            $version,
            $input,
            $reason,
            $operation,
            $token,
            $replay,
        ): array {
            $scope = $this->scope($student);
            $r = $this->root($student, $year, $scope);
            foreach ($r['history'] as $h) {
                if ($h['operation_id'] !== $operation->value) {
                    continue;
                }
                if (
                    $h['kind'] !== 'revise_paid' || $h['version'] !== $version + 1 ||
                    $h['actor_id'] !== $scope['actor_id'] || $h['reason'] !== $reason ||
                    $h['input_hash'] !== LedgerSchema::hash($input)
                ) {
                    throw new AccessDeniedException();
                }
                $p = ['id' => $r['id'], 'version' => $version, 'kind' => 'revise_paid',
                    'definition' => $h['definition'],
                    'reason' => $reason, 'basis_hash' => $h['basis_hash'], 'input_hash' => $h['input_hash']];
                $this->proof->validate(
                    $token,
                    'pell_paid_revision',
                    'record',
                    new EntityId($r['id']),
                    new EntityId($scope['actor_id']),
                    $operation,
                    LedgerSchema::hash($p),
                    true
                );
                $this->verifyRecorded($student, $year, $r, $h['definition']['paid_revision']);
                $this->audit->record(
                    new EntityId($scope['actor_id']),
                    'pell_paid_revision.receipt_read',
                    new EntityId($r['id'])
                );
                $this->verifyRecorded(
                    $student,
                    $year,
                    $this->root($student, $year, $this->scope($student)),
                    $h['definition']['paid_revision']
                );
                if ($scope !== $this->scope($student)) {
                    throw new ConcurrentModificationException();
                }
                return ['id' => $r['id'], 'version' => $h['version'], 'event_id' => $h['event_id']];
            }
            if ($replay) {
                throw new RecordNotFoundException();
            }
            $p = $this->proposal($student, $year, $version, $input, $reason, $operation, $r, $scope);
            $this->proof->validate(
                $token,
                'pell_paid_revision',
                'record',
                new EntityId($r['id']),
                new EntityId($scope['actor_id']),
                $operation,
                LedgerSchema::hash($p)
            );
            $saved = $this->awards->record(
                new EntityId($r['id']),
                $p['definition'],
                'revise_paid',
                $version,
                $p['basis_hash'],
                $p['input_hash'],
                new EventContext(
                    new EntityId($scope['actor_id']),
                    $this->clock->now(),
                    $operation,
                    reason: $reason
                )
            );
            $this->audit->record(
                new EntityId($scope['actor_id']),
                'pell_paid_revision.recorded',
                new EntityId($r['id'])
            );
            $afterScope = $this->scope($student);
            $after = $this->root($student, $year, $afterScope);
            if (
                $scope !== $afterScope || $after['version'] !== $saved['version'] ||
                LedgerSchema::hash($after['definition']) !== LedgerSchema::hash($p['definition']) ||
                LedgerSchema::hash($p) !== LedgerSchema::hash($this->proposal(
                    $student,
                    $year,
                    $version,
                    $input,
                    $reason,
                    $operation,
                    $r,
                    $afterScope
                ))
            ) {
                throw new ConcurrentModificationException();
            }
            $this->proof->validate(
                $token,
                'pell_paid_revision',
                'record',
                new EntityId($r['id']),
                new EntityId($scope['actor_id']),
                $operation,
                LedgerSchema::hash($p)
            );
            return $saved;
        });
    }
}
