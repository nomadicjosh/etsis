<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Access\Repository\AccessRepository;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Aid\ValueObject\SapRules;
use Domain\Aid\ValueObject\SapPolicyRules;
use Domain\Aid\ValueObject\SapApplicabilityRules;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\EventContext;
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

/** A documented assessment of institutional standards. No federal eligibility or award authorization. */
final readonly class SapAssessmentService
{
    public const string READ = 'sis:aid:sap:read';
    public const string MANAGE = 'sis:aid:sap:manage';
    public const string EVALUATE = 'sis:aid:sap:evaluate';

    public function __construct(
        private SapAssessmentLedger $ledger,
        private AdmissionsRepository $people,
        private StudentRecordRepository $students,
        private StudentProgramStatusLedger $programs,
        private StudentAccess $access,
        private AccessRepository $roles,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private ReviewProof $proof,
        private SapCourseworkService $coursework,
        private SapPolicySelector $selector,
    ) {
    }
    private function actor(string $mode, ?string $duty = null, ?EntityId $expected = null): EntityId
    {
        $actor = $this->access->authenticatedUserId();
        if ($mode === 'staff') {
            foreach (array_unique([self::READ, 'sis:student:read', ...($duty === null ? [] : [$duty])]) as $p) {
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
        } elseif ($mode !== 'owner' || $duty !== null) {
            throw new AccessDeniedException();
        }
        if ($expected !== null && $expected->value !== $actor->value) {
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
    private function sources(
        ?EntityId $id,
        ?EntityId $student,
        #[\SensitiveParameter] array $input,
        EntityId $actor
    ): array {
        if ($student === null) {
            if (($input['record_kind'] ?? null) === 'schedule') {
                return $this->scheduleSources($input);
            }
            LedgerSchema::keys($input, ['program_id', ...SapRules::POLICY,
                 ...(array_key_exists('outcomes', $input) ? ['outcomes'] : []),
                 ...(array_key_exists('coursework', $input) ? ['coursework'] : []),
                 ...(array_key_exists('academic_years', $input) ? ['academic_years'] : []),
                 ...(array_key_exists('progression', $input) ? ['progression'] : [])]);
            $program = $this->students->program(new EntityId($input['program_id']));
            $old = $id === null ? null : $this->ledger->load($id);
            $d = ['kind' => 'policy', 'program' => $old['definition']['program'] ?? $program] +
            array_intersect_key($input, array_flip([...SapRules::POLICY, 'outcomes', 'progression', 'academic_years']));
            if (isset($input['coursework'])) {
                $d['coursework'] = $this->coursework->publish(
                    new EntityId($program['id']),
                    $input['coursework'],
                    SapCourseworkService::budget()
                );
            }
            if ($d['program']['id'] !== $program['id']) {
                throw new ConcurrentModificationException();
            }
            return [$d, LedgerSchema::hash($program)];
        }
        LedgerSchema::keys($input, ['pursuit_id', 'term_id',
             'policy_id', 'policy_version', 'voided', ...SapRules::MEASURES,
             ...(array_key_exists('academic_year_review', $input) ? ['academic_year_review'] : []),
             ...(array_key_exists('coursework_hash', $input) ? ['coursework_hash', 'source_qualified'] : []),
             ...(array_key_exists('selection_mode', $input) ? ['selection_mode', 'selection_hash'] : []),
             ...(array_key_exists('load_id', $input) ? ['load_id'] : [])]);
        $scope = $this->scope($student, 'staff', $actor);
        $a = $this->students->assignment(new EntityId($input['pursuit_id']));
        if ($a->studentId->value !== $student->value) {
            throw new AccessDeniedException();
        }
        $version = $this->programs->verify($a, new HistoryReadBudget());
        $target = SapAssessmentLedger::studentId($a->id, new EntityId($input['term_id']));
        $old = $this->ledger->load($target);
        if ($old !== null && $old['definition']['kind'] !== 'student') {
            throw new ConcurrentModificationException();
        }
        $term = $old['definition']['term'] ?? $this->ledger->records->term(new EntityId($input['term_id']));
        $automatic = ($input['selection_mode'] ?? null) === 'automatic';
        $load = isset($input['load_id']) ? new EntityId($input['load_id']) : null;
        if (array_key_exists('load_id', $input) && !$automatic) {
            throw new \InvalidArgumentException();
        }
        if ($load !== null) {
            $this->actor('staff', 'sis:load:determine', $actor);
        }
        $match = $automatic ? $this->selector->match($a, $term, $load) : null;
        if (
            $automatic && ($match['selection_hash'] !== $input['selection_hash'] ||
            $match['policy']['id'] !== $input['policy_id'] ||
            $match['policy']['version'] !== $input['policy_version'])
        ) {
            throw new ConcurrentModificationException(trans(
                'The applicable SAP policy changed. Match and review it again.'
            ));
        }
        $p = $this->ledger->load(new EntityId($input['policy_id'])) ?? throw new RecordNotFoundException();
        $publication = $p['history'][$input['policy_version'] - 1] ?? throw new RecordNotFoundException();
        $policy = $publication['definition'];
        $retained = $old !== null && $old['definition']['policy']['id'] === $p['id'] &&
        $old['definition']['policy']['version'] === $input['policy_version'];
        if (
            $policy['kind'] !== 'policy' || $policy['program']['id'] !== $a->programId->value ||
            (!$retained && (!$p['definition']['active'] || (!$automatic && $input['policy_version'] !== $p['version'])))
        ) {
            throw new \InvalidArgumentException(trans(
                'Choose a current available policy for this pursuit, or retain its ' .
                'original policy when correcting.'
            ));
        }
        $m = array_intersect_key($input, array_flip(SapRules::MEASURES));
        if (array_key_exists('academic_year_review', $input)) {
            $m['academic_year_review'] = $input['academic_year_review'];
        }
        if (!is_string($m['evaluated_on']) || $m['evaluated_on'] > $this->clock->now()->format('Y-m-d')) {
            throw new \InvalidArgumentException(trans('A SAP evaluation cannot have a future review date.'));
        }
        $d = ['kind' => 'student', 'name' => $policy['name'], 'program' => $policy['program'],
            'student_id' => $student->value, 'person_id' => $scope['person_id'], 'pursuit_id' => $a->id->value,
            'term' => $term, 'policy' => ['id' => $p['id'], 'version' => $publication['version'],
                'event_id' => $publication['event_id'], 'definition' => $policy],
            'measures' => $m, 'voided' => $input['voided'],
                 'result' => SapRules::calculate(
                     $policy,
                     $m,
                     $input['voided']
                 )];
        if ($automatic) {
            $d['selection'] = ['schedule' => $match['schedule'], 'checked_on' => $this->clock->now()->format('Y-m-d')];
            if (isset($match['applicability'])) {
                $d['selection']['applicability'] = $match['applicability'];
            }
        } elseif (array_key_exists('selection_mode', $input)) {
            if (
                $input['selection_mode'] !== 'retained' || $input['selection_hash'] !== null || !$retained ||
                !isset($old['definition']['selection'])
            ) {
                throw new \InvalidArgumentException(trans(
                    'Retain only this assessment’s original program schedule selection.'
                ));
            }
            $d['selection'] = $old['definition']['selection'];
            if (isset($d['selection']['applicability'])) {
                if ($d['selection']['applicability']['load'] !== null) {
                    $this->actor('staff', 'sis:load:determine', $actor);
                }
                $this->selector->applicability->verify(
                    $d['selection']['applicability'],
                    $a,
                    SapCourseworkService::budget()
                );
            }
        }
        if (array_key_exists('coursework_hash', $input)) {
            if (!isset($policy['coursework']) || $input['source_qualified'] !== true) {
                throw new \InvalidArgumentException(trans(
                    'Confirm the SAP coursework scope, credit unit and policy treatment.'
                ));
            }
            $evidence = $input['voided']
            ? ($old['definition']['coursework'] ?? throw new \InvalidArgumentException())
            : $this->coursework->collect($student, $a->id, $term, $policy['coursework']);
            if ($input['coursework_hash'] !== $evidence['source_hash']) {
                throw new ConcurrentModificationException(trans(
                    'The recorded coursework changed. Calculate and review SAP again.'
                ));
            }
            $d['coursework'] = $evidence;
        }
        return [$d, LedgerSchema::hash([$scope, $a->programId->value, $a->status, $version, $publication,
            $p['version'], $term, $this->ledger->records->term(new EntityId($input['term_id']))])];
    }

    private function scheduleSources(array $input): array
    {
        LedgerSchema::keys($input, ['record_kind', 'program_id', 'name', 'active', 'entries']);
        $program = $this->students->program(new EntityId($input['program_id']));
        $old = $this->ledger->load(SapPolicyRules::scheduleId(new EntityId($program['id'])));
        [$entries, $basis] = $this->selector->publication(
            new EntityId($program['id']),
            $old['definition'] ?? null,
            $input['entries']
        );
        return [['kind' => 'schedule', 'name' => $input['name'], 'program' => $old['definition']['program'] ?? $program,
            'active' => $input['active'], 'entries' => $entries], LedgerSchema::hash([$program, $basis])];
    }

    public function schedule(EntityId $program): array
    {
        $actor = $this->actor('staff');
        return $this->transactions->run(function () use ($program, $actor): array {
            $current = $this->students->program($program);
            $id = SapPolicyRules::scheduleId($program);
            $r = $this->ledger->load($id);
            if ($r !== null) {
                $r = $this->authorizedRecord($id, 'staff', $actor);
            }
            $this->audit->record($actor, 'sap_assessment.schedule_read', $program);
            $this->actor('staff', expected: $actor);
            if (
                $r !== ($r === null ? $this->ledger->load($id) : $this->authorizedRecord($id, 'staff', $actor)) ||
                $current !== $this->students->program($program)
            ) {
                throw new ConcurrentModificationException();
            }
            return ['id' => $id->value, 'version' => $r['version'] ?? 0, 'program' => $current,
                'definition' => $r['definition'] ?? null, 'history' => $r['history'] ?? [],
                'can_manage_policies' => $this->roles->allows($actor->value, self::MANAGE)];
        });
    }

    public function policyMatch(EntityId $student, EntityId $pursuit, EntityId $term, ?EntityId $load = null): array
    {
        $actor = $this->actor('staff', self::EVALUATE);
        return $this->transactions->run(function () use ($student, $pursuit, $term, $load, $actor): array {
            $this->roles->lock();
            if ($load !== null) {
                $this->actor('staff', 'sis:load:determine', $actor);
            }
            $scope = $this->scope($student, 'staff', $actor);
            $this->people->lockPerson(new EntityId($scope['person_id']));
            $this->students->lock($student);
            $read = function () use ($student, $pursuit, $term, $load, $actor): array {
                if ($load !== null) {
                    $this->actor('staff', 'sis:load:determine', $actor);
                }
                $a = $this->students->assignment($pursuit);
                if ($a->studentId->value !== $student->value) {
                    throw new AccessDeniedException();
                }
                $version = $this->programs->verify($a, SapCourseworkService::budget());
                $old = $this->ledger->load(SapAssessmentLedger::studentId($pursuit, $term));
                $period = $old['definition']['term'] ?? $this->ledger->records->term($term);
                if ($period['ends_on'] > $this->clock->now()->format('Y-m-d')) {
                    throw new \InvalidArgumentException(trans(
                        'Complete the review period before matching a SAP policy.'
                    ));
                }
                return [$this->selector->match($a, $period, $load), $a->status, $version, $period];
            };
            $r = $read();
            $this->audit->record($actor, 'sap_assessment.policy_matched', $student);
            $this->actor('staff', self::EVALUATE, $actor);
            if (
                $scope !== $this->scope($student, 'staff', $actor) ||
                LedgerSchema::hash($r) !== LedgerSchema::hash($read())
            ) {
                throw new ConcurrentModificationException();
            }
            return $r[0];
        });
    }

    public function loadChoices(EntityId $student, EntityId $pursuit, EntityId $term, ?EntityId $after = null): array
    {
        $actor = $this->actor('staff', self::EVALUATE);
        return $this->transactions->run(function () use ($student, $pursuit, $term, $after, $actor): array {
            $this->roles->lock();
            $this->actor('staff', 'sis:load:determine', $actor);
            $scope = $this->scope($student, 'staff', $actor);
            $this->people->lockPerson(new EntityId($scope['person_id']));
            $this->students->lock($student);
            $read = function () use ($student, $pursuit, $term, $after): array {
                $a = $this->students->assignment($pursuit);
                if ($a->studentId->value !== $student->value) {
                    throw new AccessDeniedException();
                }
                $budget = SapCourseworkService::budget();
                $this->programs->verify($a, $budget);
                $old = $this->ledger->load(SapAssessmentLedger::studentId($pursuit, $term), $budget);
                $period = $old['definition']['term'] ?? $this->ledger->records->term($term);
                return $this->selector->applicability->choices($a, $period, $after, $budget);
            };
            $result = $read();
            $this->audit->record($actor, 'sap_assessment.load_choices_read', $student);
            $this->actor('staff', self::EVALUATE, $actor);
            $this->actor('staff', 'sis:load:determine', $actor);
            if ($scope !== $this->scope($student, 'staff', $actor) || $result !== $read()) {
                throw new ConcurrentModificationException();
            }
            return $result;
        });
    }

    /** Internal current-source check; callers authorize and hold the student lock. Earlier evidence stays readable. */
    public function recordedSourcesCurrent(
        #[\SensitiveParameter] array $definition,
        ?HistoryReadBudget $budget = null
    ): bool {
        if ($definition['kind'] !== 'student' || $definition['voided']) {
            return true;
        }
        $budget ??= SapCourseworkService::budget();
        try {
            if (
                isset($definition['selection']['applicability']) && !$this->selector->applicability->current(
                    $definition['selection']['applicability'],
                    $this->students->assignment(new EntityId($definition['pursuit_id'])),
                    $budget
                )
            ) {
                return false;
            }
            if (!isset($definition['coursework'])) {
                return true;
            }
            $current = $this->coursework->collect(
                new EntityId($definition['student_id']),
                new EntityId($definition['pursuit_id']),
                $definition['term'],
                $definition['policy']['definition']['coursework'],
                $budget
            );
            return $current['source_hash'] === $definition['coursework']['source_hash'];
        } catch (\InvalidArgumentException | \Domain\AcademicRecord\Exception\WorkPursuitRequiredException) {
            return false;
        }
    }

    public function courseworkPreview(EntityId $student, array $input): array
    {
        LedgerSchema::keys($input, ['pursuit_id', 'term_id', 'policy_id', 'policy_version',
            ...(array_key_exists('academic_year_review', $input) ? ['academic_year_review'] : []),
            ...(array_key_exists('selection_mode', $input) ? ['selection_mode', 'selection_hash'] : []),
            ...(array_key_exists('load_id', $input) ? ['load_id'] : [])]);
        $actor = $this->actor('staff', self::EVALUATE);
        return $this->transactions->run(function () use ($student, $input, $actor): array {
            $this->roles->lock();
            $scope = $this->scope($student, 'staff', $actor);
            $this->people->lockPerson(new EntityId($scope['person_id']));
            $this->students->lock($student);
            $draft = $input + ['voided' => false, 'attempted_milli' => 0, 'completed_milli' => 0,
                'remaining_milli' => 0, 'gpa_milli' => null, 'evidence_reference' => 'SAP.PREVIEW',
                'complete_review' => true, 'evaluated_on' => $this->clock->now()->format('Y-m-d')];
            [$d] = $this->sources(null, $student, $draft, $actor);
            if (!isset($d['policy']['definition']['coursework'])) {
                throw new \InvalidArgumentException(trans('Choose a SAP publication with recorded coursework rules.'));
            }
            if ($d['term']['ends_on'] > $this->clock->now()->format('Y-m-d')) {
                throw new \InvalidArgumentException(trans(
                    'Complete the review period before calculating SAP coursework.'
                ));
            }
            $read = fn(): array => $this->coursework->collect(
                $student,
                new EntityId($d['pursuit_id']),
                $d['term'],
                $d['policy']['definition']['coursework']
            );
            $evidence = $read();
            $this->audit->record($actor, 'sap_assessment.coursework_previewed', $student);
            $this->actor('staff', self::EVALUATE, $actor);
            [$after] = $this->sources(null, $student, $draft, $actor);
            if (
                $scope !== $this->scope($student, 'staff', $actor) ||
                LedgerSchema::hash($d) !== LedgerSchema::hash($after) ||
                LedgerSchema::hash($evidence) !== LedgerSchema::hash($read())
            ) {
                throw new ConcurrentModificationException();
            }
            return $evidence;
        });
    }
    private function proposal(
        ?EntityId $id,
        int $version,
        ?EntityId $student,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $op
    ): array {
        SapRules::text($reason, 1000, multiline: true);
        [$d, $basis] = $this->sources(
            $id,
            $student,
            $input,
            $this->actor('staff', $student === null ? self::MANAGE : self::EVALUATE)
        );
        SapRules::validate($d);
        $target = $d['kind'] === 'schedule' ? SapPolicyRules::scheduleId(new EntityId($d['program']['id'])) :
        ($student === null ? ($id ?? $op) : SapAssessmentLedger::studentId(
            new EntityId($d['pursuit_id']),
            new EntityId($d['term']['id'])
        ));
        if ($id !== null && $id->value !== $target->value) {
            throw new ConcurrentModificationException();
        }
        $old = $this->ledger->load($target);
        if (($old['version'] ?? 0) !== $version || $version >= 64) {
            throw new ConcurrentModificationException();
        }
        SapRules::transition($old['definition'] ?? null, $d);
        return ['id' => $target->value, 'version' => $version, 'definition' => $d, 'reason' => $reason,
            'basis_hash' => $basis, 'input_hash' => LedgerSchema::hash($input)];
    }
    public function review(
        ?EntityId $id,
        int $version,
        ?EntityId $student,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason
    ): array {
        $actor = $this->actor('staff', $student === null ? self::MANAGE : self::EVALUATE);
        return $this->transactions->run(function () use ($id, $version, $student, $input, $reason, $actor): array {
            $op = EntityId::generate();
            $p = $this->proposal($id, $version, $student, $input, $reason, $op);
            $target = new EntityId($p['id']);
            $this->audit->record($actor, 'sap_assessment.reviewed', $target);
            $this->actor('staff', $student === null ? self::MANAGE : self::EVALUATE, $actor);
            if (
                LedgerSchema::hash($p) !== LedgerSchema::hash($this->proposal(
                    $id,
                    $version,
                    $student,
                    $input,
                    $reason,
                    $op
                ))
            ) {
                throw new ConcurrentModificationException();
            }
            return ['proposal' => $p, 'operation_id' => $op->value, 'review_token' => $this->proof->issue(
                'sap_assessment',
                $p['definition']['kind'],
                $target,
                $actor,
                $op,
                LedgerSchema::hash($p)
            )];
        });
    }
    public function confirm(
        EntityId $id,
        int $version,
        ?EntityId $student,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $op,
        #[\SensitiveParameter] string $token
    ): array {
        return $this->confirming($id, $version, $student, $input, $reason, $op, $token, false);
    }

    /**
     * The receipt of an accepted SAP record, read under the confirmation's own checks without recording anything.
     *
     * @throws RecordNotFoundException when nothing was accepted under the operation.
     */
    public function confirmed(
        EntityId $id,
        int $version,
        ?EntityId $student,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $op,
        #[\SensitiveParameter] string $token
    ): array {
        return $this->confirming($id, $version, $student, $input, $reason, $op, $token, true);
    }

    private function confirming(
        EntityId $id,
        int $version,
        ?EntityId $student,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $op,
        #[\SensitiveParameter] string $token,
        bool $replay,
    ): array {
        $actor = $this->actor('staff', $student === null ? self::MANAGE : self::EVALUATE);
        return $this->transactions->run(function () use (
            $id,
            $version,
            $student,
            $input,
            $reason,
            $op,
            $token,
            $actor,
            $replay,
): array {
            $this->roles->lock();
            $scope = $student === null ? null : $this->scope($student, 'staff', $actor);
            if ($scope !== null) {
                $this->people->lockPerson(new EntityId($scope['person_id']));
                $this->students->lock($student);
            }
            $current = $this->ledger->load($id);
            foreach ($current['history'] ?? [] as $old) {
                if ($old['operation_id'] !== $op->value) {
                    continue;
                }
                $d = $old['definition'];
                if (isset($d['selection']['applicability']['load'])) {
                    $this->actor('staff', 'sis:load:determine', $actor);
                }
                if (
                    $old['version'] !== $version + 1 || $old['actor_id'] !== $actor->value ||
                    $old['reason'] !== $reason || $old['input_hash'] !== LedgerSchema::hash($input) ||
                    ($student === null ? ($d['kind'] !== ($input['record_kind'] ?? 'policy')) :
                        ($d['kind'] !== 'student' || $d['student_id'] !== $student->value ||
                             $d['person_id'] !== $scope['person_id']))
                ) {
                    throw new AccessDeniedException();
                }
                $p = ['id' => $id->value, 'version' => $version, 'definition' => $d, 'reason' => $reason,
                    'basis_hash' => $old['basis_hash'], 'input_hash' => $old['input_hash']];
                $this->proof->validate(
                    $token,
                    'sap_assessment',
                    $d['kind'],
                    $id,
                    $actor,
                    $op,
                    LedgerSchema::hash($p),
                    true
                );
                $this->ledger->verifyOperation($op);
                return ['id' => $id->value, 'version' => $old['version'], 'event_id' => $old['event_id']];
            }
            if ($replay) {
                throw new RecordNotFoundException();
            }
            if ($student !== null) {
                $this->ledger->records->lockTerm(new EntityId($input['term_id']));
            }
            $p = $this->proposal($id, $version, $student, $input, $reason, $op);
            $kind = $p['definition']['kind'];
            $this->proof->validate($token, 'sap_assessment', $kind, $id, $actor, $op, LedgerSchema::hash($p));
            $saved = $this->ledger->record(
                $id,
                $p['definition'],
                $version,
                $p['basis_hash'],
                $p['input_hash'],
                new EventContext($actor, $this->clock->now(), $op, reason: $reason)
            );
            $this->audit->record($actor, 'sap_assessment.recorded', $id);
            $this->actor('staff', $student === null ? self::MANAGE : self::EVALUATE, $actor);
            $this->proof->validate($token, 'sap_assessment', $kind, $id, $actor, $op, LedgerSchema::hash($p));
            [$d, $basis] = $this->sources($id, $student, $input, $actor);
            if (
                LedgerSchema::hash($d) !== LedgerSchema::hash($p['definition']) ||
                $this->ledger->load($id)['version'] !== $saved['version'] ||
                $basis !== $p['basis_hash']
            ) {
                throw new ConcurrentModificationException();
            }
            if ($student !== null && $scope !== $this->scope($student, 'staff', $actor)) {
                throw new ConcurrentModificationException();
            }
            $this->ledger->verifyOperation($op);
            return $saved;
        });
    }

    public function publicationReceipt(EntityId $id, EntityId $operation): array
    {
        $actor = $this->actor('staff', self::MANAGE);
        return $this->transactions->run(function () use ($id, $operation, $actor): array {
            $this->roles->lock();
            $this->actor('staff', self::MANAGE, $actor);
            $budget = new HistoryReadBudget(maximumEvents: 2048, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
            $record = $this->ledger->load($id, $budget);
            $kind = $record['definition']['kind'] ?? null;
            if (!in_array($kind, ['policy', 'schedule'], true)) {
                throw new RecordNotFoundException(trans('Saved SAP publication not found.'));
            }
            $selected = array_find(
                $record['history'],
                static fn(array $entry): bool => $entry['operation_id'] === $operation->value,
            );
            if ($selected === null || $selected['actor_id'] !== $actor->value) {
                throw new RecordNotFoundException(trans('Saved SAP publication not found.'));
            }
            $this->audit->record($actor, 'sap_assessment.publication_receipt_read', $id);
            $this->actor('staff', self::MANAGE, $actor);
            $current = $this->authorizedRecord($id, 'staff', $actor, $budget);
            if ($current !== $record) {
                throw new ConcurrentModificationException(
                    trans('The SAP publication changed. Check the reference again.'),
                );
            }
            $latest = $current['history'][array_key_last($current['history'])];
            $this->ledger->verifyOperation($operation);
            if ($latest['operation_id'] !== $operation->value) {
                $this->ledger->verifyOperation(new EntityId($latest['operation_id']));
            }
            $budget->checkTime();
            $fields = ['version' => true, 'definition' => true, 'operation_id' => true, 'recorded_at' => true];
            return ['id' => $id->value] + array_intersect_key($selected, $fields)
                + ['current' => array_intersect_key($latest, $fields)];
        });
    }
    private function authorizedRecord(
        EntityId $id,
        string $mode,
        EntityId $actor,
        ?HistoryReadBudget $budget = null
    ): array {
        $budget ??= new HistoryReadBudget(maximumEvents: 2048, maximumBytes: 4194304, maximumMilliseconds: 2000);
        $r = $this->ledger->load($id, $budget) ?? throw new RecordNotFoundException();
        $d = $r['definition'];
        if ($d['kind'] === 'student') {
            $scope = $this->scope(new EntityId($d['student_id']), $mode, $actor);
            $a = $this->students->assignment(new EntityId($d['pursuit_id']));
            $this->programs->verify($a, $budget ?? new HistoryReadBudget());
            if (
                $a->studentId->value !== $scope['student_id'] || $d['person_id'] !== $scope['person_id'] ||
                $a->programId->value !== $d['program']['id']
            ) {
                throw new CorruptHistoryException();
            }
            $policies = [];
            $schedules = [];
            foreach ($r['history'] as $h) {
                $source = $h['definition']['policy'];
                $policy = $policies[$source['id']] ??= $this->ledger->load(new EntityId($source['id']), $budget);
                $pub = $policy['history'][$source['version'] - 1] ?? throw new CorruptHistoryException();
                if ($pub['event_id'] !== $source['event_id'] || $pub['definition'] !== $source['definition']) {
                    throw new CorruptHistoryException();
                }
                if (isset($h['definition']['selection'])) {
                    $s = $h['definition']['selection']['schedule'];
                    $record = $schedules[$s['id']] ??= $this->ledger->load(new EntityId($s['id']), $budget);
                    $published = $record['history'][$s['version'] - 1] ?? throw new CorruptHistoryException();
                    if (
                        $published['event_id'] !== $s['event_id'] ||
                        LedgerSchema::hash($published['definition']) !== LedgerSchema::hash($s['definition'])
                    ) {
                        throw new CorruptHistoryException();
                    }
                    $this->selector->verifySchedule($s['definition'], $budget);
                    if (isset($h['definition']['selection']['applicability'])) {
                        $this->selector->applicability->verify(
                            $h['definition']['selection']['applicability'],
                            $a,
                            $budget
                        );
                    }
                }
                if (isset($h['definition']['coursework'])) {
                    $this->coursework->verifyGrades(
                        $h['definition']['coursework']['rows'],
                        $source['definition']['coursework'],
                        $budget
                    );
                }
            }
        } elseif ($mode === 'owner') {
            throw new AccessDeniedException();
        } elseif ($d['kind'] === 'schedule') {
            foreach ($r['history'] as $publication) {
                $this->selector->verifySchedule($publication['definition'], $budget);
            }
        } elseif (isset($d['coursework'])) {
            $this->coursework->verifyPolicy($d['coursework'], $budget);
        }
        return $r;
    }
    private function output(array $r, string $mode): array
    {
        if ($mode === 'staff') {
            return $r;
        }
        $history = array_map(static function (array $h): array {
            $d = $h['definition'];
            $policy = $d['policy']['definition'];
            unset($policy['policy_reference'], $policy['active'], $policy['program']);
            unset($policy['coursework']['grading']);
            $m = $d['measures'];
            unset($m['evidence_reference'], $m['complete_review']);
            unset($m['academic_year_review']['reference'], $m['academic_year_review']['calendar_reviewed']);
            return ['version' => $h['version'], 'recorded_at' => $h['recorded_at'], 'name' => $d['name'],
                'program' => $d['program'], 'term' => $d['term'], 'measures' => $m, 'result' => $d['result'],
                'standards' => $policy, 'policy_version' => $d['policy']['version'], 'voided' => $d['voided'],
                ...isset($d['selection']) ? ['selection' => [
                    'checked_on' => $d['selection']['checked_on'],
                    'window' => array_intersect_key(SapPolicyRules::entry(
                        $d['selection']['schedule']['definition'],
                        $d['term']['ends_on'],
                        SapApplicabilityRules::context($d['selection']['applicability'] ?? null)
                    ), array_flip(['from', 'through'])),
                    ...(isset($d['selection']['applicability']) ? ['categories' =>
                        SapApplicabilityRules::visible($d['selection']['applicability'])] : []),
                ]] : [],
                ...isset($d['coursework']) ? ['coursework' => [
                    'totals' => array_intersect_key($d['coursework']['totals'], array_flip([
                        'attempted_milli', 'completed_milli', 'gpa_milli', 'gpa_credits_milli',
                        'quality_points_milli', 'transfer_milli',
                    ])), 'row_count' => count($d['coursework']['rows']),
                ]] : []];
        }, $r['history']);
        return ['id' => $r['id'], 'student_id' => $r['definition']['student_id'],
            'current' => $history[count($history) - 1], 'history' => $history];
    }
    public function show(EntityId $id, string $mode = 'staff'): array
    {
        $actor = $this->actor($mode);
        return $this->transactions->run(function () use ($id, $mode, $actor): array {
            $budget = SapCourseworkService::budget();
            $r = $this->authorizedRecord($id, $mode, $actor, $budget);
            $this->audit->record($actor, 'sap_assessment.read', $id);
            $this->actor($mode, expected: $actor);
            if ($r !== $this->authorizedRecord($id, $mode, $actor, $budget)) {
                throw new ConcurrentModificationException();
            }
            $result = $this->output($r, $mode);
            if ($mode === 'staff' && $r['definition']['kind'] === 'student') {
                $result['can_evaluate'] = $this->roles->allows($actor->value, self::EVALUATE);
            } elseif ($mode === 'staff' && $r['definition']['kind'] === 'policy') {
                $result['can_manage_policies'] = $this->roles->allows($actor->value, self::MANAGE);
            }
            if (
                $r['definition']['kind'] === 'student' &&
                (isset($r['definition']['coursework']) || isset($r['definition']['selection']['applicability']))
            ) {
                $result['sources_current'] = $this->recordedSourcesCurrent($r['definition'], $budget);
            }
            return $result;
        });
    }
    public function index(?EntityId $student = null, ?EntityId $after = null, string $mode = 'staff'): array
    {
        $actor = $this->actor($mode);
        if ($mode === 'owner' && $student === null) {
            throw new AccessDeniedException();
        }
        return $this->transactions->run(function () use ($student, $after, $mode, $actor): array {
            $scope = $student === null ? null : $this->scope($student, $mode, $actor);
            $rows = $this->ledger->records->page($student, $after);
            $budget = new HistoryReadBudget(maximumEvents: 5120, maximumBytes: 4194304, maximumMilliseconds: 3000);
            $items = [];
            foreach ($rows as $row) {
                $r = $this->authorizedRecord(new EntityId($row['id']), $mode, $actor, $budget);
                $d = $r['definition'];
                if ($student === null ? $d['kind'] !== 'policy' : $d['student_id'] !== $student->value) {
                    throw new CorruptHistoryException();
                }
                $items[] = $this->output($r, $mode);
            }
            $this->audit->record($actor, 'sap_assessment.list_read', $student ?? $actor);
            $this->actor($mode, expected: $actor);
            if (
                $rows !== $this->ledger->records->page($student, $after) ||
                ($student !== null && $scope !== $this->scope($student, $mode, $actor))
            ) {
                throw new ConcurrentModificationException();
            }
            foreach ($items as $item) {
                if (
                    $item !== $this->output($this->authorizedRecord(
                        new EntityId($item['id']),
                        $mode,
                        $actor,
                        $budget
                    ), $mode)
                ) {
                    throw new ConcurrentModificationException();
                }
            }
            return ['items' => array_slice($items, 0, 20), 'next_after' => count($rows) > 20 ? $rows[19]['id'] : null,
                ...($student === null ? [] : ['student_id' => $student->value, 'after' => $after?->value]),
                ...($mode === 'staff' ? ($student === null
                    ? ['can_manage_policies' => $this->roles->allows($actor->value, self::MANAGE)]
                    : ['can_evaluate' => $this->roles->allows($actor->value, self::EVALUATE)]) : [])];
        });
    }
    public function choices(string $kind, ?EntityId $student = null, ?EntityId $after = null): array
    {
        $actor = $this->actor('staff');
        return $this->transactions->run(function () use ($kind, $student, $after, $actor): array {
            $scope = $student === null ? null : $this->scope($student, 'staff', $actor);
            $rows = $this->ledger->records->choices($kind, $student, $after);
            $this->audit->record($actor, 'sap_assessment.choices_read', $student ?? $actor);
            $this->actor('staff', expected: $actor);
            if (
                $rows !== $this->ledger->records->choices($kind, $student, $after) ||
                ($student !== null && $scope !== $this->scope($student, 'staff', $actor))
            ) {
                throw new ConcurrentModificationException();
            }
            $items = $rows;
            if ($kind === 'pursuits') {
                $budget = new HistoryReadBudget(maximumEvents: 2560, maximumBytes: 4194304, maximumMilliseconds: 2000);
                foreach ($items as &$item) {
                    $assignment = $this->students->assignment(new EntityId($item['id']));
                    if ($student === null || $assignment->studentId->value !== $student->value) {
                        throw new CorruptHistoryException();
                    }
                    $this->programs->verify($assignment, $budget);
                    $item['program'] = $this->students->program($assignment->programId);
                }
                unset($item);
            }
            $this->actor('staff', expected: $actor);
            return [...($student === null ? [] : ['student_id' => $student->value]),
                'items' => array_slice($items, 0, 20), 'next_after' => count($rows) > 20 ? $rows[19]['id'] : null];
        });
    }
}
