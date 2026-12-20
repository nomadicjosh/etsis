<?php

declare(strict_types=1);

namespace Domain\Payments\Command;

use Codefy\CommandBus\Command;
use Domain\Payments\ValueObject\ReceiptChoice;

/** Stage and open the payer session's checkout. */
final readonly class StartPayerCheckoutCommand implements Command
{
    public function __construct(
        #[\SensitiveParameter] public string $cookie,
        public int $amountMinor,
        public ReceiptChoice $receipts,
        public ?string $collection = null,
    ) {
    }
}
