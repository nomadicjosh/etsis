<?php

declare(strict_types=1);

namespace Domain\Tuition\Command;

use Codefy\CommandBus\Command;

/** Record the reviewed refund policy, assignment or case decision. */
final readonly class ConfirmRefundReviewCommand implements Command
{
    public function __construct(
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
