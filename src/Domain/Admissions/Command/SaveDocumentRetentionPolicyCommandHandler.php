<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Admissions\Service\DocumentRetentionReview;

/** The service authorizes, locks, audits and commits. */
final readonly class SaveDocumentRetentionPolicyCommandHandler implements CommandHandler
{
    public function __construct(private DocumentRetentionReview $retention)
    {
    }

    public function handle(SaveDocumentRetentionPolicyCommand|Command $command): void
    {
        /** @var SaveDocumentRetentionPolicyCommand $m */
        $m = $command;
        $this->retention->savePolicy($m->applicantYears, $m->studentYears, $m->version);
    }
}
