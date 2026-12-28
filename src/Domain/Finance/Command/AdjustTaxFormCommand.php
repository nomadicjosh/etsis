<?php

declare(strict_types=1);

namespace Domain\Finance\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Record an IRS exception, or a half-time or graduate answer, for one student's 1098-T year. */
final readonly class AdjustTaxFormCommand implements Command
{
    public function __construct(
        public EntityId $student,
        public int $year,
        public int $sequence,
        public ?string $exclusion,
        public ?bool $halfTime,
        public ?bool $graduate,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
