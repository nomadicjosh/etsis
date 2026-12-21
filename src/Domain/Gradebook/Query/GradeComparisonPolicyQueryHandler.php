<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Gradebook\Service\GradeComparisonPolicyService;

final readonly class GradeComparisonPolicyQueryHandler implements QueryHandler
{
    public function __construct(private GradeComparisonPolicyService $policies)
    {
    }

    /** @return array<string, mixed> */
    public function handle(GradeComparisonPolicyQuery|Query $query): array
    {
        /** @var GradeComparisonPolicyQuery $m */
        $m = $query;
        return $this->policies->view();
    }
}
