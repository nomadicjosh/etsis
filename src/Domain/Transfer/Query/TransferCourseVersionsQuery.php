<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Course versions an equivalency may award. */
final readonly class TransferCourseVersionsQuery implements Query
{
    public function __construct(
        public EntityId $equivalency,
        public ?string $cursor = null,
    ) {
    }
}
