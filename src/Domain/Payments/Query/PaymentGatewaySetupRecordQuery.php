<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One payment setup record, presented without credentials. */
final readonly class PaymentGatewaySetupRecordQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
