<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Registration\ValueObject\DropWindows;
use Domain\Shared\ValueObject\EntityId;

/** Reviews a drop policy publication and seals its proof; nothing is recorded. */
final readonly class DropPolicyReviewQuery implements Query
{
    public function __construct(
        public EntityId $term,
        public int $version,
        public DropWindows $windows,
        #[\SensitiveParameter] public string $reason,
        public ?EntityId $section = null,
        public ?string $grace = null,
        public bool $inherit = false,
    ) {
    }
}
