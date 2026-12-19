<?php

declare(strict_types=1);

namespace Domain\Admissions\ValueObject;

/** The largest admissions document accepted, shared by upload parsing and the document policy. */
final readonly class AdmissionDocumentLimits
{
    public const int MAX_BYTES = 5242880;
}
