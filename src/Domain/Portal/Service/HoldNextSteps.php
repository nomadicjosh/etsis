<?php

declare(strict_types=1);

namespace Domain\Portal\Service;

use Domain\Portal\ValueObject\NextStepContext;
use Domain\Portal\ValueObject\NextSteps;
use Domain\Registration\Repository\RegistrationRepository;

/**
 * A registration-blocking hold, said the way registration review says it: no codes, notes, dates or
 * offices. The hold codes the student may already see stay on the Grades and academic status page.
 */
final readonly class HoldNextSteps
{
    public function __construct(private RegistrationRepository $registration)
    {
    }

    /** @return list<array<string, mixed>> */
    public function collect(NextStepContext $context): array
    {
        if ($context->students === []) {
            return [];
        }
        if ($this->registration->blockingRestriction($context->person, $context->now, false) === null) {
            return [];
        }
        return [NextSteps::item('holds', 'hold_blocks_registration', NextSteps::ACTION)];
    }
}
