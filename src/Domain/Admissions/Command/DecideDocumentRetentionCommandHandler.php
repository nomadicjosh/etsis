<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Admissions\Service\DocumentRetentionReview;

/** The service authorizes, rechecks, locks, records the decision, audits and commits. */
final readonly class DecideDocumentRetentionCommandHandler implements CommandHandler
{
    public function __construct(private DocumentRetentionReview $retention)
    {
    }

    public function handle(DecideDocumentRetentionCommand|Command $command): void
    {
        /** @var DecideDocumentRetentionCommand $m */
        $m = $command;
        $this->retention->confirm($m->queue, $m->version, $m->action, $m->reason, $m->operation, $m->token, $m->years);
    }
}
