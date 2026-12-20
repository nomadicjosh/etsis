<?php

declare(strict_types=1);

namespace Domain\Payments\Service;

use Domain\Access\Repository\AccessRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\Service\LedgerControl;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Payments\ValueObject\StatementCloseRules;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** Reviewed whole-inventory accounting observation. No provider request or financial posting. */
final readonly class StatementCertificationService
{
    public function __construct(
        private StatementCertificationLedger $ledger,
        private ProcessorStatementStore $statements,
        private StatementAccountingSources $sources,
        private StudentAccess $access,
        private AccessRepository $roles,
        private UnitOfWork $transactions,
        private LedgerControl $control,
        private AuditTrail $audit,
        private Clock $clock,
        private ReviewProof $proof,
    ) {
    }

    private function actor(?EntityId $expected = null, bool $import = false): EntityId
    {
        $actor = $this->access->authenticatedUserId();
        foreach (
            [SettlementService::MANAGE, 'sis:finance:read', 'sis:finance:ledger',
            ...$import ? ['sis:import:manage'] : []] as $duty
        ) {
            if (
                $this->access->requirePermission($duty)->value !== $actor->value ||
                !$this->roles->allows($actor->value, $duty)
            ) {
                throw new AccessDeniedException();
            }
        }
        if ($expected !== null && $expected->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return $actor;
    }

    private function definition(
        EntityId $id,
        ?EntityId $statement,
        ?int $statementVersion,
        string $action,
        EntityId $actor
    ): array {
        if ($action === 'reopen') {
            if ($statement !== null || $statementVersion !== null) {
                throw new \InvalidArgumentException();
            }
            $r = $this->ledger->load($id) ?? throw new \InvalidArgumentException();
            return ['action' => 'reopen', 'payout' => $r['definition']['payout'], 'snapshot' => null];
        }
        if ($action !== 'certify' || $statement === null || $statementVersion === null) {
            throw new \InvalidArgumentException();
        }
        $p = $this->statements->load($statement, $actor);
        if (
            $p['version'] !== $statementVersion || $p['phase'] !== 'complete' || $p['checked'] !== count($p['rows']) ||
            $p['net_minor'] !== $p['payout']['amount_minor'] ||
            StatementCloseRules::id($p['payout'])->value !== $id->value
        ) {
            throw new ConcurrentModificationException(trans('Use the completed current statement inventory.'));
        }
        $budget = StatementAccountingSources::budget();
        $rows = [];
        $bank = $this->sources->capture(
            ['transaction_id' => $p['payout']['transaction_id']],
            $p['payout'],
            true,
            $budget
        );
        foreach ($p['rows'] as $row) {
            $rows[] = ['row' => $row, 'settlement' => $this->sources->capture($row, $p['payout'], false, $budget)];
        }
        $d = ['action' => 'certify', 'payout' => $p['payout'], 'snapshot' => [
            'statement_id' => $statement->value, 'statement_version' => $statementVersion,
            'checked_on' => $this->clock->now()->format('Y-m-d'), 'rows' => $rows, 'bank' => $bank,
        ]];
        StatementCloseRules::definition($d);
        return $d;
    }

    private function proposal(
        EntityId $id,
        int $version,
        ?EntityId $statement,
        ?int $statementVersion,
        string $action,
        string $reason,
        bool $attested,
        EntityId $actor
    ): array {
        StatementCloseRules::reason($reason);
        if (!$attested) {
            throw new \InvalidArgumentException(trans('Confirm the complete accounting review before continuing.'));
        }
        $old = $this->ledger->load($id);
        if (
            ($old['version'] ?? 0) !== $version || $version >= 64 ||
            ($old === null && $action !== 'certify') || ($old['definition']['action'] ?? null) === $action
        ) {
            throw new ConcurrentModificationException();
        }
        $d = $this->definition($id, $statement, $statementVersion, $action, $actor);
        if ($old !== null && LedgerSchema::hash($d['payout']) !== LedgerSchema::hash($old['definition']['payout'])) {
            throw new ConcurrentModificationException();
        }
        return ['definition' => $d, 'input_hash' => LedgerSchema::hash([
            $id->value, $version, $statement?->value, $statementVersion, $action, $reason, $attested,
        ])];
    }

    public function review(
        EntityId $id,
        int $version,
        ?EntityId $statement,
        ?int $statementVersion,
        string $action,
        #[\SensitiveParameter] string $reason,
        bool $attested
    ): array {
        $actor = $this->actor(import: $action === 'certify');
        return $this->transactions->run(function () use (
            $id,
            $version,
            $statement,
            $statementVersion,
            $action,
            $reason,
            $attested,
            $actor
): array {
            $p = $this->proposal($id, $version, $statement, $statementVersion, $action, $reason, $attested, $actor);
            $this->audit->record($actor, 'processor_statement.certification_reviewed', $id);
            $this->actor($actor, $action === 'certify');
            if (
                LedgerSchema::hash($p) !== LedgerSchema::hash($this->proposal(
                    $id,
                    $version,
                    $statement,
                    $statementVersion,
                    $action,
                    $reason,
                    $attested,
                    $actor
                ))
            ) {
                throw new ConcurrentModificationException();
            }
            $operation = EntityId::generate();
            return ['proposal' => $this->summary($p['definition']), 'operation_id' => $operation->value,
                'review_token' => $this->proof->issue(
                    'statement_close',
                    $action,
                    $id,
                    $actor,
                    $operation,
                    LedgerSchema::hash($p)
                )];
        });
    }

    public function confirm(
        EntityId $id,
        int $version,
        ?EntityId $statement,
        ?int $statementVersion,
        string $action,
        #[\SensitiveParameter] string $reason,
        bool $attested,
        EntityId $operation,
        #[\SensitiveParameter] string $token
    ): array {
        $actor = $this->actor(import: $action === 'certify');
        return $this->transactions->run(function () use (
            $id,
            $version,
            $statement,
            $statementVersion,
            $action,
            $reason,
            $attested,
            $operation,
            $token,
            $actor
): array {
            $this->roles->lock();
            $this->control->records->lock();
            $accepted = $this->accepted(
                $id,
                $version,
                $statement,
                $statementVersion,
                $action,
                $reason,
                $attested,
                $operation,
                $token,
                $actor
            );
            if ($accepted !== null) {
                return $accepted;
            }
            $p = $this->proposal($id, $version, $statement, $statementVersion, $action, $reason, $attested, $actor);
            $this->proof->validate($token, 'statement_close', $action, $id, $actor, $operation, LedgerSchema::hash($p));
            $saved = $this->ledger->record(
                $id,
                $p['definition'],
                $version,
                $p['input_hash'],
                new EventContext(
                    actor: $actor,
                    effectiveAt: $this->clock->now(),
                    correlation: $operation,
                    reason: $reason
                )
            );
            $this->audit->record(
                $actor,
                'processor_statement.' . ($action === 'certify' ? 'certified' : 'reopened'),
                $id
            );
            $this->actor($actor, $action === 'certify');
            $this->proof->validate($token, 'statement_close', $action, $id, $actor, $operation, LedgerSchema::hash($p));
            if (
                $this->ledger->load($id)['version'] !== $saved['version'] ||
                ($action === 'certify' && LedgerSchema::hash($p['definition']) !== LedgerSchema::hash(
                    $this->definition($id, $statement, $statementVersion, $action, $actor)
                ))
            ) {
                throw new ConcurrentModificationException();
            }
            return $saved;
        });
    }

    /**
     * The certification a confirmed review recorded, read back for the staff member who confirmed it.
     * It takes the confirm's locks and replay checks and records nothing.
     */
    public function confirmed(
        EntityId $id,
        int $version,
        ?EntityId $statement,
        ?int $statementVersion,
        string $action,
        #[\SensitiveParameter] string $reason,
        bool $attested,
        EntityId $operation,
        #[\SensitiveParameter] string $token
    ): array {
        $actor = $this->actor(import: $action === 'certify');
        return $this->transactions->run(function () use (
            $id,
            $version,
            $statement,
            $statementVersion,
            $action,
            $reason,
            $attested,
            $operation,
            $token,
            $actor
): array {
            $this->roles->lock();
            $this->control->records->lock();
            return $this->accepted(
                $id,
                $version,
                $statement,
                $statementVersion,
                $action,
                $reason,
                $attested,
                $operation,
                $token,
                $actor
            ) ?? throw new RecordNotFoundException(trans('No statement certification matches this review.'));
        });
    }

    /** The original result when this operation already recorded the reviewed certification. */
    private function accepted(
        EntityId $id,
        int $version,
        ?EntityId $statement,
        ?int $statementVersion,
        string $action,
        #[\SensitiveParameter] string $reason,
        bool $attested,
        EntityId $operation,
        #[\SensitiveParameter] string $token,
        EntityId $actor
    ): ?array {
        $old = $this->ledger->load($id);
        foreach ($old['history'] ?? [] as $h) {
            if ($h['operation_id'] !== $operation->value) {
                continue;
            }
            $input = LedgerSchema::hash([$id->value, $version, $statement?->value, $statementVersion,
                $action, $reason, $attested]);
            if (
                $h['actor_id'] !== $actor->value || $h['version'] !== $version + 1 ||
                $h['reason'] !== $reason || $h['input_hash'] !== $input
            ) {
                throw new AccessDeniedException();
            }
            $p = ['definition' => $h['definition'], 'input_hash' => $input];
            $this->proof->validate(
                $token,
                'statement_close',
                $action,
                $id,
                $actor,
                $operation,
                LedgerSchema::hash($p),
                true
            );
            return ['id' => $id->value, 'version' => $h['version']];
        }
        return null;
    }

    private function summary(array $d): array
    {
        return ['action' => $d['action'], 'payout' => $d['payout'],
            'checked_on' => $d['snapshot']['checked_on'] ?? null, 'row_count' => count($d['snapshot']['rows'] ?? [])];
    }

    public function show(EntityId $id, int $offset = 0, ?int $revision = null): array
    {
        $actor = $this->actor();
        if (
            $offset < 0 || $offset > 5000 || $offset % 20 !== 0 ||
            ($revision !== null && ($revision < 1 || $revision > 64))
        ) {
            throw new \InvalidArgumentException();
        }
        return $this->transactions->run(function () use ($id, $actor, $offset, $revision): array {
            $r = $this->ledger->load($id);
            $selected = $revision === null ? ($r['history'][count($r['history'] ?? []) - 1] ?? null) :
                ($r['history'][$revision - 1] ?? throw new \InvalidArgumentException());
            $d = $selected['definition'] ?? null;
            $current = $d !== null && $this->sources->current($d, StatementAccountingSources::budget());
            $this->audit->record($actor, 'processor_statement.certification_read', $id);
            $this->actor($actor);
            if (
                $r !== $this->ledger->load($id) || ($r !== null && $current !==
                $this->sources->current($d, StatementAccountingSources::budget()))
            ) {
                throw new ConcurrentModificationException();
            }
            $history = array_map(fn(array $h): array => ['version' => $h['version'], 'reason' => $h['reason'],
                'recorded_at' => $h['recorded_at']] + $this->summary($h['definition']), $r['history'] ?? []);
            return ['id' => $id->value, 'version' => $r['version'] ?? 0, 'current' => $d === null ? null :
                $this->summary($r['definition']),
                'selected' => $d === null ? null : $this->summary($d),
                'selected_version' => $selected['version'] ?? null,
                'is_latest' => $revision === null || $revision === ($r['version'] ?? 0),
                'source_current' => $current, 'history' => $history,
                'bank_id' => $d['snapshot']['bank']['id'] ?? null,
                'items' => array_map(
                    static fn(array $e): array => ['row' => $e['row'],
                    'settlement_id' => $e['settlement']['id'],
                    'settlement_version' => $e['settlement']['version']],
                    array_slice($d['snapshot']['rows'] ?? [], $offset, 20)
                ),
                'next_offset' => count($d['snapshot']['rows'] ?? []) > $offset + 20 ? $offset + 20 : null];
        });
    }
}
