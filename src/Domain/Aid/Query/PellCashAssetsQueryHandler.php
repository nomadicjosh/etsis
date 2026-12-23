<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellRecipientCashService;

final readonly class PellCashAssetsQueryHandler implements QueryHandler
{
    public function __construct(private PellRecipientCashService $service)
    {
    }

    public function handle(PellCashAssetsQuery|Query $query): array
    {
        /** @var PellCashAssetsQuery $m */
        $m = $query;
        return $this->service->assets(
            $m->student,
            $m->after
        );
    }
}
