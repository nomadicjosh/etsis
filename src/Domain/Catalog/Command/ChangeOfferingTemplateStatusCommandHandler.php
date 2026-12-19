<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Catalog\Service\OfferingTemplateService;

final readonly class ChangeOfferingTemplateStatusCommandHandler implements CommandHandler
{
    public function __construct(private OfferingTemplateService $service)
    {
    }

    public function handle(ChangeOfferingTemplateStatusCommand|Command $command): void
    {
        /** @var ChangeOfferingTemplateStatusCommand $c */
        $c = $command;
        $this->service->status($c->template, $c->operation, $c->version, $c->active, $c->note);
    }
}
