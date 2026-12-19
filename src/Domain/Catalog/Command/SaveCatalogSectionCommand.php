<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Domain\Finance\ValueObject\Money;
use Domain\Registration\Enum\DeliveryMode;
use Domain\Shared\ValueObject\EntityId;

/** Save a section record; its course and term stay as recorded. */
final readonly class SaveCatalogSectionCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public ?EntityId $facultyUserId,
        public string $code,
        public int $capacity,
        public bool $active,
        public bool $webRegistration,
        public Money $fee,
        public DeliveryMode $deliveryMode,
        public int $minimumEnrollment,
        public string $revision,
    ) {
    }
}
