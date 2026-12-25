<?php

declare(strict_types=1);

namespace Domain\Portal\Service;

use Domain\EnrollmentAgreement\Service\EnrollmentAgreementService;
use Domain\Portal\ValueObject\NextStepContext;
use Domain\Portal\ValueObject\NextSteps;
use Domain\Shared\Exception\AccessDeniedException;

/** Enrollment agreements waiting for the student's decision, from the owner's agreement list. */
final readonly class AgreementNextSteps
{
    public function __construct(private EnrollmentAgreementService $agreements)
    {
    }

    /** @return list<array<string, mixed>> */
    public function collect(NextStepContext $context): array
    {
        if ($context->students === []) {
            return [];
        }
        $page = $this->agreements->ownerHome();
        $owned = array_map(static fn($id): string => $id->value, $context->students);
        if ($page['student_id'] !== null && !in_array($page['student_id'], $owned, true)) {
            throw new AccessDeniedException();
        }
        $items = [];
        foreach ($page['items'] as $agreement) {
            $params = ['title' => (string) $agreement['title'], 'term' => (string) ($agreement['term_label'] ?? '')];
            if ($agreement['next_action'] === 'decide') {
                $deadline = is_string($agreement['deadline'] ?? null) ? ['on' => $agreement['deadline']] : null;
                $priority = $deadline === null ? NextSteps::ACTION : NextSteps::DEADLINE;
                $items[] = NextSteps::item('agreements', 'agreement_decide', $priority, $params, $deadline);
            } elseif ($agreement['next_action'] === 'deadline_passed') {
                $items[] = NextSteps::item('agreements', 'agreement_deadline_passed', NextSteps::ACTION, $params);
            }
        }
        return $items;
    }
}
