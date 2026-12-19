<?php

declare(strict_types=1);

namespace Domain\Admissions\ValueObject;

/** Largest sealed review token, in bytes, that each admissions confirmation accepts. */
final readonly class AdmissionReviewTokenLimits
{
    public const int OFFER = 600000;
    public const int WITHDRAWAL = 100000;
    public const int ENTRY_TERM = 100000;
}
