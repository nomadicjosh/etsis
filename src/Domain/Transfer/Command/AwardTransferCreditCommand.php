<?php

declare(strict_types=1);

namespace Domain\Transfer\Command;

use Codefy\CommandBus\Command;
use Domain\Transfer\ValueObject\TransferAwardRequest;

/** Award transfer credit from a reviewed equivalency. */
final readonly class AwardTransferCreditCommand implements Command
{
    public function __construct(
        public TransferAwardRequest $request,
    ) {
    }
}
