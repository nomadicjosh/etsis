<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Gradebook\Service\GradingScaleService;

final readonly class GradingScaleQueryHandler implements QueryHandler
{
    public function __construct(private GradingScaleService $scales)
    {
    }

    /** @return array<string, mixed> */
    public function handle(GradingScaleQuery|Query $query): array
    {
        /** @var GradingScaleQuery $query */
        return $this->scales->view($query->program);
    }
}
