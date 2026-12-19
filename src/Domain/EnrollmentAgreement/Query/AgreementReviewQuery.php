<?php

declare(strict_types=1);

namespace Domain\EnrollmentAgreement\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reviews an agreement action and issues the proof that confirmation requires; records nothing. */
final readonly class AgreementReviewQuery implements Query
{
    public function __construct(
        public string $action,
        public ?EntityId $agreement,
        public int $version,
        #[\SensitiveParameter] public array $input,
        #[\SensitiveParameter] public ?string $reason,
        public string $mode,
    ) {
    }
}
