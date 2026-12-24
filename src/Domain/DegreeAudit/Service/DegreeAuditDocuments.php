<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Service;

use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\DegreeAudit\ValueObject\DegreeAuditReport;
use Domain\Portal\ValueObject\StudentDegreeProgress;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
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
        $reports = [];
        if (($review['status'] ?? null) === 'review') {
            $marked = DegreeAuditReport::attachToReview($review, true);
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
        }
        return $this->document($student, $reports, true);
    }

    /** @param list<array<string,mixed>> $reports */
    private function document(EntityId $student, #[\SensitiveParameter] array $reports, bool $test): string
    {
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
            'test' => $test,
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
