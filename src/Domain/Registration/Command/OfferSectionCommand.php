<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Domain\Finance\ValueObject\Money;
use Domain\Registration\Enum\DeliveryMode;
use Domain\Shared\ValueObject\EntityId;

/** Offer a section of a course under the identifier the caller chose. */
final readonly class OfferSectionCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public EntityId $course,
        public EntityId $term,
        public ?EntityId $faculty,
        public string $code,
        public int $capacity,
        public bool $webRegistration,
        public Money $fee,
        public DeliveryMode $deliveryMode,
        public int $minimumEnrollment = 0,
    ) {
    }
}
