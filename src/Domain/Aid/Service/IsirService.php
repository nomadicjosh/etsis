<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Access\Repository\AccessRepository;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Aid\ValueObject\IsirSchema;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Person\ValueObject\InstitutionalId;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

final readonly class IsirService
{
    public const string TARGET = 'isir';
    public const string READ = 'sis:isir:read';
    public const string IMPORT = 'sis:isir:import';
    public const string REVIEW = 'sis:isir:review';

    public function __construct(
        private IsirLedger $ledger,
        private AdmissionsRepository $people,
        private StudentAccess $access,
        private AccessRepository $roles,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private ReviewProof $proof,
    ) {
    }

    public function forAccess(StudentAccess $access): self
    {
        return new self(
            $this->ledger,
            $this->people,
            $access,
            $this->roles,
            $this->transactions,
            $this->audit,
            $this->clock,
            $this->proof
        );
    }

    private function actor(?string $duty = null, ?EntityId $expected = null): EntityId
    {
        $actor = $this->access->authenticatedUserId();
        foreach (array_unique([self::READ, 'sis:student:read', ...($duty === null ? [] : [$duty])]) as $permission) {
            if (
                $this->access->requirePermission($permission)->value !== $actor->value ||
                !$this->roles->allows($actor->value, $permission)
            ) {
                throw new AccessDeniedException();
            }
        }
        if ($expected !== null && $expected->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return $actor;
    }

    /** Called only with an explicit, minimized server parser result inside the shared worker transaction. */
    public function receive(#[\SensitiveParameter] array $source): bool
    {
        IsirSchema::source($source);
        $actor = $this->actor(self::IMPORT);
        return $this->transactions->run(function () use ($source, $actor): bool {
            $this->roles->lock();
            $id = IsirSchema::id($source);
            $prior = $this->ledger->load($id);
            foreach ($prior['state']['transactions'] ?? [] as $old) {
                if ($old['number'] === $source['number'] || $old['transaction_uuid'] === $source['transaction_uuid']) {
                    $a = $old;
                    $b = $source;
                    unset($a['source_reference'], $b['source_reference']);
                    if (LedgerSchema::hash($a) !== LedgerSchema::hash($b)) {
                        throw new ConcurrentModificationException(
                            trans('The ISIR source conflicts with a retained transaction.'),
                        );
                    }
                    $this->actor(self::IMPORT, $actor);
                    return false;
                }
            }
            $saved = $this->ledger->record(
                $id,
                'received',
                $source,
                $prior,
                new EventContext(
                    $actor,
                    $this->clock->now(),
                    EntityId::generate(),
                    reason: 'Receive minimized ISIR transaction from the approved server inbox.',
                    sourceTransactionId: $source['transaction_uuid']
                )
            );
            $this->audit->record($actor, 'isir.received', $id);
            $this->actor(self::IMPORT, $actor);
            if ($this->ledger->load($id)['version'] !== $saved['version']) {
                throw new ConcurrentModificationException();
            }
            return true;
        });
    }

    public function page(?EntityId $after = null): array
    {
        $actor = $this->actor();
        return $this->transactions->run(function () use ($after, $actor): array {
            $deadline = microtime(true) + 3;
            $rows = $this->ledger->records->page($after);
            $items = [];
            foreach (array_slice($rows, 0, 20) as $row) {
                if (microtime(true) > $deadline) {
                    throw new \Domain\Shared\EventSourcing\HistoryReadLimitException();
                }
                $r = $this->ledger->load(new EntityId($row['id']));
                $latest = $r['state']['transactions'][$r['state']['latest']];
                $items[] = ['id' => $r['id'], 'version' => $r['version'], 'year' => $latest['year'],
                    'given_name' => $latest['given_name'], 'family_name' => $latest['family_name'],
                    'latest' => $r['state']['latest'], 'matched' => $r['state']['person'] !== null,
                    'disposition' => $r['state']['disposition']];
            }
            $this->audit->record($actor, 'isir.queue_read', $actor);
            $this->actor(expected: $actor);
            return ['items' => $items, 'next_after' => count($rows) > 20 ? $items[19]['id'] : null];
        });
    }

    public function show(EntityId $id): array
    {
        $actor = $this->actor();
        return $this->transactions->run(function () use ($id, $actor): array {
            $r = $this->ledger->load($id) ?? throw new \Domain\Shared\Exception\RecordNotFoundException();
            $this->audit->record($actor, 'isir.record_read', $id);
            $this->actor(expected: $actor);
            if ($this->ledger->load($id) !== $r) {
                throw new ConcurrentModificationException();
            }
            return $r;
        });
    }

    private function proposal(
        EntityId $id,
        int $version,
        string $action,
        string $choice,
        string $reason,
        bool $verified,
    ): array {
        IsirSchema::text($reason, 1000);
        $r = $this->ledger->load($id) ?? throw new \Domain\Shared\Exception\RecordNotFoundException();
        if ($r['version'] !== $version) {
            throw new ConcurrentModificationException(trans('The ISIR application changed. Review it again.'));
        }
        if ($action === 'matched') {
            if (!$verified) {
                throw new \InvalidArgumentException(
                    trans('Verify at least two independent identifiers before matching an ISIR.'),
                );
            }
            $person = $this->people->personByInstitutionalId(new InstitutionalId($choice));
            if ($person->ownerUserId === null) {
                throw new AccessDeniedException();
            }
            $data = ['person_id' => $person->id->value, 'identity_version' => $person->identityVersion,
                'identity_verified' => true,
                'institutional_id' => $person->institutionalId->value, 'given_name' => $person->givenName,
                'family_name' => $person->familyName];
        } elseif ($action === 'unmatched') {
            if ($choice !== 'remove' || $r['state']['person'] === null) {
                throw new \InvalidArgumentException();
            }
            $data = [];
        } elseif ($action === 'reviewed') {
            $latest = $r['state']['transactions'][$r['state']['latest']];
            if ($choice === 'reviewed' && ($r['state']['person'] === null || IsirSchema::flagged($latest))) {
                throw new \InvalidArgumentException(
                    trans('Match the person and resolve flagged ISIR transactions through follow-up.'),
                );
            }
            if (
                $r['state']['person'] !== null &&
                LedgerSchema::hash($this->personSnapshot($r['state']['person'])) !==
                    LedgerSchema::hash($r['state']['person'])
            ) {
                throw new ConcurrentModificationException(
                    trans('Verify the changed institutional person before reviewing this ISIR.'),
                );
            }
            $data = ['transaction_uuid' => $latest['transaction_uuid'], 'disposition' => $choice];
        } else {
            throw new \InvalidArgumentException();
        }
        IsirSchema::action($action, $data);
        return ['action' => $action, 'data' => $data, 'reason' => $reason, 'version' => $version,
            'source_hash' => LedgerSchema::hash($r['state'])];
    }

    public function review(
        EntityId $id,
        int $version,
        string $action,
        string $choice,
        string $reason,
        bool $verified,
    ): array {
        $actor = $this->actor(self::REVIEW);
        return $this->transactions->run(function () use (
            $id,
            $version,
            $action,
            $choice,
            $reason,
            $verified,
            $actor,
        ): array {
            $p = $this->proposal($id, $version, $action, $choice, $reason, $verified);
            $operation = EntityId::generate();
            $this->audit->record($actor, 'isir.decision_reviewed', $id);
            $this->actor(self::REVIEW, $actor);
            if ($p !== $this->proposal($id, $version, $action, $choice, $reason, $verified)) {
                throw new ConcurrentModificationException();
            }
            return ['proposal' => $p, 'operation_id' => $operation->value,
                'review_token' => $this->proof->issue(
                    'isir',
                    'decision',
                    $id,
                    $actor,
                    $operation,
                    LedgerSchema::hash($p),
                )];
        });
    }

    public function confirm(
        EntityId $id,
        int $version,
        string $action,
        string $choice,
        string $reason,
        EntityId $operation,
        string $token,
        bool $verified
    ): array {
        if ($action === 'matched' && !$verified) {
            throw new \InvalidArgumentException(
                trans('Verify at least two independent identifiers before matching an ISIR.'),
            );
        }
        $actor = $this->actor(self::REVIEW);
        return $this->transactions->run(function () use (
            $id,
            $version,
            $action,
            $choice,
            $reason,
            $operation,
            $token,
            $verified,
            $actor,
        ): array {
            $this->roles->lock();
            $r = $this->ledger->load($id) ?? throw new \Domain\Shared\Exception\RecordNotFoundException();
            foreach ($r['history'] as $old) {
                if ($old['operation_id'] !== $operation->value) {
                    continue;
                }
                $p = $this->proposalFromReceipt($r, $old, $version, $action, $choice, $reason, $actor);
                $this->proof->validate(
                    $token,
                    'isir',
                    'decision',
                    $id,
                    $actor,
                    $operation,
                    LedgerSchema::hash($p),
                    true,
                );
                return ['id' => $id->value, 'version' => $old['version'], 'event_id' => $old['event_id']];
            }
            $p = $this->proposal($id, $version, $action, $choice, $reason, $verified);
            if ($action === 'matched') {
                $this->people->lockPerson(new EntityId($p['data']['person_id']));
                if ($p !== $this->proposal($id, $version, $action, $choice, $reason, $verified)) {
                    throw new ConcurrentModificationException();
                }
            }
            $this->proof->validate($token, 'isir', 'decision', $id, $actor, $operation, LedgerSchema::hash($p));
            $saved = $this->ledger->record(
                $id,
                $action,
                $p['data'],
                $r,
                new EventContext($actor, $this->clock->now(), $operation, reason: $reason)
            );
            $this->audit->record($actor, 'isir.decision_recorded', $id);
            $this->actor(self::REVIEW, $actor);
            $this->proof->validate($token, 'isir', 'decision', $id, $actor, $operation, LedgerSchema::hash($p));
            if (
                $this->ledger->load($id)['version'] !== $saved['version'] ||
                ($action !== 'unmatched' && ($action === 'matched' || $r['state']['person'] !== null) &&
                    LedgerSchema::hash($this->personSnapshot(
                        $action === 'matched' ? $p['data'] : $r['state']['person'],
                    )) !== LedgerSchema::hash($action === 'matched' ? $p['data'] : $r['state']['person']))
            ) {
                throw new ConcurrentModificationException();
            }
            return $saved;
        });
    }

    private function personSnapshot(array $data): array
    {
        $person = $this->people->person(new EntityId($data['person_id']));
        if ($person->ownerUserId === null) {
            throw new AccessDeniedException();
        }
        return ['person_id' => $person->id->value, 'identity_version' => $person->identityVersion,
                'identity_verified' => true,
            'institutional_id' => $person->institutionalId->value, 'given_name' => $person->givenName,
            'family_name' => $person->familyName];
    }

    private function proposalFromReceipt(
        array $r,
        array $old,
        int $version,
        string $action,
        string $choice,
        string $reason,
        EntityId $actor
    ): array {
        $receiptChoice = match ($old['action']) {
            'matched' => $old['data']['institutional_id'],
            'reviewed' => $old['data']['disposition'],
            'unmatched' => 'remove',
            default => null,
        };
        if (
            $old['version'] !== $version + 1 || $old['action'] !== $action || $old['reason'] !== $reason ||
            $old['actor_id'] !== $actor->value || $receiptChoice !== $choice
        ) {
            throw new AccessDeniedException();
        }
        // The exact prior state hash is retained in the encrypted review grant; reconstruct its original basis.
        $prior = $this->ledger->stateBefore($r['history'], $version);
        return ['action' => $action, 'data' => $old['data'], 'reason' => $reason, 'version' => $version,
            'source_hash' => LedgerSchema::hash($prior)];
    }
}
