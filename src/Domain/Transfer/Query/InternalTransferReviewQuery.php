<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reviews a receiving decision and seals its proof; records nothing. */
final readonly class InternalTransferReviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        public string $action,
        /** @var array<string,mixed> */
        public array $request,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
