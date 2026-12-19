<?php

declare(strict_types=1);

namespace Domain\Rules\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Rules\Service\CourseRuleService;

final readonly class SaveCourseRuleCommandHandler implements CommandHandler
{
    public function __construct(
        private CourseRuleService $rules,
    ) {
    }

    public function handle(SaveCourseRuleCommand|Command $command): void
    {
        /** @var SaveCourseRuleCommand $command */
        $this->rules->save(
            $command->rule,
            $command->expectedRevision,
            $command->code,
            $command->title,
            $command->tree,
            $command->version,
        );
    }
}
