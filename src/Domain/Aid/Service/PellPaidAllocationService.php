<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Aid\ValueObject\PellAwardRules;
use Domain\Aid\ValueObject\PellPaidAllocationRules;
use Domain\Aid\ValueObject\PellPaidRevisionRules;
use Domain\Aid\ValueObject\SapRules;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Service\Clock;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;

/** Approves an actual revised allocation while financial disposition and federal clearance remain separate. */
final readonly class PellPaidAllocationService
{
    public function __construct(
        private PellPaidRevisionService $sources,
        private PellAwardLedger $awards,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private ReviewProof $proof
    ) {
    }

    public function context(EntityId $student, int $year): array
    {
        return $this->transactions->run(function () use ($student, $year): array {
            $c = $this->sources->paidAllocationSources($student, $year);
            $r = $c['root'];
            $d = $r['definition'];
            $this->audit->record(
                new EntityId($c['scope']['actor_id']),
                'pell_paid_allocation.context_read',
                new EntityId($r['id'])
            );
            if (LedgerSchema::hash($c) !== LedgerSchema::hash($this->sources->paidAllocationSources($student, $year))) {
                throw new ConcurrentModificationException();
            }
            $context = EntityId::generate();
            return ['id' => $r['id'], 'student_id' => $student->value, 'year' => $year, 'version' => $r['version'],
                'reviewed_on' => $this->clock->now()->format('Y-m-d'),
                'revision' => PellPaidRevisionRules::publicView($d['paid_revision']),
                'current_allocation' => PellPaidAllocationRules::publicView($d['paid_allocation']),
                'preview' => PellPaidRevisionSources::preview(
                    $d,
                    $c['basis']['calculations'],
                    $c['basis']['financial']['items']
                ),
                'context_id' => $context->value, 'source_token' => $this->proof->issue(
                    'pell_paid_allocation_context',
                    'capture',
                    new EntityId($r['id']),
                    new EntityId($c['scope']['actor_id']),
                    $context,
                    LedgerSchema::hash([$c['scope'], $c['basis']])
                )];
        });
    }

    private function proposal(
        #[\SensitiveParameter] array $c,
        int $version,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation
    ): array {
        PellPaidAllocationRules::input($input);
        SapRules::text($reason, 1000, multiline: true);
        $r = $c['source_root'];
        if ($r['version'] !== $version || $version < 1 || $version >= 64) {
            throw new ConcurrentModificationException();
        }
        $this->proof->validate(
            $input['source_token'],
            'pell_paid_allocation_context',
            'capture',
            new EntityId($r['id']),
            new EntityId($c['scope']['actor_id']),
            new EntityId($input['context_id']),
            LedgerSchema::hash([$c['scope'], $c['basis']])
        );
        $choice = PellPaidAllocationRules::choice($input);
        $rules = PellPaidAllocationRules::catalog($r['definition']['year']);
        $a = ['id' => $operation->value, 'on' => $this->clock->now()->format('Y-m-d'),
            'supersedes_id' => $r['definition']['paid_allocation']['id'] ?? null,
            'choice' => $choice, 'basis' => $c['basis'], 'rules' => $rules,
            'preview' => PellPaidAllocationRules::calculate(
                $choice,
                $r['definition']['paid_revision'],
                $c['basis'],
                $rules,
                $this->clock->now()->format('Y-m-d')
            )];
        $d = array_replace($r['definition'], ['paid_allocation' => $a, 'action_on' => $a['on']]);
        PellAwardRules::transition($r['definition'], $d, 'allocate_paid');
        return ['id' => $r['id'], 'version' => $version, 'kind' => 'allocate_paid', 'definition' => $d,
            'reason' => $reason, 'basis_hash' => LedgerSchema::hash([$c['scope'], $c['basis']]),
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
            $c = $this->sources->paidAllocationSources($student, $year);
            $operation = EntityId::generate();
            $p = $this->proposal($c, $version, $input, $reason, $operation);
            $actor = new EntityId($c['scope']['actor_id']);
            $id = new EntityId($p['id']);
            $this->audit->record($actor, 'pell_paid_allocation.reviewed', $id);
            if (
                LedgerSchema::hash($p) !== LedgerSchema::hash($this->proposal(
                    $this->sources->paidAllocationSources($student, $year),
                    $version,
                    $input,
                    $reason,
                    $operation
                ))
            ) {
                throw new ConcurrentModificationException();
            }
            return ['proposal' => ['id' => $p['id'], 'version' => $version, 'reason' => $reason,
                'choice' => $p['definition']['paid_allocation']['choice'],
                'preview' => PellPaidAllocationRules::publicPreview($p['definition']['paid_allocation']['preview'])],
                'operation_id' => $operation->value, 'review_token' => $this->proof->issue(
                    'pell_paid_allocation',
                    'allocate',
                    $id,
                    $actor,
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
            // Receipt lookup must not depend on the latest calculation still being current.
            $initial = $this->sources->paidAllocationReceiptRoot($student, $year);
            $root = $initial['root'];
            if ($root !== null) {
                foreach ($root['history'] as $h) {
                    if ($h['operation_id'] !== $operation->value) {
                        continue;
                    }
                    if (
                        $h['kind'] !== 'allocate_paid' || $h['version'] !== $version + 1 ||
                        $h['reason'] !== $reason || $h['input_hash'] !== LedgerSchema::hash($input)
                    ) {
                        throw new AccessDeniedException();
                    }
                    $a = $h['definition']['paid_allocation'];
                    $scope = $this->sources->verifyPaidAllocationSources($student, $year, $a);
                    if ($h['actor_id'] !== $scope['actor_id']) {
                        throw new AccessDeniedException();
                    }
                    $p = ['id' => $root['id'], 'version' => $version, 'kind' => 'allocate_paid',
                        'definition' => $h['definition'], 'reason' => $reason, 'basis_hash' => $h['basis_hash'],
                        'input_hash' => $h['input_hash']];
                    $this->proof->validate(
                        $token,
                        'pell_paid_allocation',
                        'allocate',
                        new EntityId($root['id']),
                        new EntityId($scope['actor_id']),
                        $operation,
                        LedgerSchema::hash($p),
                        true
                    );
                    $this->audit->record(
                        new EntityId($scope['actor_id']),
                        'pell_paid_allocation.receipt_read',
                        new EntityId($root['id'])
                    );
                    if ($scope !== $this->sources->verifyPaidAllocationSources($student, $year, $a)) {
                        throw new ConcurrentModificationException();
                    }
                    return ['id' => $root['id'], 'version' => $h['version'], 'event_id' => $h['event_id']];
                }
            }
            if ($replay) {
                throw new RecordNotFoundException();
            }
            $c = $this->sources->paidAllocationSources($student, $year);
            $p = $this->proposal($c, $version, $input, $reason, $operation);
            $actor = new EntityId($c['scope']['actor_id']);
            $id = new EntityId($p['id']);
            $this->proof->validate(
                $token,
                'pell_paid_allocation',
                'allocate',
                $id,
                $actor,
                $operation,
                LedgerSchema::hash($p)
            );
            $saved = $this->awards->record(
                $id,
                $p['definition'],
                'allocate_paid',
                $version,
                $p['basis_hash'],
                $p['input_hash'],
                new EventContext($actor, $this->clock->now(), $operation, reason: $reason)
            );
            $this->audit->record($actor, 'pell_paid_allocation.recorded', $id);
            $after = $this->sources->paidAllocationSources($student, $year, $version);
            if (
                $after['root']['version'] !== $saved['version'] ||
                LedgerSchema::hash($after['root']['definition']) !== LedgerSchema::hash($p['definition']) ||
                LedgerSchema::hash($p) !== LedgerSchema::hash($this->proposal(
                    $after,
                    $version,
                    $input,
                    $reason,
                    $operation
                ))
            ) {
                throw new ConcurrentModificationException();
            }
            $this->proof->validate(
                $token,
                'pell_paid_allocation',
                'allocate',
                $id,
                $actor,
                $operation,
                LedgerSchema::hash($p)
            );
            return $saved;
        });
    }
}
