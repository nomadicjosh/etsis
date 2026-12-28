<?php

declare(strict_types=1);

namespace Domain\Student\Service;

use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Person\Service\DirectoryPrivacyLedger;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Service\Clock;
use Domain\Shared\Service\DirectoryRestrictions;
use Domain\Shared\ValueObject\EntityId;

/**
 * Uses the same sources as the staff directory privacy notice: the person's own online or received choice, and a
 * FERPA-coded restriction that is active today or still needs history review. A restriction that is not active today
 * does not count. The person-directory setting does not count either: it is on by default for everyone, so it is not
 * evidence of a request. No audit entry is written: nothing is shown to anyone.
 */
final readonly class CurrentDirectoryRestrictions implements DirectoryRestrictions
{
    public function __construct(
        private AdmissionsRepository $admissions,
        private RestrictionLedger $restrictions,
        private DirectoryPrivacyLedger $choices,
        private Clock $clock,
    ) {
    }

    public function restricted(EntityId $person): bool
    {
        $budget = new HistoryReadBudget(maximumBytes: 4 * 1024 * 1024, maximumMilliseconds: 5000);
        // Refuses an unknown person before reading any history.
        $this->admissions->person($person);
        if ($this->choices->load($person, $budget)->restricted()) {
            return true;
        }
        $status = $this->restrictions->directorySnapshot($person, $this->clock->now(), $budget)['status'];
        $budget->checkTime();
        return in_array($status, ['restricted', 'needs_review'], true);
    }
}
