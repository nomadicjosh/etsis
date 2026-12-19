<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The receipt of the program correction this actor recorded under the proof. */
final readonly class AdmissionProgramCorrectionReceiptQuery implements Query
{
    public function __construct(
        public EntityId $application,
        #[\SensitiveParameter] public string $reviewToken,
    ) {
    }
}
