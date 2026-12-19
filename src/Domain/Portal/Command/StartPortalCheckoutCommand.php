<?php

declare(strict_types=1);

namespace Domain\Portal\Command;

use Codefy\CommandBus\Command;
use Domain\Payments\ValueObject\ReceiptChoice;
use Domain\Shared\ValueObject\EntityId;

/** Stage the owner's checkout under the browser's payment id, or rejoin the same pending attempt. */
final readonly class StartPortalCheckoutCommand implements Command
{
    public function __construct(
        public EntityId $payment,
        public EntityId $account,
        public int $amountMinor,
        public ReceiptChoice $receipts,
        public ?string $collection = null,
    ) {
    }
}
