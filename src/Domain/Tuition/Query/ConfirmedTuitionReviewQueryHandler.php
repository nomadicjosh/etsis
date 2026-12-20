<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Tuition\Service\TuitionService;

final readonly class ConfirmedTuitionReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private TuitionService $service,
    ) {
    }

    public function handle(ConfirmedTuitionReviewQuery|Query $query): array
    {
        /** @var ConfirmedTuitionReviewQuery $query */
        return $this->service->confirmed($query->token);
    }
}
