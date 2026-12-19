<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Gradebook\Service\GradingScaleService;

final readonly class GradingScaleReviewQueryHandler implements QueryHandler
{
    public function __construct(private GradingScaleService $scales)
    {
    }

    /** @return array<string, mixed> */
    public function handle(GradingScaleReviewQuery|Query $query): array
    {
        /** @var GradingScaleReviewQuery $query */
        return $this->scales->review($query->program, $query->definition, $query->reason, $query->revision);
    }
}
