<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Gradebook\Service\GradeComparisonPolicyService;

final readonly class GradeComparisonPolicyPublicationQueryHandler implements QueryHandler
{
    public function __construct(private GradeComparisonPolicyService $policies)
    {
    }

    /** @return array<string, mixed> */
    public function handle(GradeComparisonPolicyPublicationQuery|Query $query): array
    {
        /** @var GradeComparisonPolicyPublicationQuery $m */
        $m = $query;
        return $this->policies->published($m->publication, $m->rules, $m->version, $m->reason, $m->token);
    }
}
