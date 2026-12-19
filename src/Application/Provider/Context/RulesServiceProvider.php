<?php

declare(strict_types=1);

namespace Application\Provider\Context;

/** Rules bounded context: binds the ports declared under Domain\Rules. */
final class RulesServiceProvider extends ContextServiceProvider
{
    public function ports(): array
    {
        return [
            \Domain\Rules\Repository\RuleRepository::class =>
                \Infrastructure\Persistence\Repository\SqlRuleRepository::class,
            \Domain\Rules\Repository\CourseRuleRepository::class =>
                \Infrastructure\Persistence\Repository\SqlCourseRuleRepository::class,
        ];
    }
}
