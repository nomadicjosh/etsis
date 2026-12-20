<?php

declare(strict_types=1);

namespace Domain\Finance\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Records a finance review decision. */
final readonly class ChangeFinancialReviewCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public EntityId $operation,
        public int $version,
        public string $action,
        #[\SensitiveParameter] public string $note,
        public array $postings = [],
    ) {
    }
}
