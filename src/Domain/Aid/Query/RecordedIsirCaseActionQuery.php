<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The receipt of an accepted ISIR case action, read without recording anything. */
final readonly class RecordedIsirCaseActionQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public int $version,
        public string $action,
        #[\SensitiveParameter] public array $input,
        #[\SensitiveParameter] public string $reason,
        public bool $confirmed,
        public EntityId $operation,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
