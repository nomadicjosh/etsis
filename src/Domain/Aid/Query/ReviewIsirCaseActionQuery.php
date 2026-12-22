<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reviews an ISIR case action and issues its review proof. */
final readonly class ReviewIsirCaseActionQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public int $version,
        public string $action,
        #[\SensitiveParameter] public array $input,
        #[\SensitiveParameter] public string $reason,
        public bool $confirmed,
    ) {
    }
}
