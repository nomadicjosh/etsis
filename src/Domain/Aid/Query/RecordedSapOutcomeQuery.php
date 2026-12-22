<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The receipt of an accepted SAP outcome action, read without recording anything. */
final readonly class RecordedSapOutcomeQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public int $version,
        public EntityId $student,
        #[\SensitiveParameter] public array $input,
        #[\SensitiveParameter] public string $reason,
        public EntityId $operation,
        #[\SensitiveParameter] public string $token,
        public string $mode,
    ) {
    }
}
