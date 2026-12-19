<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Gradebook\Service\GradingScaleService;

final readonly class GradingScaleConfirmationQueryHandler implements QueryHandler
{
    public function __construct(private GradingScaleService $scales)
    {
    }

    /** @return array<string, mixed> */
    public function handle(GradingScaleConfirmationQuery|Query $query): array
    {
        /** @var GradingScaleConfirmationQuery $query */
        return $this->scales->confirmation($query->program, $query->token);
    }
}
