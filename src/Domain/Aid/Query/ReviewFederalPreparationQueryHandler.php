<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\FederalExchangeService;

final readonly class ReviewFederalPreparationQueryHandler implements QueryHandler
{
    public function __construct(private FederalExchangeService $service)
    {
    }

    public function handle(ReviewFederalPreparationQuery|Query $query): array
    {
        /** @var ReviewFederalPreparationQuery $q */
        $q = $query;
        return $this->service->stagedPrepare(
            $q->student,
            $q->year,
            $q->awardVersion,
            $q->facts,
            $q->reason,
            $q->file,
        );
    }
}
