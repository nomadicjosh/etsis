<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\MatriculationService;

final readonly class MatriculationReviewQueryHandler implements QueryHandler
{
    public function __construct(private MatriculationService $matriculation)
    {
    }

    /** @return array<string,mixed> */
    public function handle(MatriculationReviewQuery|Query $query): array
    {
        /** @var MatriculationReviewQuery $query */
        return $this->matriculation->review($query->application, $query->reason);
    }
}
