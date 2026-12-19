<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Registration\Service\SectionMeetingPlanService;

final readonly class PublishSectionMeetingPlanCommandHandler implements CommandHandler
{
    public function __construct(private SectionMeetingPlanService $service)
    {
    }

    public function handle(PublishSectionMeetingPlanCommand|Command $command): void
    {
        /** @var PublishSectionMeetingPlanCommand $c */
        $c = $command;
        $this->service->publish($c->section, $c->token);
    }
}
