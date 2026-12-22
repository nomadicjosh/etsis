<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Aid\ValueObject\IsirSchema;
use Domain\Aid\ValueObject\IsirVerification;
use Domain\Aid\ValueObject\IsirExclusion;
use Domain\Aid\ValueObject\IsirResolution;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Service\Clock;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

final readonly class IsirCaseService
{
    public function __construct(
        private IsirLedger $ledger,
        private AdmissionsRepository $people,
        private IsirAuthority $authority,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private ReviewProof $proof,
        private IsirCoordination $coordination,
    ) {
    }
    private function duty(string $action): string
    {
        if (in_array($action, IsirResolution::ACTIONS, true)) {
            return IsirAuthority::RESOLVE;
        }
        if (!in_array($action, [...IsirVerification::ACTIONS, ...IsirExclusion::ACTIONS], true)) {
            throw new \InvalidArgumentException();
        }
        return $action === 'verification_report' ? IsirAuthority::REPORT : IsirAuthority::VERIFY;
    }

    private function auditName(string $action, string $phase): string
    {
        return (in_array($action, IsirResolution::ACTIONS, true) ? 'isir.resolution_' : 'isir.verification_') . $phase;
    }

    private function proofKind(string $action): string
    {
        return in_array($action, IsirResolution::ACTIONS, true) ? 'isir.casework' : 'isir.verification';
    }

    private function apply(array $state, string $action, array $data): array
    {
        if (in_array($action, IsirExclusion::ACTIONS, true)) {
            return IsirExclusion::apply($state, $action, $data);
        }
        if (in_array($action, IsirVerification::ACTIONS, true) && isset($state['resolution'])) {
            $state['resolution']['current_clearance'] = null;
        }
        return in_array($action, IsirResolution::ACTIONS, true)
        ? IsirResolution::apply($state, $action, $data) : IsirVerification::apply($state, $action, $data);
    }

    private function resolution(array $state, string $action, array $input, EntityId $operation): array
    {
        $fields = match ($action) {
            'conflict_opened' => ['acted_on', 'reference', 'title',
                ...(array_key_exists('affected_years', $input) ? ['affected_years'] : [])],
            'conflict_decided' => ['acted_on', 'reference', 'issue_id', 'decision',
                ...(array_key_exists('review_year', $input) ? ['review_year'] : [])],
            'conflict_year_added' => ['acted_on', 'reference', 'issue_id', 'review_year'],
            'source_clearance' => ['acted_on', 'reference', 'c_resolved'],
        };
        LedgerSchema::keys($input, $fields);
        if (in_array($action, ['conflict_decided', 'conflict_year_added'], true)) {
            $issue = $state['resolution']['issues'][$input['issue_id']] ?? throw new RecordNotFoundException();
            return array_intersect_key($issue, array_flip(['person_id', 'transaction_uuid', 'year'])) + $input;
        }
        $data = IsirResolution::scope($state) + $input;
        if ($action === 'conflict_opened') {
            return $data + ['issue_id' => $operation->value];
        }
        return $data + ['clearance_id' => $operation->value,
            'rule_source' => IsirResolution::rule($data['year']), 'basis_hash' => IsirResolution::basis($state)];
    }
    private function exclusion(array $state, string $action, array $input, EntityId $operation): array
    {
        LedgerSchema::keys($input, $action === 'verification_excluded'
            ? ['ground', 'acted_on', 'reference', 'facts', 'external_transaction']
            : ['exclusion_id', 'acted_on', 'reference']);
        if ($action === 'exclusion_voided') {
            $old = $state['exclusions']['items'][$input['exclusion_id']] ?? throw new RecordNotFoundException();
            return array_intersect_key($old, array_flip(['person_id', 'transaction_uuid', 'group', 'year'])) + $input;
        }
        $rule = IsirExclusion::catalog()[$input['ground']] ?? throw new \InvalidArgumentException();
        return IsirVerification::scope($state) + $input + [
            'exclusion_id' => $operation->value, 'scope' => $rule['scope'],
            'year' => $state['transactions'][$state['latest']]['year'],
            'rules' => IsirExclusion::rules($state['transactions'][$state['latest']]['year']),
        ];
    }

    private function person(string $id): array
    {
        $p = $this->people->person(new EntityId($id));
        if ($p->ownerUserId === null) {
            throw new AccessDeniedException();
        }
        return ['person_id' => $p->id->value, 'identity_version' => $p->identityVersion, 'identity_verified' => true,
            'institutional_id' => $p->institutionalId->value, 'given_name' => $p->givenName,
            'family_name' => $p->familyName];
    }
    public function show(EntityId $id): array
    {
        $actor = $this->authority->actor();
        return $this->transactions->run(function () use ($id, $actor): array {
            $budget = IsirCoordination::budget();
            $r = $this->ledger->load($id, $budget) ?? throw new RecordNotFoundException();
            $summary = IsirVerification::summary($r['state']);
            $resolution = $this->currentSummary($r['state'], $id, $budget);
            $this->audit->record($actor, 'isir.casework_read', $id);
            $this->authority->actor(expected: $actor);
            if (
                $r !== $this->ledger->load($id, $budget) ||
                LedgerSchema::hash($resolution) !== LedgerSchema::hash($this->currentSummary($r['state'], $id, $budget))
            ) {
                throw new ConcurrentModificationException();
            }
            return $r + ['summary' => $summary, 'resolution_summary' => $resolution,
                'exclusion_catalog' => IsirExclusion::catalog(),
                'today' => $this->clock->now()->format('Y-m-d')];
        });
    }

    public function receipt(EntityId $id, EntityId $operation): ?array
    {
        $actor = $this->authority->actor();
        return $this->transactions->run(function () use ($id, $operation, $actor): ?array {
            $record = $this->ledger->load($id) ?? throw new RecordNotFoundException();
            $decision = null;
            $duty = null;
            foreach ($record['history'] as $item) {
                if ($item['operation_id'] !== $operation->value) {
                    continue;
                }
                if ($item['actor_id'] !== $actor->value || $item['action'] === 'received') {
                    throw new RecordNotFoundException();
                }
                $decision = $item;
                $duty = in_array($item['action'], ['matched', 'unmatched', 'reviewed'], true)
                    ? IsirService::REVIEW : $this->duty($item['action']);
                $this->authority->actor($duty, $actor);
                break;
            }
            $this->audit->record($actor, 'isir.decision_receipt_read', $id);
            $this->authority->actor($duty, $actor);
            if ($this->ledger->load($id) !== $record) {
                throw new ConcurrentModificationException();
            }
            if ($decision === null) {
                return null;
            }
            $this->ledger->verifyOperation($operation);
            return ['application_id' => $id->value, 'operation_id' => $operation->value,
                'action' => $decision['action'], 'version' => $decision['version'],
                'current_version' => $record['version'], 'recorded_at' => $decision['recorded_at']];
        });
    }

    private function currentSummary(
        array $state,
        EntityId $id,
        ?\Domain\Shared\EventSourcing\HistoryReadBudget $budget = null
    ): array {
        return $state['person'] === null ? IsirResolution::summary($state) : $this->coordination->summary(
            $state,
            $this->coordination->collect(new EntityId($state['person']['person_id']), $id, $budget)
        );
    }

    private function proposal(array $r, string $action, array $input, string $reason, EntityId $operation): array
    {
        IsirSchema::text($reason, 1000);
        $s = $r['state'];
        $v = $s['verification'] ?? ['requests' => [], 'results' => [], 'reports' => []];
        $source = $s['transactions'][$s['latest']];
        if (in_array($action, IsirResolution::ACTIONS, true)) {
            $data = $this->resolution($s, $action, $input, $operation);
            if ($action === 'source_clearance') {
                $all = $this->coordination->collect(new EntityId($data['person_id']), new EntityId($r['id']));
                $this->coordination->assertClear($all);
                if ($data['acted_on'] < $all['review_not_before']) {
                    throw new \InvalidArgumentException(
                        trans('Review source completion on or after the related source and case decision dates.'),
                    );
                }
                $data['coordination'] = $all['snapshot'];
            }
        } elseif (in_array($action, IsirExclusion::ACTIONS, true)) {
            $data = $this->exclusion($s, $action, $input, $operation);
        } else {
            $fields = match ($action) {
                'verification_request' => ['request_id', 'requested_on', 'reference', 'identity_requested'],
                'verification_void' => ['request_id', 'voided_on'],
                'verification_result' => ['reviewed_on', 'reference', 'financial_complete', 'identity_code',
                    'aware_on', 'existing_evidence'],
                'verification_report' => ['result_id', 'reported_on', 'reference'],
            };
            LedgerSchema::keys($input, $fields);
            if ($action === 'verification_request') {
                $old = $input['request_id'] === null ? null :
                ($v['requests'][$input['request_id']] ?? throw new RecordNotFoundException());
                $scope = $old === null ? IsirVerification::scope($s) : array_intersect_key(
                    $old,
                    array_flip(['person_id', 'transaction_uuid', 'group'])
                );
                $data = $scope + ['request_id' => $old['request_id'] ?? $operation->value,
                    'requested_on' => $input['requested_on'], 'reference' => $input['reference'],
                    'identity_requested' => $input['identity_requested'],
                    'rules' => $old['rules'] ?? IsirVerification::rules($source['year'])];
            } elseif ($action === 'verification_void') {
                $data = $input;
            } elseif ($action === 'verification_result') {
                $data = IsirVerification::scope($s) + $input + ['result_id' => $operation->value,
                    'rules' => IsirVerification::rules($source['year'])];
                if (($exclusion = IsirExclusion::current($s)) !== null) {
                    $data['exclusion_id'] = $exclusion['exclusion_id'];
                }
            } else {
                $result = $v['results'][$input['result_id']] ?? throw new RecordNotFoundException();
                $reporting = IsirVerification::reporting($v, $result['person_id']);
                $data = $input + ['person_id' => $result['person_id'], 'code' => $result['identity_code'],
                    'due_on' => $reporting['due_on'] ?? $reporting['latest_report']['due_on'] ?? null];
            }
        }
        $data['input_hash'] = LedgerSchema::hash($input);
        if ($action !== 'verification_void') {
            $person = $this->person($data['person_id']);
            if (
                (in_array(
                    $action,
                    ['conflict_opened', 'source_clearance', 'verification_result', 'verification_excluded'],
                    true
                ) ||
                    ($action === 'verification_request' && $input['request_id'] === null)) &&
                LedgerSchema::hash($person) !== LedgerSchema::hash($s['person'])
            ) {
                throw new ConcurrentModificationException(
                    trans('Verify the changed institutional person before recording casework.'),
                );
            }
            $data['person_basis'] = LedgerSchema::hash($person);
        }
        foreach (['requested_on', 'voided_on', 'reviewed_on', 'reported_on', 'aware_on', 'acted_on'] as $key) {
            if (isset($data[$key])) {
                IsirVerification::date($data[$key]);
                if ($data[$key] > $this->clock->now()->format('Y-m-d')) {
                    throw new \InvalidArgumentException(
                        trans('Record actual case actions; future dates are not accepted.'),
                    );
                }
            }
        }
        $this->apply($s, $action, $data);
        return ['action' => $action, 'data' => $data, 'reason' => $reason, 'version' => $r['version'],
            'source_hash' => LedgerSchema::hash($s)];
    }

    public function review(
        EntityId $id,
        int $version,
        string $action,
        array $input,
        string $reason,
        bool $confirmed
    ): array {
        $actor = $this->authority->actor($this->duty($action));
        if (!$confirmed) {
            throw new \InvalidArgumentException(
                trans('Confirm that this records an actual case action in the approved system.'),
            );
        }
        return $this->transactions->run(function () use ($id, $version, $action, $input, $reason, $actor): array {
            $r = $this->ledger->load($id) ?? throw new RecordNotFoundException();
            if ($r['version'] !== $version) {
                throw new ConcurrentModificationException();
            }
            $operation = EntityId::generate();
            $p = $this->proposal($r, $action, $input, $reason, $operation);
            $this->audit->record($actor, $this->auditName($action, 'reviewed'), $id);
            $this->authority->actor($this->duty($action), $actor);
            $current = $this->ledger->load($id) ?? throw new RecordNotFoundException();
            if (
                LedgerSchema::hash($p) !== LedgerSchema::hash($this->proposal(
                    $current,
                    $action,
                    $input,
                    $reason,
                    $operation
                ))
            ) {
                throw new ConcurrentModificationException();
            }
            return ['proposal' => $p, 'operation_id' => $operation->value,
                'summary' => IsirVerification::summary($this->apply($r['state'], $action, $p['data'])),
                'resolution_summary' => $this->currentSummary($this->apply($r['state'], $action, $p['data']), $id),
                'review_token' => $this->proof->issue(
                    $this->proofKind($action),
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
        string $action,
        array $input,
        string $reason,
        bool $confirmed,
        EntityId $operation,
        string $token
    ): array {
        return $this->confirming($id, $version, $action, $input, $reason, $confirmed, $operation, $token, false);
    }

    /**
     * The receipt of an accepted case action, read under the confirmation's own checks without recording anything.
     *
     * @throws RecordNotFoundException when no action was accepted under the operation.
     */
    public function confirmed(
        EntityId $id,
        int $version,
        string $action,
        array $input,
        string $reason,
        bool $confirmed,
        EntityId $operation,
        string $token
    ): array {
        return $this->confirming($id, $version, $action, $input, $reason, $confirmed, $operation, $token, true);
    }

    private function confirming(
        EntityId $id,
        int $version,
        string $action,
        array $input,
        string $reason,
        bool $confirmed,
        EntityId $operation,
        string $token,
        bool $replay,
    ): array {
        $actor = $this->authority->actor($this->duty($action));
        if (!$confirmed) {
            throw new \InvalidArgumentException();
        }
        return $this->transactions->run(function () use (
            $id,
            $version,
            $action,
            $input,
            $reason,
            $actor,
            $operation,
            $token,
            $replay,
): array {
            $this->authority->lock();
            $r = $this->ledger->load($id) ?? throw new RecordNotFoundException();
            foreach ($r['history'] as $old) {
                if ($old['operation_id'] !== $operation->value) {
                    continue;
                }
                if (
                    $old['version'] !== $version + 1 || $old['actor_id'] !== $actor->value ||
                    $old['action'] !== $action || $old['reason'] !== $reason ||
                    ($old['data']['input_hash'] ?? null) !== LedgerSchema::hash($input)
                ) {
                    throw new AccessDeniedException();
                }
                $p = ['action' => $action, 'data' => $old['data'], 'reason' => $reason, 'version' => $version,
                    'source_hash' => LedgerSchema::hash($this->ledger->stateBefore($r['history'], $version))];
                $this->proof->validate(
                    $token,
                    $this->proofKind($action),
                    $action,
                    $id,
                    $actor,
                    $operation,
                    LedgerSchema::hash($p),
                    true
                );
                $this->authority->actor($this->duty($action), $actor);
                $this->ledger->verifyOperation($operation);
                return ['id' => $id->value, 'version' => $old['version'], 'event_id' => $old['event_id']];
            }
            if ($replay) {
                throw new RecordNotFoundException();
            }
            if ($r['version'] !== $version) {
                throw new ConcurrentModificationException();
            }
            $p = $this->proposal($r, $action, $input, $reason, $operation);
            if ($action !== 'verification_void') {
                $this->people->lockPerson(new EntityId($p['data']['person_id']));
                if (
                    LedgerSchema::hash($p) !== LedgerSchema::hash($this->proposal(
                        $r,
                        $action,
                        $input,
                        $reason,
                        $operation
                    ))
                ) {
                    throw new ConcurrentModificationException();
                }
            }
            $this->proof->validate(
                $token,
                $this->proofKind($action),
                $action,
                $id,
                $actor,
                $operation,
                LedgerSchema::hash($p)
            );
            $saved = $this->ledger->record(
                $id,
                $action,
                $p['data'],
                $r,
                new EventContext($actor, $this->clock->now(), $operation, reason: $reason)
            );
            $this->audit->record($actor, $this->auditName($action, 'recorded'), $id);
            $this->authority->actor($this->duty($action), $actor);
            $this->proof->validate(
                $token,
                $this->proofKind($action),
                $action,
                $id,
                $actor,
                $operation,
                LedgerSchema::hash($p)
            );
            if (
                isset($p['data']['coordination']) && LedgerSchema::hash($p['data']['coordination']) !==
                LedgerSchema::hash($this->coordination->collect(new EntityId($p['data']['person_id']), $id)['snapshot'])
            ) {
                throw new ConcurrentModificationException();
            }
            if (
                $this->ledger->load($id)['version'] !== $saved['version'] ||
                ($action !== 'verification_void' && $p['data']['person_basis'] !==
                    LedgerSchema::hash($this->person($p['data']['person_id'])))
            ) {
                throw new ConcurrentModificationException();
            }
            $this->ledger->verifyOperation($operation);
            return $saved;
        });
    }
}
