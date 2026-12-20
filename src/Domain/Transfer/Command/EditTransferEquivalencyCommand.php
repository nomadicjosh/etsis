<?php

declare(strict_types=1);

namespace Domain\Transfer\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\DateRange;
use Domain\Shared\ValueObject\EntityId;

/** Edit a reviewed transfer equivalency's terms. */
final readonly class EditTransferEquivalencyCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public DateRange $dates,
        public int $minimumGradeRank,
        public int $creditsMilli,
        public string $awardedGrade,
        public string $revision,
    ) {
    }
}
