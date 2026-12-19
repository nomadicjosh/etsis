<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** This actor's accepted actions on one request, optionally matched to a submission being recovered. */
final readonly class ProfileUpdateRequestReceiptsQuery implements Query
{
    public function __construct(
        public ?EntityId $person,
        public EntityId $requestId,
        public bool $staff,
        public ?string $area,
        public ?string $action,
        public ?int $version,
        #[\SensitiveParameter] public ?string $message,
    ) {
    }
}
