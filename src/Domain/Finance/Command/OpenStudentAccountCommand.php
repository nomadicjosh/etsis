<?php

declare(strict_types=1);

namespace Domain\Finance\Command;

use Codefy\CommandBus\Command;
use Domain\Finance\ValueObject\AccountId;
use Domain\Shared\ValueObject\EntityId;

/** Open a student billing account under the identifier the caller chose. */
final readonly class OpenStudentAccountCommand implements Command
{
    public function __construct(
        public AccountId $id,
        public EntityId $student,
        public EntityId $term,
        public string $currency,
    ) {
    }
}
