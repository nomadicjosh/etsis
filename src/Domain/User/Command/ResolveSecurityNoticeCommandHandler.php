<?php

declare(strict_types=1);

namespace Domain\User\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\User\Service\AccountSecurityNoticeReview;

/** The service authorizes, validates the proof, locks, records the receipt, audits and commits. */
final readonly class ResolveSecurityNoticeCommandHandler implements CommandHandler
{
    public function __construct(private AccountSecurityNoticeReview $review)
    {
    }

    public function handle(ResolveSecurityNoticeCommand|Command $command): void
    {
        /** @var ResolveSecurityNoticeCommand $m */
        $m = $command;
        $this->review->confirm($m->notice, $m->version, $m->action, $m->reason, $m->operation, $m->token);
    }
}
