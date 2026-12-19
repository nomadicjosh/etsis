<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Registration\Service\SectionProgramPolicyService;

final readonly class SaveSectionProgramPolicyCommandHandler implements CommandHandler
{
    public function __construct(private SectionProgramPolicyService $service)
    {
    }

    public function handle(SaveSectionProgramPolicyCommand|Command $command): void
    {
        /** @var SaveSectionProgramPolicyCommand $c */
        $c = $command;
        $this->service->save($c->section, $c->programs, $c->revision, $c->requireCampus);
    }
}
