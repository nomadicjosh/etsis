<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Gradebook\Service\GradeComparisonPolicyService;

final readonly class GradeComparisonPolicyReceiptQueryHandler implements QueryHandler
{
    public function __construct(private GradeComparisonPolicyService $policies)
    {
    }

    /** @return array<string, mixed> */
    public function handle(GradeComparisonPolicyReceiptQuery|Query $query): array
    {
        /** @var GradeComparisonPolicyReceiptQuery $m */
        $m = $query;
        return $this->policies->receipt($m->publication);
    }
}
