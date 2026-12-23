<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellRecipientCashService;

final readonly class PellCashReissueContextQueryHandler implements QueryHandler
{
    public function __construct(private PellRecipientCashService $service)
    {
    }

    public function handle(PellCashReissueContextQuery|Query $query): array
    {
        /** @var PellCashReissueContextQuery $m */
        $m = $query;
        return $this->service->reissueContext(
            $m->student,
            $m->year,
            $m->id
        );
    }
}
