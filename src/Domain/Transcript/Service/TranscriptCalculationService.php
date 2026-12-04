<?php

declare(strict_types=1);

namespace Domain\Transcript\Service;

use Domain\DegreeAudit\Service\AcademicPolicyEvaluator;
use Domain\DegreeAudit\Service\RetainedAttemptReader;
use Domain\DegreeAudit\ValueObject\AcademicInputSet;
use Domain\DegreeAudit\ValueObject\AuditCalculationPolicy;
use Domain\DegreeAudit\ValueObject\RepeatAttemptOrder;
use Domain\DegreeAudit\ValueObject\RepeatCreditPolicy;
use Domain\DegreeAudit\ValueObject\RepeatGpaPolicy;
use Domain\DegreeAudit\ValueObject\TransferGpaPolicy;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\ValueObject\EntityId;

/** Apply explicit choices to verified work. Never convert scales, infer chronology or alter posted quantities. */
final readonly class TranscriptCalculationService
{
    public function __construct(
        private TranscriptGpaService $gpa,
        private AcademicPolicyEvaluator $evaluator,
        private RetainedAttemptReader $attempts,
    ) {
    }

    public function calculate(AcademicInputSet $inputs, array $profile, HistoryReadBudget $budget): array
    {
        $excluded = array_filter($inputs->items, static fn(array $row): bool => ($row['basis'] ?? null) === 'audit');
        $work = array_values(array_filter($inputs->items, static fn(array $row): bool =>
            empty($row['continuing_education_only']) && ($row['basis'] ?? null) !== 'audit'));
        $inputs = new AcademicInputSet($inputs->status, $work, $inputs->references);
        $credit = RepeatCreditPolicy::from($profile['repeat_credit']);
        $gpa = RepeatGpaPolicy::from($profile['repeat_gpa']);
        $transfer = TransferGpaPolicy::from($profile['transfer_gpa']);
        $order = RepeatAttemptOrder::from($profile['attempt_order']);
        $policy = new AuditCalculationPolicy(credit: $credit, transferGpa: $transfer);
        $result = $this->evaluator->evaluate($this->attempts->forPolicy($inputs, $policy, $budget), $policy);
        $dispositions = array_column($result->dispositions, null, 'id');
        $issues = array_values(array_filter($result->issues, static fn(array $issue): bool =>
            $issue['component'] === 'credit'));
        $summary = $this->gpa->summarize(array_values(array_filter($work, static fn(array $row): bool =>
            $transfer !== TransferGpaPolicy::Exclude || $row['credit_type'] !== 'transfer')), $budget);
        $unknown = $summary['review']['unknown_records'];
        foreach ($dispositions as $id => &$disposition) {
            if ($disposition['gpa'] === 'grade_unknown') {
                $unknown++;
            } elseif ($disposition['gpa'] === 'policy_unknown') {
                $disposition['gpa'] = 'grading_policy_unknown';
            }
        }
        unset($disposition);
        $gpaIssues = [];
        foreach ($summary['review']['groups'] as &$group) {
            $budget->checkTime();
            $versions = array_column($group['publications'], 'version_id');
            $policy = new AuditCalculationPolicy(
                credit: $credit,
                gpa: $gpa,
                transferGpa: $transfer,
                gradeScaleVersion: new EntityId(array_shift($versions)),
                attemptOrder: $order,
                identicalGradeScaleVersions: array_fill_keys($versions, true)
            );
            $subset = new AcademicInputSet($inputs->status, array_values(array_filter(
                $work,
                static fn(array $row): bool => ($summary['contexts'][$row['id']] ?? null) === $group['number']
            )), $inputs->references);
            $attempts = $this->attempts->forPolicy($subset, $policy, $budget);
            $calculated = $this->evaluator->evaluate($attempts, $policy);
            $group['gpa_credits_milli'] = $calculated->gpa?->creditsMilli;
            $group['quality_points_milli'] = $calculated->gpa?->qualityMilli;
            $group['gpa_milli'] = $calculated->gpa?->milli();
            foreach ($calculated->dispositions as $disposition) {
                $dispositions[$disposition['id']]['gpa'] = $disposition['gpa'];
            }
            foreach ($attempts as $attempt) {
                $dispositions[$attempt->id->value]['ordering_on'] = $order === RepeatAttemptOrder::AcademicPeriod
                ? $attempt->academicOn : $attempt->completedOn;
            }
            foreach ($calculated->issues as $issue) {
                if ($issue['component'] === 'gpa') {
                    $gpaIssues[] = $issue;
                }
            }
        }
        unset($group);
        $groups = $summary['review']['groups'];
        $determined = count($groups) === 1 && $unknown === 0 && $gpaIssues === [];
        $summary['review'] = [
            'status' => $groups === [] && $unknown === 0 ? 'not_applicable'
                : ($determined ? 'determined' : 'undetermined'),
            'groups' => $groups, 'unknown_records' => $unknown,
            'value_milli' => $determined ? $groups[0]['gpa_milli'] : null,
        ];
        $summary['calculation'] = ['earned_milli' => $result->earnedMilli,
            'issues' => array_values(array_unique(array_map(static fn(array $issue): string =>
                $issue['component'] . ':' . $issue['code'], [...$issues, ...$gpaIssues]))),
            'records' => $dispositions];
        foreach ($excluded as $row) {
            $summary['calculation']['records'][$row['id']] = ['credit' => 'audit_excluded', 'gpa' => 'audit_excluded'];
        }
        return $summary;
    }
}
