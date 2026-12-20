<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The recorded receipt of a refund policy or assignment operation. */
final readonly class RefundSettingReceiptQuery implements Query
{
    public function __construct(
        public EntityId $operation,
        public ?string $scope = null,
        public ?EntityId $scopeId = null,
    ) {
    }
}
