<?php

declare(strict_types=1);

namespace Domain\Rules\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Rules\Service\CourseRuleService;

final readonly class CourseRuleVersionsQueryHandler implements QueryHandler
{
    public function __construct(
        private CourseRuleService $rules,
    ) {
    }

    public function handle(CourseRuleVersionsQuery|Query $query): array
    {
        /** @var CourseRuleVersionsQuery $query */
        return $this->rules->versions($query->rule, $query->before);
    }
}
