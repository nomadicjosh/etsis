<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A staged payment setup review and its confirmation proof, for the staff member who staged it. */
final readonly class StagedPaymentGatewaySetupReviewQuery implements Query
{
    public function __construct(
        public EntityId $review,
    ) {
    }
}
