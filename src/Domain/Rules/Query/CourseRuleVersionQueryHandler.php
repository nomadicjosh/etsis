<?php

declare(strict_types=1);

namespace Domain\Rules\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Rules\Service\CourseRuleService;

final readonly class CourseRuleVersionQueryHandler implements QueryHandler
{
    public function __construct(
        private CourseRuleService $rules,
    ) {
    }

    public function handle(CourseRuleVersionQuery|Query $query): array
    {
        /** @var CourseRuleVersionQuery $query */
        return $this->rules->get($query->version);
    }
}
