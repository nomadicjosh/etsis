<?php

declare(strict_types=1);

namespace Domain\HumanResources\Command;

use Codefy\CommandBus\Command;
use Domain\HumanResources\Enum\HrLibraryKind;
use Domain\Shared\ValueObject\EntityId;

/** Create or revise a pay grade or job definition; pay grades use the minimum and maximum. */
final readonly class SaveHrDefinitionCommand implements Command
{
    public function __construct(
        public HrLibraryKind $kind,
        public EntityId $id,
        public string $code,
        public string $title,
        public string $currency,
        public string $basis,
        public bool $active,
        public ?int $version,
        public ?int $minimumMinor = null,
        public ?int $maximumMinor = null,
        public ?EntityId $payGrade = null,
        public ?int $rateMinor = null,
        public ?int $weeklyMinutes = null,
    ) {
    }
}
