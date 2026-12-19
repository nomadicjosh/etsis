<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Registration\Service\SectionOfferingAmendmentService;

final readonly class AmendSectionOfferingCommandHandler implements CommandHandler
{
    public function __construct(private SectionOfferingAmendmentService $service)
    {
    }

    public function handle(AmendSectionOfferingCommand|Command $command): void
    {
        /** @var AmendSectionOfferingCommand $c */
        $c = $command;
        $this->service->commit($c->section, $c->token);
    }
}
