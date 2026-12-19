<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Registration\Service\CourseAuditingPolicyService;

final readonly class SaveCourseAuditingPolicyCommandHandler implements CommandHandler
{
    public function __construct(private CourseAuditingPolicyService $service)
    {
    }

    public function handle(SaveCourseAuditingPolicyCommand|Command $command): void
    {
        /** @var SaveCourseAuditingPolicyCommand $c */
        $c = $command;
        $this->service->save($c->section, $c->policy, $c->revision);
    }
}
