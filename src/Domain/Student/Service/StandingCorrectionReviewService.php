<?php

declare(strict_types=1);

namespace Domain\Student\Service;

use DateTimeZone;
use Domain\Audit\Repository\AuditTrail;
use Domain\Communications\Service\MessageCipher;
use Domain\DegreeAudit\Service\AcademicInputService;
use Domain\DegreeAudit\Service\AcademicPolicyEvaluator;
use Domain\DegreeAudit\Service\RetainedAttemptReader;
use Domain\DegreeAudit\ValueObject\AcademicGpaScope;
use Domain\DegreeAudit\ValueObject\AcademicInputSet;
use Domain\DegreeAudit\ValueObject\AcademicInputStatus;
use Domain\DegreeAudit\ValueObject\AuditCalculationPolicy;
use Domain\DegreeAudit\ValueObject\GpaTotals;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\StandingCorrectionReviewRepository;
use Domain\Student\Repository\StudentRecordRepository;
use Domain\Student\Repository\StudentStandingRepository;
use Domain\Student\StudentStanding;
use Domain\Student\ValueObject\StandingProposalEvidence;

use function Codefy\Framework\Helpers\trans_html;

/**
 * Office review of decided GPA-based standing after an academic correction.
 *
 * A background run rechecks each decided period whose decision retained GPA proposal evidence. It recalculates the
 * same work under the retained policy, grading and repeat settings, with today's corrected grades and credits. When
 * the GPA differs from the recorded one, it opens one review item per period; later corrections refresh that item.
 * Standing never changes automatically: staff keep the earlier standing or change it, always with a reason, and a
 * change is a new decision in the standing history.
 */
