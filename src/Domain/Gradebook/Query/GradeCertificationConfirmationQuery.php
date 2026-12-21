<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The result of a class certification confirmed under this review. */
final readonly class GradeCertificationConfirmationQuery implements Query
{
    public function __construct(
        public EntityId $section,
        public EntityId $operation,
        public string $revision,
        public int $expectedVersion,
        #[\SensitiveParameter] public string $reason,
        public bool $acknowledged,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
