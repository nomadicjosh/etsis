<?php

declare(strict_types=1);

namespace Domain\Portal\Service;

use Domain\Portal\ValueObject\NextStepContext;
use Domain\Portal\ValueObject\NextSteps;
use Domain\Office\Repository\OfficeRepository;
use Domain\Registration\Repository\RegistrationRepository;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Student\Service\RestrictionLedger;

/**
 * A registration-blocking hold, said the way registration review says it: no codes, notes or dates. It names
 * the hold's recorded current office so the student knows whom to contact; without one it names student
 * services. The hold codes the student may already see stay on the Grades and academic status page.
 */
final readonly class HoldNextSteps
{
    public function __construct(
        private RegistrationRepository $registration,
        private RestrictionLedger $restrictions,
        private OfficeRepository $offices,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function collect(NextStepContext $context): array
    {
        if ($context->students === []) {
            return [];
        }
        $hold = $this->registration->blockingRestriction($context->person, $context->now, false);
        if ($hold === null) {
            return [];
        }
        $office = $this->restrictions->currentOffice($context->person, $hold->id, new HistoryReadBudget());
        $name = $office === null ? null : trim((string) ($this->offices->office($office)['name'] ?? ''));
        return [$name === null || $name === ''
            ? NextSteps::item('holds', 'hold_blocks_registration', NextSteps::ACTION)
            : NextSteps::item('holds', 'hold_blocks_registration_office', NextSteps::ACTION, ['office' => $name])];
    }
}
