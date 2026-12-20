<?php

declare(strict_types=1);

namespace Domain\Payments\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Confirm a reviewed statement certification or reopening. */
final readonly class CertifyStatementCommand implements Command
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
