<?php

declare(strict_types=1);

namespace Domain\Finance\Command;

use Codefy\CommandBus\Command;
use DateTimeImmutable;
use Domain\Shared\ValueObject\EntityId;

/** Post a balanced journal; the operation is its identifier and a repeat keeps the original. */
final readonly class PostJournalCommand implements Command
{
    public function __construct(
        public EntityId $operation,
        public string $reference,
        public DateTimeImmutable $postedOn,
        public array $lines,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
