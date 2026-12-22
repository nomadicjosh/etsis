<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reviews an aid package action and seals the confirmation proof. */
final readonly class ReviewAidPackageActionQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public int $version,
        public string $action,
        #[\SensitiveParameter] public string $reason,
        public string $mode,
        public ?string $reference,
        public bool $eligible,
    ) {
    }

    public function __debugInfo(): array
    {
        return array_merge(get_object_vars($this), array_fill_keys(['reason'], '[redacted]'));
    }
}
