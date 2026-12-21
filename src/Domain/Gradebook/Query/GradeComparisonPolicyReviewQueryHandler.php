<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Gradebook\Service\GradeComparisonPolicyService;

final readonly class GradeComparisonPolicyReviewQueryHandler implements QueryHandler
{
    public function __construct(private GradeComparisonPolicyService $policies)
    {
    }

    /** @return array<string, mixed> */
    public function handle(GradeComparisonPolicyReviewQuery|Query $query): array
    {
        /** @var GradeComparisonPolicyReviewQuery $m */
        $m = $query;
        return $this->policies->review($m->rules, $m->version, $m->reason);
    }
}
