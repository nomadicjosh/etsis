<?php

declare(strict_types=1);

namespace Domain\Admissions\Service;

final readonly class AdmissionDocumentPolicy
{
    public const int MAX_PER_APPLICATION = 20;
    public const int MAX_PER_PERSON = 50;
    public const int MAX_BYTES = \Domain\Admissions\ValueObject\AdmissionDocumentLimits::MAX_BYTES;
    public function __construct(public bool $enabled, public int $retentionDays, public bool $scannerReviewed = false)
    {
    }
    public function acceptsUploads(): bool
    {
        return $this->enabled && $this->scannerReviewed && $this->retentionDays >= 1 && $this->retentionDays <= 3650;
    }
}
