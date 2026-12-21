<?php

declare(strict_types=1);

namespace Domain\Gradebook\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Gradebook\Service\GradeComparisonPolicyService;

final readonly class PublishGradeComparisonPolicyCommandHandler implements CommandHandler
{
    public function __construct(private GradeComparisonPolicyService $policies)
    {
    }

    public function handle(PublishGradeComparisonPolicyCommand|Command $command): void
    {
        /** @var PublishGradeComparisonPolicyCommand $m */
        $m = $command;
        $this->policies->publish($m->publication, $m->rules, $m->version, $m->reason, $m->token);
    }
}
