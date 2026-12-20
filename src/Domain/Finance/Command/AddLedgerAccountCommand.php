<?php

declare(strict_types=1);

namespace Domain\Finance\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Add a ledger account under the identifier the caller chose. */
final readonly class AddLedgerAccountCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public string $code,
        public string $title,
        public string $currency,
        public ?string $kind,
    ) {
    }
}
