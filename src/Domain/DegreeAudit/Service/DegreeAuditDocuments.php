<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Service;

use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\DegreeAudit\ValueObject\DegreeAuditReport;
use Domain\Portal\ValueObject\StudentDegreeProgress;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use Domain\Shared\ValueObject\ZoneName;
use Domain\Transcript\ValueObject\TranscriptIssuer;

/**
 * Builds the printable, unofficial degree audit from reports already derived from an evaluated review.
 * Callers authorize the read first; this records nothing.
 */
final readonly class DegreeAuditDocuments
{
    public function __construct(
        private AdmissionsRepository $people,
        private TranscriptIssuer $issuer,
        private DegreeAuditDocumentRenderer $renderer,
        private Clock $clock,
    ) {
    }

    /**
     * @param array<string,mixed> $view A student progress view that already carries reports.
     */
    public function fromView(EntityId $student, #[\SensitiveParameter] array $view): string
    {
        $reports = [];
        if (isset($view['components']) && is_array($view['components'])) {
            foreach ($view['components'] as $component) {
                if (is_array($component['progress']['report'] ?? null)) {
                    $reports[] = ['label' => (string) ($component['label'] ?? '')]
                    + $component['progress']['report'];
                }
            }
        } elseif (is_array($view['report'] ?? null)) {
            $reports[] = ['label' => null] + $view['report'];
        }
        return $this->document($student, $reports, false);
    }

    /**
     * A staff runtime test: marked as a test on every page and never presented as a student record.
     *
     * @param array<string,mixed> $review A runtime trial result in its internal staff shape.
     */
    public function fromTrial(EntityId $student, #[\SensitiveParameter] array $review): string
    {
        return $this->document($student, $this->reviewReports($review, true), true);
    }

    /**
     * Staff combined progress: the degree and each selected specialization as titled sections, with a
     * per-component summary first. Reports come from the same evaluated result the combined screen shows.
     *
     * @param array<string,mixed> $review A combined progress result in its internal staff shape.
     */
    public function fromCombined(EntityId $student, #[\SensitiveParameter] array $review): string
    {
        return $this->document($student, $this->reviewReports($review, false), false, 'combined');
    }

    /**
     * Staff progress toward one assigned specialization, evaluated independently, naming its parent program.
     *
     * @param array<string,mixed> $review A specialization progress result in its internal staff shape.
     */
    public function fromSpecialization(EntityId $student, #[\SensitiveParameter] array $review): string
    {
        $context = is_array($review['context'] ?? null) ? $review['context'] : [];
        $specialization = is_array($context['specialization'] ?? null) ? $context['specialization'] : null;
        $reports = $this->reviewReports($review, false);
        if ($specialization !== null && count($reports) === 1) {
            $reports[0]['label'] = self::componentLabel($specialization);
        }
        $program = trim(implode(' · ', array_filter([
            (string) ($context['program_code'] ?? ''),
            (string) ($context['program_title'] ?? ''),
        ], static fn(string $part): bool => $part !== '')));
        return $this->document($student, $reports, false, 'specialization', $program !== '' ? $program : null);
    }

    /**
     * Reports derived from an internal staff review, labelled like the student-safe description.
     *
     * @param array<string,mixed> $review
     * @return list<array<string,mixed>>
     */
    private function reviewReports(#[\SensitiveParameter] array $review, bool $test): array
    {
        if (($review['status'] ?? null) !== 'review') {
            return [];
        }
        $reports = [];
        $marked = DegreeAuditReport::attachToReview($review, $test);
        $view = new StudentDegreeProgress($review)->describe();
        if (isset($marked['components']) && is_array($marked['components'])) {
            foreach ($marked['components'] as $index => $component) {
                if (is_array($component['progress']['report'] ?? null)) {
                    $reports[] = ['label' => (string) ($view['components'][$index]['label'] ?? '')]
                    + $component['progress']['report'];
                }
            }
        } elseif (is_array($marked['report'] ?? null)) {
            $reports[] = ['label' => null] + $marked['report'];
        }
        return $reports;
    }

    /** @param array<string,mixed> $specialization */
    private static function componentLabel(array $specialization): string
    {
        $kind = is_string($specialization['kind'] ?? null)
        ? \Domain\Catalog\ValueObject\CurriculumComponentKind::tryFrom($specialization['kind'])
        : null;
        return trim(($kind?->label() ?? 'Specialization') . ' ' . (string) ($specialization['code'] ?? '')
            . ' · ' . (string) ($specialization['title'] ?? ''));
    }

    /**
     * Overall status of one report for the summary: met only when an established placement meets every
     * counted requirement; an unestablished placement or a review item needs review.
     *
     * @param array<string,mixed> $report
     */
    private static function overallStatus(array $report): string
    {
        $progress = $report['progress'];
        return match (true) {
            !in_array($report['outcome'], ['feasible', 'infeasible'], true) => 'review',
            $report['placement_established'] && $progress['requirements_total'] > 0
            && $progress['requirements_met'] === $progress['requirements_total'] => 'completed',
            $progress['requirements_met'] > 0 || array_filter(
                $report['groups'],
                static fn(array $group): bool => ($group['status'] ?? null) !== DegreeAuditReport::NOT_STARTED,
            ) !== [] => 'in_progress',
            default => 'not_started',
        };
    }

    /** @param list<array<string,mixed>> $reports */
    private function document(
        EntityId $student,
        #[\SensitiveParameter] array $reports,
        bool $test,
        ?string $scope = null,
        ?string $program = null,
    ): string {
        if ($reports === []) {
            throw new ValidationException([[
                'field' => 'progress',
                'message' => $test
                    ? 'This test result is not ready for a printable audit. Review the result first.'
                    : 'This degree progress review is not ready for a printable audit. '
                        . 'Contact your registrar or advisor.',
            ]]);
        }
        $person = $this->people->person($this->people->student($student)->personId);
        return $this->renderer->pdf([
            'institution' => trim($this->issuer->name),
            'student' => [
                'name' => trim($person->givenName . ' ' . $person->familyName),
                'institutional_id' => $person->institutionalId->value,
            ],
            'as_of' => $this->clock->now()->format('Y-m-d'),
            'generated_at' => $this->clock->now()->format('Y-m-d H:i') . ' ' . ZoneName::of($this->clock->now()),
            'test' => $test,
            'scope' => $scope,
            'program' => $program,
            // Several components get a first-page summary and each their own section.
            'summary' => count($reports) > 1 ? array_map(static fn(array $report): array => [
                'label' => $report['label'],
                'program' => $report['program']['name'],
                'status' => self::overallStatus($report),
                'requirements_met' => $report['progress']['requirements_met'],
                'requirements_total' => $report['progress']['requirements_total'],
            ], $reports) : [],
            'reports' => $reports,
        ]);
    }

    /**
     * Staff previews keep their internal shape; reports come from the same student-safe description.
     *
     * @param array<string,mixed> $review
     */
    public function fromReview(EntityId $student, #[\SensitiveParameter] array $review): string
    {
        $view = ($review['status'] ?? null) === 'review'
        ? DegreeAuditReport::attach(new StudentDegreeProgress($review)->describe())
        : ['status' => $review['status'] ?? null];
        return $this->fromView($student, $view);
    }
}
