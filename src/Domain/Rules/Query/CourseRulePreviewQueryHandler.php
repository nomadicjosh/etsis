<?php

declare(strict_types=1);

namespace Domain\Rules\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Rules\Service\CourseRuleService;

final readonly class CourseRulePreviewQueryHandler implements QueryHandler
{
    public function __construct(
        private CourseRuleService $rules,
    ) {
    }

    public function handle(CourseRulePreviewQuery|Query $query): array
    {
        /** @var CourseRulePreviewQuery $query */
        return $this->rules->preview($query->tree, $query->publications);
    }
}
