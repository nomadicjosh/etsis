<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The certification a confirmed review recorded, for the staff member who confirmed it; it records nothing. */
final readonly class StatementCertificationConfirmationQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public int $version,
        public ?EntityId $statement,
        public ?int $statementVersion,
        public string $action,
        #[\SensitiveParameter] public string $reason,
        public bool $attested,
        public EntityId $operation,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