final readonly class StandingCorrectionReviewService
{
    private const int PAGE = 25;

    public function __construct(
        private StandingCorrectionReviewRepository $reviews,
        private StudentStandingLedger $ledger,
        private StudentStandingRepository $standing,
        private AcademicInputService $inputs,
        private RetainedAttemptReader $attempts,
        private AcademicPolicyEvaluator $evaluator,
        private StudentRecordRepository $students,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private StudentStandingService $decisions,
        private MessageCipher $cipher,
        private \Domain\Admissions\Repository\AdmissionsRepository $people,
    ) {
    }

    /**
     * Check a batch of students with queued academic changes. Each student is checked in its own transaction under
     * the student lock; a student whose history cannot be verified keeps its queued changes for a later run.
     *
     * @return array{students: int, opened: int, refreshed: int, closed: int, failed: int}
     */
    public function run(int $limit): array
    {
        if ($limit < 1 || $limit > 500) {
            throw new \InvalidArgumentException('Choose a batch size from 1 to 500.');
        }
        $result = ['students' => 0, 'opened' => 0, 'refreshed' => 0, 'closed' => 0, 'failed' => 0];
        foreach ($this->reviews->dueStudents($limit) as $id) {
            $student = new EntityId($id);
            $result['students']++;
            try {
                $counts = $this->transactions->run(function () use ($student): array {
                    $this->students->lock($student);
                    $marks = $this->reviews->marks($student, 500);
                    $counts = ['opened' => 0, 'refreshed' => 0, 'closed' => 0];
                    foreach ($this->reviews->standingPursuits($student) as $pursuit) {
                        foreach ($this->checkPursuit($student, new EntityId($pursuit)) as $key => $count) {
                            $counts[$key] += $count;
                        }
                    }
                    $this->reviews->clearMarks($marks);
                    return $counts;
                });
            } catch (\Throwable) {
                $result['failed']++;
                continue;
            }
            foreach ($counts as $key => $count) {
                $result[$key] += $count;
            }
        }
        return $result;
    }

    /** @return array{opened: int, refreshed: int, closed: int} */
    private function checkPursuit(EntityId $student, EntityId $pursuit): array
    {
        $counts = ['opened' => 0, 'refreshed' => 0, 'closed' => 0];
        $budget = new HistoryReadBudget(maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        $evidence = [];
        $root = $this->ledger->replay($student, $pursuit, $budget, null, static function (StoredEvent $stored) use (
            &$evidence
        ): void {
            $proof = StudentStanding::proposalEvidence($stored->event);
            if ($proof !== null) {
                $evidence[$proof->data['period_id']] = [$proof, $stored->event->payload()['operation_id']];
            }
        });
        if ($root->rows() !== $this->standing->rows($student, $pursuit)) {
            throw new CorruptHistoryException();
        }
        $current = array_column($root->rows(), null, 'id');
        $now = $this->clock->now()->getTimestamp();
        foreach ($this->reviews->openForPursuit($pursuit) as $open) {
            if (!isset($current[$open['period_id']])) {
                // The period itself was later removed or replaced; nothing remains to review.
                if (
                    $this->reviews->update(new EntityId($open['id']), $open['version'], [
                    'status' => 'superseded', 'resolved_at' => $now,
                    ])
                ) {
                    $counts['closed']++;
                }
            }
        }
        $inputs = null;
        foreach ($evidence as $period => [$proof, $operation]) {
            if (!isset($current[$period])) {
                continue;
            }
            $inputs ??= $this->inputs->collectForStandingReview($student, $pursuit, $budget);
            if ($inputs->status !== AcademicInputStatus::Verified) {
                throw new CorruptHistoryException();
            }
            $corrected = $this->corrected($proof, $inputs, $budget);
            $outcome = $proof->outcomeFor($corrected);
            $totals = self::totals($corrected);
            $fields = [
                'corrected_quality_milli' => $totals[0],
                'corrected_credits_milli' => $totals[1],
                'outcome' => $outcome['outcome'],
                'outcome_definition_id' => $outcome['band']['definition_id'] ?? null,
                'outcome_code' => $outcome['band']['code'] ?? null,
                'outcome_title' => $outcome['band']['title'] ?? null,
            ];
            $history = $this->reviews->forPeriod($pursuit, $period);
            $open = array_find($history, static fn(array $r): bool => $r['status'] === 'open');
            if ($open !== null) {
                if (array_intersect_key($open, $fields) != $fields) {
                    if (
                        !$this->reviews->update(new EntityId($open['id']), $open['version'], $fields + [
                        'refreshed_at' => $now,
                        ])
                    ) {
                        throw new ConcurrentModificationException();
                    }
                    $counts['refreshed']++;
                }
                continue;
            }
            $resolved = array_find($history, static fn(array $r): bool => in_array(
                $r['status'],
                ['kept', 'changed'],
                true
            ));
            $baseline = $resolved === null
            ? [$proof->data['quality_points_milli'], $proof->data['gpa_credits_milli']]
            : [$resolved['corrected_quality_milli'], $resolved['corrected_credits_milli']];
            if ($totals === $baseline) {
                continue;
            }
            $band = $proof->band();
            $this->reviews->insert([
                'id' => EntityId::generate()->value,
                'student_id' => $student->value,
                'pursuit_id' => $pursuit->value,
                'period_id' => $period,
                'decision_operation_id' => $operation,
                'status' => 'open',
                'version' => 1,
                'original_definition_id' => $band['definition_id'],
                'original_code' => $band['code'],
                'original_title' => $band['title'],
                'original_quality_milli' => $proof->data['quality_points_milli'],
                'original_credits_milli' => $proof->data['gpa_credits_milli'],
                'baseline_quality_milli' => $baseline[0],
                'baseline_credits_milli' => $baseline[1],
                ...$fields,
                'policy_version' => $proof->data['policy_version'],
                'gpa_basis' => $proof->data['assessment']['basis'] ?? 'cumulative',
                'term_code' => $proof->data['assessment']['term']['code'] ?? null,
                'calculated_on' => $proof->data['as_of'],
                'opened_at' => $now,
                'refreshed_at' => $now,
            ]);
            $counts['opened']++;
        }
        return $counts;
    }

    /**
     * The decision's own work recalculated with today's corrected facts. Cumulative decisions use the attempts they
     * counted, so later terms' new work is not added; term decisions use the work now posted to the same term.
     */
    private function corrected(
        #[\SensitiveParameter] StandingProposalEvidence $proof,
        #[\SensitiveParameter] AcademicInputSet $inputs,
        HistoryReadBudget $budget,
    ): ?GpaTotals {
        if (($proof->data['assessment']['basis'] ?? 'cumulative') === 'term') {
            $term = $proof->data['assessment']['term']['id'];
            $items = array_values(array_filter($inputs->items, static fn(array $item): bool =>
                $item['credit_type'] === 'institutional' && $item['term_id'] === $term));
        } else {
            $counted = array_flip(array_column($proof->data['attempts'], 'id'));
            $items = array_values(array_filter(
                $inputs->items,
                static fn(array $item): bool => isset($counted[$item['id']])
            ));
        }
        $ids = array_flip(array_column($items, 'id'));
        $set = new AcademicInputSet($inputs->status, $items, array_values(array_filter(
            $inputs->references,
            static fn(array $r): bool => isset($ids[$r['credit_id']])
        )));
        $policy = AuditCalculationPolicy::fromRequirements($proof->data['calculation']);
        $result = $this->evaluator->evaluate(
            $this->attempts->forPolicy($set, $policy, $budget),
            $policy,
            AcademicGpaScope::Institutional
        );
        return $result->gpa;
    }

    /** @return array{0: ?int, 1: ?int} Undefined GPA is kept as no totals, never as zero. */
    private static function totals(?GpaTotals $gpa): array
    {
        return $gpa === null || $gpa->milli() === null ? [null, null] : [$gpa->qualityMilli, $gpa->creditsMilli];
    }

    public function page(string $status, int $offset): array
    {
        $actor = $this->staff();
        if (!in_array($status, ['open', 'resolved'], true) || $offset < 0 || $offset % self::PAGE !== 0) {
            throw new ValidationException([['field' => 'status',
                'message' => trans_html('Choose open or resolved reviews.')]]);
        }
        $rows = $this->reviews->page($status, $offset, self::PAGE + 1);
        $this->audit->record($actor, 'standing.correction_reviews_read', $actor);
        $this->staff($actor);
        return [
            'status' => $status,
            'offset' => $offset,
            'next_offset' => count($rows) > self::PAGE ? $offset + self::PAGE : null,
            'items' => array_map(fn(array $r): array => [
                'id' => $r['id'],
                'student_id' => $r['student_id'],
                'person_id' => $r['person_id'],
                'given_name' => $r['given_name'],
                'family_name' => $r['family_name'],
                'institutional_id' => $r['institutional_id'],
                'program_code' => $r['program_code'],
                'status' => $r['status'],
                'original' => ['code' => $r['original_code'], 'title' => $r['original_title']],
                'outcome' => $this->outcome($r),
                'original_gpa_milli' => self::gpa($r['original_quality_milli'], $r['original_credits_milli']),
                'corrected_gpa_milli' => self::gpa($r['corrected_quality_milli'], $r['corrected_credits_milli']),
                'opened_at' => $this->time($r['opened_at']),
                'resolved_at' => $r['resolved_at'] === null ? null : $this->time($r['resolved_at']),
                'resolved' => $r['resolved_code'] === null ? null
                    : ['code' => $r['resolved_code'], 'title' => $r['resolved_title']],
            ], array_slice($rows, 0, self::PAGE)),
        ];
    }

    public function view(EntityId $id): array
    {
        $actor = $this->staff();
        return $this->transactions->run(function () use ($id, $actor): array {
            $review = $this->reviews->find($id) ?? throw new RecordNotFoundException(
                trans_html('Standing review not found.')
            );
            $result = $this->detail($review, $actor);
            $this->audit->record($actor, 'standing.correction_review_read', new EntityId($review['student_id']));
            $this->staff($actor);
            return $result;
        });
    }

    /** Keep the earlier standing: no standing decision changes; the review records who decided and why. */
    public function keep(EntityId $id, int $version, #[\SensitiveParameter] string $reason, EntityId $operation): array
    {
        $actor = $this->staff();
        $reason = $this->reason($reason);
        return $this->resolve($id, $version, $operation, $actor, function (
            array $review,
            array $row
        ) use (
            $reason
        ): array {
            return [
                'status' => 'kept',
                'resolved_definition_id' => $row['definition_id'],
                'resolved_code' => $row['code'],
                'resolved_title' => $row['title'],
                'reason_ciphertext' => $this->cipher->seal($reason),
            ];
        }, 'standing.correction_review_kept');
    }

    /** Change the standing for the reviewed period: a new standing decision; the original stays in history. */
    public function change(
        EntityId $id,
        int $version,
        int $standingVersion,
        EntityId $definition,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
    ): array {
        $actor = $this->staff();
        $reason = $this->reason($reason);
        return $this->resolve($id, $version, $operation, $actor, function (array $review) use (
            $reason,
            $operation,
            $standingVersion,
            $definition,
            $id
        ): array {
            $this->decisions->reviseForCorrectionReview(
                new EntityId($review['student_id']),
                new EntityId($review['pursuit_id']),
                new EntityId($review['period_id']),
                $definition,
                $reason,
                $standingVersion,
                $operation,
                $id,
            );
            $label = $this->standing->definition($definition);
            return [
                'status' => 'changed',
                'resolved_definition_id' => $label['id'],
                'resolved_code' => $label['code'],
                'resolved_title' => $label['title'],
                'reason_ciphertext' => $this->cipher->seal($reason),
            ];
        }, 'standing.correction_review_changed');
    }

    private function resolve(
        EntityId $id,
        int $version,
        EntityId $operation,
        EntityId $actor,
        \Closure $decide,
        string $action,
    ): array {
        $initial = $this->reviews->find($id) ?? throw new RecordNotFoundException(
            trans_html('Standing review not found.')
        );
        return $this->transactions->run(function () use (
            $id,
            $version,
            $operation,
            $actor,
            $decide,
            $action,
            $initial
        ): array {
            $student = new EntityId($initial['student_id']);
            $this->students->lock($student);
            $review = $this->reviews->find($id) ?? throw new RecordNotFoundException(
                trans_html('Standing review not found.')
            );
            if ($review['status'] !== 'open') {
                if (
                    $review['resolution_operation_id'] === $operation->value
                    && $review['resolved_by'] === $actor->value
                ) {
                    return $this->detail($review, $actor);
                }
                throw new ConcurrentModificationException(
                    trans_html('This standing review was already resolved. Reload it.')
                );
            }
            if ($review['version'] !== $version) {
                throw new ConcurrentModificationException(
                    trans_html('This standing review changed after you opened it. Reload it and review it again.')
                );
            }
            $pursuit = new EntityId($review['pursuit_id']);
            $this->closedDuty($pursuit);
            $root = $this->ledger->load($student, $pursuit);
            $row = array_find($root->rows(), static fn(array $r): bool => $r['id'] === $review['period_id'])
                ?? throw new ConcurrentModificationException(
                    trans_html('This standing period is no longer recorded. Reload it.')
                );
            $changes = $decide($review, $row);
            if (
                !$this->reviews->update($id, $version, $changes + [
                'resolved_at' => $this->clock->now()->getTimestamp(),
                'resolved_by' => $actor->value,
                'resolution_operation_id' => $operation->value,
                ])
            ) {
                throw new ConcurrentModificationException(
                    trans_html('This standing review changed after you opened it. Reload it and review it again.')
                );
            }
            $this->audit->record($actor, $action, $student);
            $this->staff($actor);
            return $this->detail($this->reviews->find($id) ?? throw new CorruptHistoryException(), $actor);
        });
    }

    private function detail(array $review, EntityId $actor): array
    {
        $student = new EntityId($review['student_id']);
        $pursuit = new EntityId($review['pursuit_id']);
        $assignment = $this->students->assignment($pursuit);
        if ($assignment->studentId->value !== $student->value) {
            throw new CorruptHistoryException();
        }
        $root = $this->ledger->load($student, $pursuit);
        $row = array_find($root->rows(), static fn(array $r): bool => $r['id'] === $review['period_id']);
        $closed = $assignment->status === 'closed';
        $canResolve = $review['status'] === 'open' && $row !== null;
        $block = null;
        if ($canResolve) {
            // The same program checks the change command runs. A closed program without the correction duty
            // can be neither kept nor changed here; another program that is no longer primary can only be kept.
            $block = $this->decisions->correctionChangeBlock($student, $pursuit);
            if ($block === 'closed_program_needs_correct_permission') {
                $canResolve = false;
            }
        }
        $canChange = $canResolve && $block === null;
        $definitions = [];
        if ($canChange) {
            $after = null;
            for ($page = 0; $page < 5; $page++) {
                $result = $this->standing->definitions('', $after, true);
                foreach ($result['items'] as $definition) {
                    $definitions[] = array_intersect_key($definition, array_flip(['id', 'code', 'title']));
                }
                if ($result['next_after'] === null) {
                    break;
                }
                $after = new EntityId($result['next_after']);
            }
        }
        return [
            'id' => $review['id'],
            'version' => $review['version'],
            'status' => $review['status'],
            'student_id' => $student->value,
            'person_id' => $this->people->student($student)->personId->value,
            'pursuit_id' => $pursuit->value,
            'program' => $this->students->program($assignment->programId),
            'pursuit_closed' => $closed,
            'standing_version' => $root->playhead(),
            'period' => $row === null ? null : array_intersect_key($row, array_flip([
                'code', 'title', 'starts_on', 'ends_on',
            ])),
            'original' => [
                'code' => $review['original_code'],
                'title' => $review['original_title'],
                'gpa_milli' => self::gpa($review['original_quality_milli'], $review['original_credits_milli']),
                'gpa_credits_milli' => $review['original_credits_milli'],
                'calculated_on' => $review['calculated_on'],
            ],
            'earlier_review' => [$review['baseline_quality_milli'], $review['baseline_credits_milli']]
                === [$review['original_quality_milli'], $review['original_credits_milli']] ? null : [
                    'gpa_milli' => self::gpa($review['baseline_quality_milli'], $review['baseline_credits_milli']),
                    'gpa_credits_milli' => $review['baseline_credits_milli'],
                ],
            'corrected' => [
                'gpa_milli' => self::gpa($review['corrected_quality_milli'], $review['corrected_credits_milli']),
                'gpa_credits_milli' => $review['corrected_credits_milli'],
            ],
            'policy' => [
                'version' => $review['policy_version'],
                'basis' => $review['gpa_basis'],
                'term_code' => $review['term_code'],
            ],
            'outcome' => $this->outcome($review),
            'opened_at' => $this->time($review['opened_at']),
            'refreshed_at' => $this->time($review['refreshed_at']),
            'resolved_at' => $review['resolved_at'] === null ? null : $this->time($review['resolved_at']),
            'resolved' => $review['resolved_code'] === null ? null
                : ['code' => $review['resolved_code'], 'title' => $review['resolved_title']],
            'can_resolve' => $canResolve,
            'can_change' => $canChange,
            'change_unavailable' => $block,
            'definitions' => $definitions,
            ...$canResolve ? ['new_operation' => EntityId::generate()->value] : [],
        ];
    }

    private function outcome(array $review): array
    {
        return ['status' => $review['outcome'], ...$review['outcome_code'] === null ? []
            : ['code' => $review['outcome_code'], 'title' => $review['outcome_title']]];
    }

    private static function gpa(?int $quality, ?int $credits): ?int
    {
        return $quality === null || $credits === null ? null : new GpaTotals($quality, $credits)->milli();
    }

    private function time(int $timestamp): string
    {
        return (new \DateTimeImmutable('@' . $timestamp))->setTimezone(new DateTimeZone('UTC'))->format(DATE_ATOM);
    }

    private function closedDuty(EntityId $pursuit): void
    {
        if ($this->students->assignment($pursuit)->status === 'closed') {
            $this->authorize(StudentStandingService::CORRECT);
        }
    }

    private function reason(#[\SensitiveParameter] string $reason): string
    {
        $reason = trim($reason);
        if (
            $reason === '' || mb_strlen($reason) > 2000 || !mb_check_encoding($reason, 'UTF-8')
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $reason)
        ) {
            throw new ValidationException([['field' => 'reason',
                'message' => trans_html('Enter the reason for this decision, up to 2000 characters.')]]);
        }
        return $reason;
    }

    private function staff(?EntityId $expected = null): EntityId
    {
        $actor = $this->authorize(StudentStandingService::MANAGE, $expected);
        $this->authorize('sis:student:read', $actor);
        return $actor;
    }

    private function authorize(string $permission, ?EntityId $expected = null): EntityId
    {
        $actor = $this->access->requirePermission($permission);
        if (
            $actor->value !== $this->access->authenticatedUserId()->value
            || ($expected !== null && $expected->value !== $actor->value)
        ) {
            throw new AccessDeniedException();
        }
        return $actor;
    }
}
