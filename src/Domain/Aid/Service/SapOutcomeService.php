<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Access\Repository\AccessRepository;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Aid\ValueObject\SapOutcomeRules;
use Domain\Aid\ValueObject\SapAppealRules;
use Domain\Aid\ValueObject\SapRules;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\StudentRecordRepository;
use Domain\Student\Service\StudentProgramStatusLedger;

use function Codefy\Framework\Helpers\trans;

final readonly class SapOutcomeService
{
    public const string DECIDE = 'sis:aid:sap:decide';
    public const string NOTIFY = 'sis:aid:sap:notify';
    public const string APPEAL = 'sis:aid:sap:appeal';
    public function __construct(
        private SapOutcomeLedger $ledger,
        private SapAssessmentLedger $assessments,
        private SapAssessmentService $assessmentService,
        private AdmissionsRepository $people,
        private StudentRecordRepository $students,
        private StudentProgramStatusLedger $programs,
        private StudentAccess $access,
        private AccessRepository $roles,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private ReviewProof $proof,
    ) {
    }

    private function actor(string $mode, ?string $kind = null, ?EntityId $expected = null): EntityId
    {
        $actor = $this->access->authenticatedUserId();
        if ($mode === 'staff') {
            $extra = $kind === null ? [] : [match ($kind) {
                'decision', 'void', 'plan_reviewed' => self::DECIDE,
                'appeal_decided', 'appeal_voided' => self::APPEAL, 'delivery', 'delivery_voided' => self::NOTIFY,
                default => throw new AccessDeniedException(),
            }];
            foreach ([SapAssessmentService::READ, 'sis:student:read', ...$extra] as $p) {
                if (
                    $this->access->requirePermission($p)->value !== $actor->value ||
                     !$this->roles->allows(
                         $actor->value,
                         $p
                     )
                ) {
                    throw new AccessDeniedException();
                }
            }
        } elseif (
            $mode !== 'owner' || ($kind !== null && !in_array(
                $kind,
                ['acknowledgment',
                ...SapAppealRules::OWNER_TYPES],
                true
            ))
        ) {
            throw new AccessDeniedException();
        }
        if ($expected !== null && $actor->value !== $expected->value) {
            throw new AccessDeniedException();
        }
        return $actor;
    }

    private function scope(EntityId $student, string $mode, EntityId $actor): array
    {
        $s = $this->people->student($student);
        $p = $this->people->person($s->personId);
        if ($p->ownerUserId === null || ($mode === 'owner' && $p->ownerUserId->value !== $actor->value)) {
            throw new AccessDeniedException();
        }
        return ['student_id' => $student->value, 'person_id' => $p->id->value,
            'owner_id' => $p->ownerUserId->value, 'identity' => [$p->identityVersion,
                 $p->institutionalId->value, $p->givenName,
                 $p->familyName]];
    }

    private function routing(array $r, EntityId $student, string $mode, EntityId $actor): array
    {
        $d = $r['state']['decision'];
        $scope = $this->scope($student, $mode, $actor);
        $a = $this->students->assignment(new EntityId($d['pursuit_id']));
        $v = $this->programs->verify($a, new HistoryReadBudget());
        if (
            $d['student_id'] !== $student->value || $d['person_id'] !== $scope['person_id'] ||
            $a->studentId->value !== $student->value ||
            $a->programId->value !== $d['assessment']['definition']['program']['id']
        ) {
            throw new AccessDeniedException();
        }
        return [$scope, $a->status, $v];
    }

    private function sources(
        ?EntityId $id,
        EntityId $student,
        array $input,
        EntityId $actor,
        EntityId $op,
        string $mode,
        bool $completion = false
    ): array {
        $kind = $input['kind'] ?? null;
        $scope = $this->scope($student, $mode, $actor);
        if (in_array($kind, SapAppealRules::TYPES, true)) {
            return $this->appealSources($id, $student, $input, $actor, $op, $mode);
        }
        if ($kind === 'decision') {
            LedgerSchema::keys($input, ['kind', 'assessment_id',
                 'period_id', 'warning', 'prior_status',
                 'prior_reference', 'periods_reviewed', 'occurred_on']);
            if (!is_bool($input['warning'])) {
                throw new \InvalidArgumentException();
            }
            $s = $this->assessmentService->show(new EntityId($input['assessment_id']));
            $d = $s['definition'];
            if (!$this->assessmentService->recordedSourcesCurrent($d)) {
                throw new ConcurrentModificationException(trans(
                    'The recorded SAP evidence changed. Review the cohort and coursework before deciding an outcome.'
                ));
            }
            if (
                $d['kind'] !== 'student' || $d['student_id'] !== $student->value ||
                     $d['person_id'] !== $scope['person_id'] ||

                !isset($d['policy']['definition']['outcomes'])
            ) {
                throw new \InvalidArgumentException(trans(
                    'Publish outcome settings and record an applicable current SAP assessment ' .
                    'first.'
                ));
            }
            $target = SapOutcomeLedger::studentId(new EntityId($d['pursuit_id']));
            if ($id !== null && $id->value !== $target->value) {
                throw new AccessDeniedException();
            }
            $old = $this->ledger->load($target);
            $a = $this->students->assignment(new EntityId($d['pursuit_id']));
            $version = $this->programs->verify($a, new HistoryReadBudget());
            $last = $old['state']['decision'] ?? null;
            $same = $last !== null && $last['assessment']['definition']['term']['id'] === $d['term']['id'];
            if ($last === null || ($same && $last['baseline']['decision_version'] === null)) {
                $baseline = ['status' => $input['prior_status'],
                     'reference' => $input['prior_reference'],
                     'decision_version' => null];
            } else {
                if ($input['prior_status'] !== null || $input['prior_reference'] !== null) {
                    throw new \InvalidArgumentException();
                }
                $baseline = $same ? $last['baseline'] : ['status' => $last['outcome'],
                     'reference' => null, 'decision_version' => $old['state']['decision_version']];
            }
            $period = $completion ? $d['term'] : $this->assessments->records->term(new EntityId($input['period_id']));
            if ($same && !$old['state']['voided'] && !$completion) {
                if ($input['period_id'] !== $last['period']['id']) {
                    throw new \InvalidArgumentException();
                }
                $period = $last['period'];
            }
            $h = $s['history'][count($s['history']) - 1];
            $action = ['kind' => 'decision', 'student_id' => $student->value, 'person_id' => $scope['person_id'],
                'pursuit_id' => $d['pursuit_id'], 'assessment' => ['id' => $s['id'],
                     'version' => $s['version'], 'event_id' => $h['event_id'],
                     'definition' => $d],
                'period' => $period, 'baseline' => $baseline,
                     'outcome' => SapOutcomeRules::outcome(
                         $d,
                         $baseline,
                         $input['warning']
                     ),
                'notice_id' => $op->value, 'decided_on' => $input['occurred_on'],
                     'periods_reviewed' => $input['periods_reviewed']];
            return [$target, $action, LedgerSchema::hash([$scope, $a->status, $version, $s['id'], $s['version'], $d,
                $completion ? $d['term'] : $this->assessments->records->term(new EntityId($input['period_id']))])];
        }
        if ($id === null) {
            throw new RecordNotFoundException();
        }
        $r = $this->ledger->load($id) ?? throw new RecordNotFoundException();
        $routing = $this->routing($r, $student, $mode, $actor);
        $extra = match ($kind) {
            'delivery' => ['channel', 'reference', 'matches_notice',
                 'occurred_on'], 'delivery_voided' => ['receipt_version',
                 'occurred_on'], 'void' => ['occurred_on'],

            'acknowledgment' => [], default => throw new \InvalidArgumentException(),
        };
        LedgerSchema::keys($input, ['kind', 'notice_id', ...$extra]);
        $action = $input;
        if ($kind === 'acknowledgment') {
            $action['owner_id'] = $actor->value;
            $action['occurred_on'] = $this->clock->now()->format('Y-m-d');
        }
        return [$id, $action, LedgerSchema::hash([$routing, $r['state']['decision']])];
    }

    private function appealSources(
        ?EntityId $id,
        EntityId $student,
        array $input,
        EntityId $actor,
        EntityId $op,
        string $mode
    ): array {
        if ($id === null) {
            throw new RecordNotFoundException();
        }
        $r = $this->authorized($id, $mode, $actor);
        $routing = $this->routing($r, $student, $mode, $actor);
        $kind = $input['kind'];
        $a = $r['state']['appeal'] ?? null;
        if (
            !in_array($kind, ['appeal_withdrawn', 'appeal_voided'], true) &&
            !($kind === 'plan_agreed' && ($input['accept'] ?? null) === false) && !$r['source_current']
        ) {
            throw new ConcurrentModificationException(trans(
                'The SAP assessment changed. Resolve the stale appeal association before ' .
                'continuing.'
            ));
        }
        if ($kind === 'plan_reviewed') {
            LedgerSchema::keys($input, ['kind', 'appeal_id', 'plan_version', 'assessment_id', 'period_id', 'complete',
                'conditions_met', 'reference', 'message', 'occurred_on', 'periods_reviewed']);
            if (!is_bool($input['complete'])) {
                throw new \InvalidArgumentException();
            }
            $draft = ['kind' => 'decision',
                'assessment_id' => $input['assessment_id'],
                'period_id' => $input['period_id'],
                'warning' => false, 'prior_status' => null, 'prior_reference' => null,
                'periods_reviewed' => $input['periods_reviewed'], 'occurred_on' => $input['occurred_on']];
            [$target,
                $decision,
                $basis] = $this->sources(
                    $id,
                    $student,
                    $draft,
                    $actor,
                    $op,
                    'staff',
                    $input['complete']
                );
            $plan = $r['state']['plan'] ?? throw new \InvalidArgumentException();
            $d = array_intersect_key($input, array_flip(['kind', 'appeal_id', 'plan_version', 'complete',
                'conditions_met', 'reference', 'message', 'occurred_on']));
            $d['decision'] = $decision;
            return [$target, $d, LedgerSchema::hash([$routing, $basis, SapAppealRules::planReference($plan)])];
        }
        $fields = match ($kind) {
            'appeal_submitted' => ['notice_id', 'purpose', 'why_failed', 'what_changed'],
            'appeal_withdrawn' => ['appeal_id', 'notice_id'],
            'plan_agreed' => ['appeal_id', 'notice_id', 'accept'],
            'appeal_decided' => ['appeal_id',
                'occurred_on',
                'approved',
                'recovery',
                'feasible',
                'reference',
                'message',
                'plan'],
            'appeal_voided' => ['appeal_id', 'occurred_on', 'message'],
        };
        LedgerSchema::keys($input, ['kind', ...$fields]);
        $d = $input;
        if (in_array($kind, SapAppealRules::OWNER_TYPES, true)) {
            $d['owner_id'] = $actor->value;
            $d['occurred_on'] = $this->clock->now()->format('Y-m-d');
        }
        if ($kind === 'appeal_submitted') {
            $d['appeal_id'] = $op->value;
        } else {
            $d['result_notice_id'] = $op->value;
        }
        $basis = [$routing, $r['state']['decision']['assessment'], $r['state']['decision']['period']];
        if ($kind === 'appeal_submitted') {
            $basis[] = $input['purpose'] === 'plan_change'
            ? SapAppealRules::planReference($r['state']['plan'] ?? []) : null;
        } else {
            $basis[] = $a['request'] ?? null;
            $basis[] = $a['previous_plan'] ?? null;
            if ($kind !== 'appeal_decided') {
                $basis[] = $a['offer'] ?? null;
            }
            if ($kind === 'appeal_voided') {
                // A corrected agreement can restore the previous plan. Pin its genuine
                // request/offer/agreement, which remain unchanged after that correction.
                $target = [];
                foreach ($r['history'] as $h) {
                    $fact = $h['definition'];
                    if (
                        ($fact['appeal_id'] ?? null) === $input['appeal_id'] &&
                        in_array($fact['kind'], ['appeal_submitted', 'appeal_decided', 'plan_agreed'], true)
                    ) {
                        $target[] = $fact;
                    }
                }
                $basis[] = $target;
            }
        }
        return [$id, $d, LedgerSchema::hash($basis)];
    }

    private function proposal(
        ?EntityId $id,
        int $version,
        EntityId $student,
        array $input,
        string $reason,
        EntityId $op,
        string $mode
    ): array {
        SapRules::text($reason, 1000, multiline: true);
        $actor = $this->actor($mode, $input['kind'] ?? '');
        [$target, $d, $basis] = $this->sources($id, $student, $input, $actor, $op, $mode);
        if (($d['decided_on'] ?? $d['occurred_on']) > $this->clock->now()->format('Y-m-d')) {
            throw new \InvalidArgumentException(trans('Record only an actual SAP decision or notice date.'));
        }
        $old = $this->ledger->load($target);
        if (($old['version'] ?? 0) !== $version || $version >= 128) {
            throw new ConcurrentModificationException();
        }
        SapOutcomeRules::apply($old['state'] ?? null, $d, $version + 1);
        return ['id' => $target->value, 'version' => $version, 'definition' => $d, 'reason' => $reason,
            'basis_hash' => $basis, 'input_hash' => LedgerSchema::hash($input)];
    }

    public function review(
        ?EntityId $id,
        int $version,
        EntityId $student,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        string $mode = 'staff'
    ): array {
        $actor = $this->actor($mode, $input['kind'] ?? '');
        return $this->transactions->run(function () use (
            $id,
            $version,
            $student,
            $input,
            $reason,
            $mode,
            $actor
): array {
            $op = EntityId::generate();
            $p = $this->proposal($id, $version, $student, $input, $reason, $op, $mode);
            $target = new EntityId($p['id']);
            $this->audit->record($actor, 'sap_outcome.reviewed', $target);
            $this->actor($mode, $input['kind'], $actor);
            if (
                LedgerSchema::hash($p) !== LedgerSchema::hash($this->proposal(
                    $id,
                    $version,
                    $student,
                    $input,
                    $reason,
                    $op,
                    $mode
                ))
            ) {
                throw new ConcurrentModificationException();
            }
            $token = $this->proof->issue('sap_outcome', $input['kind'], $target, $actor, $op, LedgerSchema::hash($p));
            return ['proposal' => $mode === 'staff' ? $p : ['id' => $p['id'],
                 'version' => $version, 'definition' => $p['definition']],

                'operation_id' => $op->value, 'review_token' => $token];
        });
    }

    public function confirm(
        EntityId $id,
        int $version,
        EntityId $student,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $op,
        #[\SensitiveParameter] string $token,
        string $mode = 'staff',
        bool $readOnly = false,
    ): array {
        return $this->confirming($id, $version, $student, $input, $reason, $op, $token, $mode, $readOnly, false);
    }

    /**
     * The receipt of an accepted outcome action, read under the confirmation's own checks without recording
     * anything, not even the receipt-read audit entry.
     *
     * @throws RecordNotFoundException when no action was accepted under the operation.
     */
    public function confirmed(
        EntityId $id,
        int $version,
        EntityId $student,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $op,
        #[\SensitiveParameter] string $token,
        string $mode = 'staff',
    ): array {
        return $this->confirming($id, $version, $student, $input, $reason, $op, $token, $mode, false, true);
    }

    private function confirming(
        EntityId $id,
        int $version,
        EntityId $student,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $op,
        #[\SensitiveParameter] string $token,
        string $mode,
        bool $readOnly,
        bool $replay,
    ): array {
        $actor = $this->actor($mode, $input['kind'] ?? '');
        return $this->transactions->run(function () use (
            $id,
            $version,
            $student,
            $input,
            $reason,
            $op,
            $token,
            $mode,
            $actor,
            $readOnly,
            $replay,
): array {
            $this->roles->lock();
            $scope = $this->scope($student, $mode, $actor);
            $this->people->lockPerson(new EntityId($scope['person_id']));
            $this->students->lock($student);
            $current = $this->ledger->load($id);
            if ($current !== null) {
                $this->routing($current, $student, $mode, $actor);
            }
            foreach ($current['history'] ?? [] as $h) {
                if ($h['operation_id'] !== $op->value) {
                    continue;
                }
                if (
                    $h['actor_id'] !== $actor->value || $h['version'] !== $version + 1 || $h['reason'] !== $reason ||
                    $h['input_hash'] !== LedgerSchema::hash($input)
                ) {
                    throw new AccessDeniedException();
                }
                $p = ['id' => $id->value, 'version' => $version, 'definition' => $h['definition'], 'reason' => $reason,
                    'basis_hash' => $h['basis_hash'], 'input_hash' => $h['input_hash']];
                $this->proof->validate(
                    $token,
                    'sap_outcome',
                    $input['kind'],
                    $id,
                    $actor,
                    $op,
                    LedgerSchema::hash($p),
                    true
                );
                if ($readOnly) {
                    $this->audit->record($actor, 'sap_outcome.receipt_read', $id);
                    $this->actor($mode, $input['kind'], $actor);
                    if ($this->scope($student, $mode, $actor) !== $scope) {
                        throw new AccessDeniedException();
                    }
                    if ($this->ledger->load($id) !== $current) {
                        throw new ConcurrentModificationException();
                    }
                }
                $this->ledger->verifyOperation($op);
                return ['id' => $id->value, 'version' => $h['version'], 'event_id' => $h['event_id'],
                    'operation_id' => $op->value];
            }
            if ($replay) {
                throw new RecordNotFoundException();
            }
            if ($readOnly) {
                throw new ConcurrentModificationException('The saved SAP action could not be verified.');
            }
            if (in_array($input['kind'], ['decision', 'plan_reviewed'], true) && $input['period_id'] !== null) {
                $this->assessments->records->lockTerm(new EntityId($input['period_id']));
            }
            $p = $this->proposal($id, $version, $student, $input, $reason, $op, $mode);
            $this->proof->validate($token, 'sap_outcome', $input['kind'], $id, $actor, $op, LedgerSchema::hash($p));
            $saved = $this->ledger->record(
                $id,
                $p['definition'],
                $version,
                $p['basis_hash'],
                $p['input_hash'],
                new EventContext($actor, $this->clock->now(), $op, reason: $reason)
            );
            $this->audit->record($actor, 'sap_outcome.recorded', $id);
            $this->actor($mode, $input['kind'], $actor);
            $this->proof->validate($token, 'sap_outcome', $input['kind'], $id, $actor, $op, LedgerSchema::hash($p));
            [$target, $d, $basis] = $this->sources($id, $student, $input, $actor, $op, $mode);
            if (
                $target->value !== $id->value || $basis !== $p['basis_hash'] ||
                     LedgerSchema::hash($d) !== LedgerSchema::hash($p['definition']) ||

                $this->ledger->load($id)['version'] !== $saved['version']
            ) {
                throw new ConcurrentModificationException();
            }
            $this->ledger->verifyOperation($op);
            return $saved + ['operation_id' => $op->value];
        });
    }

    private function authorized(EntityId $id, string $mode, EntityId $actor, ?HistoryReadBudget $budget = null): array
    {
        $budget ??= new HistoryReadBudget(maximumEvents: 5120, maximumBytes: 4194304, maximumMilliseconds: 3000);
        $r = $this->ledger->load($id, $budget) ?? throw new RecordNotFoundException();
        $d = $r['state']['decision'];
        $this->routing($r, new EntityId($d['student_id']), $mode, $actor);
        return $this->verifiedAssessmentSources($r, $budget);
    }

    /** Internal source reader. The calling workflow owns authorization and response minimization. */
    public function eligibilitySource(
        EntityId $id,
        HistoryReadBudget $budget,
        ?int $version = null
    ): ?array {
        $r = $this->ledger->load($id, $budget);
        if ($r === null) {
            return null;
        }
        $latest = $r['version'];
        if ($version !== null) {
            if ($version < 1 || $version > $latest) {
                throw new CorruptHistoryException();
            }
            $r['history'] = array_slice($r['history'], 0, $version);
            $state = null;
            foreach ($r['history'] as $item) {
                $state = SapOutcomeRules::apply($state, $item['definition'], $item['version']);
            }
            $r['state'] = $state;
            $r['version'] = $version;
        }
        $r = $this->verifiedAssessmentSources($r, $budget);
        $s = $r['state'];
        $d = $s['decision'];
        $last = $r['history'][count($r['history']) - 1];
        return [
            'id' => $id->value, 'version' => $r['version'], 'event_id' => $last['event_id'],
            'student_id' => $d['student_id'], 'pursuit_id' => $d['pursuit_id'],
            'outcome' => $s['voided'] ? 'voided' : $d['outcome'],
            'period' => array_intersect_key($d['period'], array_flip(['starts_on', 'ends_on'])),
            'current' => $r['version'] === $latest && $r['source_current'],
            'notice_pending' => SapOutcomeRules::pending($s),
            'plan_required' => $d['outcome'] === 'plan' || ($d['outcome'] === 'probation' &&
                ($s['appeal']['review']['recovery'] ?? null) !== 'one_period'),
            'plan_active' => SapAppealRules::active($s['plan'] ?? null),
            'assessment' => array_intersect_key($d['assessment'], array_flip(['id', 'version', 'event_id'])),
        ];
    }

    private function verifiedAssessmentSources(array $r, HistoryReadBudget $budget): array
    {
        $d = $r['state']['decision'];
        $sources = [];
        $policies = [];
        foreach ($r['history'] as $h) {
            $definition = $h['definition'];
            if ($definition['kind'] === 'plan_reviewed') {
                $definition = $definition['decision'];
            }
            if ($definition['kind'] !== 'decision') {
                continue;
            }
            $ref = $definition['assessment'];
            $s = $sources[$ref['id']] ??= $this->assessments->load(new EntityId($ref['id']), $budget);
            $v = $s['history'][$ref['version'] - 1] ?? throw new CorruptHistoryException();
            if (
                $v['event_id'] !== $ref['event_id'] ||
                LedgerSchema::hash($v['definition']) !== LedgerSchema::hash($ref['definition'])
            ) {
                throw new CorruptHistoryException();
            }
            $p = $ref['definition']['policy'];
            $policy = $policies[$p['id']] ??= $this->assessments->load(new EntityId($p['id']), $budget);
            $pub = $policy['history'][$p['version'] - 1] ?? throw new CorruptHistoryException();
            if (
                $pub['event_id'] !== $p['event_id'] ||
                LedgerSchema::hash($pub['definition']) !== LedgerSchema::hash($p['definition'])
            ) {
                throw new CorruptHistoryException();
            }
        }
        $source = $sources[$d['assessment']['id']];
        $r['source_current'] = $source['version'] === $d['assessment']['version'] &&
        !$source['definition']['voided'] &&
        $this->assessmentService->recordedSourcesCurrent($source['definition'], $budget);
        return $r;
    }

    private function output(array $r, string $mode, EntityId $actor): array
    {
        $s = $r['state'];
        $d = $s['decision'];
        $source = $d['assessment']['definition'];
        $summary = [
            'outcome' => $s['voided'] ? 'voided' : $d['outcome'],
            'program' => $source['program'],
            'assessment_period' => $source['term'],
            'period' => $d['period'],
            'decided_on' => $d['decided_on'],
            'instructions' => $s['notice_message'] ??
                $source['policy']['definition']['outcomes']['student_instructions'],
            'notice_id' => $d['notice_id'],
            'source_current' => $r['source_current'],
            'notice_pending' => SapOutcomeRules::pending($s),
            'acknowledged' => isset($s['acknowledgments'][$actor->value]),
            'period_elapsed' => $d['period']['ends_on'] < $this->clock->now()->format('Y-m-d'),
        ];
        $private = $mode === 'owner' || $this->roles->allows($actor->value, self::APPEAL);
        $summary += \Domain\Aid\ValueObject\SapAppealPresentation::summary($s, $private);
        if ($mode === 'staff') {
            $r = \Domain\Aid\ValueObject\SapAppealPresentation::staff($r, $private);
            return $r + ['summary' => $summary, 'today' => $this->clock->now()->format('Y-m-d'),
                'can_review_appeals' => $private,
                'can_record_outcomes' => $this->roles->allows($actor->value, self::DECIDE)];
        }
        $history = array_map(static function (array $h): array {
            $a = $h['definition'];
            if (in_array($a['kind'], SapAppealRules::TYPES, true)) {
                return ['version' => $h['version'], 'recorded_at' => $h['recorded_at']] +
                    \Domain\Aid\ValueObject\SapAppealPresentation::action($a);
            }
            $item = [
                'version' => $h['version'],
                'recorded_at' => $h['recorded_at'],
                'kind' => $a['kind'],
                'occurred_on' => $a['decided_on'] ?? $a['occurred_on'],
            ];
            if ($a['kind'] === 'decision') {
                $source = $a['assessment']['definition'];
                $item += [
                    'outcome' => $a['outcome'],
                    'period' => $a['period'],
                    'instructions' => $source['policy']['definition']['outcomes']['student_instructions'],
                ];
            } elseif ($a['kind'] === 'delivery') {
                $item['channel'] = $a['channel'];
            } elseif ($a['kind'] === 'delivery_voided') {
                $item['receipt_version'] = $a['receipt_version'];
            }
            return $item;
        }, $r['history']);
        return ['id' => $r['id'], 'student_id' => $d['student_id'], 'version' => $r['version'],
            'summary' => $summary, 'history' => $history];
    }

    public function show(EntityId $id, string $mode = 'staff'): array
    {
        $actor = $this->actor($mode);
        return $this->transactions->run(function () use ($id, $mode, $actor): array {
            $r = $this->authorized($id, $mode, $actor);
            $this->audit->record($actor, 'sap_outcome.read', $id);
            $this->actor($mode, expected: $actor);
            if ($r !== $this->authorized($id, $mode, $actor)) {
                throw new ConcurrentModificationException();
            }
            return $this->output($r, $mode, $actor);
        });
    }

    public function index(EntityId $student, ?EntityId $after = null, string $mode = 'staff'): array
    {
        $actor = $this->actor($mode);
        return $this->transactions->run(function () use ($student, $after, $mode, $actor): array {
            $scope = $this->scope($student, $mode, $actor);
            $rows = $this->ledger->records->page($student, $after);
            $budget = new HistoryReadBudget(maximumEvents: 8000, maximumBytes: 4194304, maximumMilliseconds: 3000);
            $items = [];
            foreach ($rows as $row) {
                $r = $this->authorized(new EntityId($row['id']), $mode, $actor, $budget);
                if ($r['state']['decision']['student_id'] !== $student->value) {
                    throw new CorruptHistoryException();
                }
                $items[] = $this->output($r, $mode, $actor);
            }
            $this->audit->record($actor, 'sap_outcome.list_read', $student);
            $this->actor($mode, expected: $actor);
            if (
                $rows !== $this->ledger->records->page(
                    $student,
                    $after
                ) || $scope !== $this->scope(
                    $student,
                    $mode,
                    $actor
                )
            ) {
                throw new ConcurrentModificationException();
            }
            foreach ($items as $item) {
                if (
                    $item !== $this->output($this->authorized(
                        new EntityId($item['id']),
                        $mode,
                        $actor,
                        $budget
                    ), $mode, $actor)
                ) {
                    throw new ConcurrentModificationException();
                }
            }
            return ['items' => array_slice($items, 0, 20), 'next_after' => count($rows) > 20 ? $rows[19]['id'] : null,
                'today' => $this->clock->now()->format('Y-m-d'),
                'student_id' => $student->value, 'after' => $after?->value,
                ...($mode === 'staff' ? [
                    'can_record_outcomes' => $this->roles->allows($actor->value, self::DECIDE),
                ] : [])];
        });
    }
}
