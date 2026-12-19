<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The store receipt of the change confirmed under a review proof. */
final readonly class GradingScaleConfirmationQuery implements Query
{
    public function __construct(
        public ?EntityId $program,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
