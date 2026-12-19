<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The receipt of the review state change this actor recorded under the proof. */
final readonly class AdmissionReviewStateReceiptQuery implements Query
{
    public function __construct(
        public EntityId $application,
        #[\SensitiveParameter] public string $reviewToken,
    ) {
    }
}
