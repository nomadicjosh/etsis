<?php

declare(strict_types=1);

namespace Domain\Catalog\ValueObject;

use Domain\Finance\ValueObject\Money;
use Domain\Registration\Enum\DeliveryMode;
use Domain\Registration\Section;
use Domain\Shared\ValueObject\EntityId;

/** One planned section, as staff entered it, validated as an inactive draft in its term. */
final readonly class DraftSection
{
    public Section $section;

    public function __construct(
        EntityId $term,
        EntityId $id,
        EntityId $courseId,
        ?EntityId $facultyUserId,
        string $code,
        int $capacity,
        bool $webRegistration,
        Money $fee,
        DeliveryMode $deliveryMode = DeliveryMode::Unspecified,
        int $minimumEnrollment = 0,
    ) {
        $this->section = new Section(
            $id,
            $courseId,
            $term,
            $facultyUserId,
            $code,
            $capacity,
            false,
            $webRegistration,
            $fee,
            $deliveryMode,
            minimumEnrollment: $minimumEnrollment,
        );
    }

    /** @param list<self> $sections */
    public static function plan(EntityId $term, array $sections): OfferingPlan
    {
        return new OfferingPlan($term, ...array_map(static fn(self $draft): Section => $draft->section, $sections));
    }
}
