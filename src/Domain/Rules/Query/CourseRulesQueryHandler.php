<?php

declare(strict_types=1);

namespace Domain\Rules\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Rules\Service\CourseRuleService;

final readonly class CourseRulesQueryHandler implements QueryHandler
{
    public function __construct(
        private CourseRuleService $rules,
    ) {
    }

    public function handle(CourseRulesQuery|Query $query): array
    {
        /** @var CourseRulesQuery $query */
        return $this->rules->page($query->search, $query->after);
    }
}
