<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\DateRange;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Enum\HiatusCode;
use Domain\Student\ValueObject\HiatusImpact;

/** Starts a reviewed hiatus with its course and activity changes. */
final readonly class StartStudentHiatusCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public EntityId $student,
        public HiatusCode $code,
        public DateRange $dates,
        #[\SensitiveParameter] public string $note,
        public HiatusImpact $impact,
        #[\SensitiveParameter] public string $reviewToken,
    ) {
    }
}
