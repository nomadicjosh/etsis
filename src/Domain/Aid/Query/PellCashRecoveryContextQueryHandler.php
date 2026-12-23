<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellCashRestorationService;

final readonly class PellCashRecoveryContextQueryHandler implements QueryHandler
{
    public function __construct(private PellCashRestorationService $service)
    {
    }

    public function handle(PellCashRecoveryContextQuery|Query $query): array
    {
        /** @var PellCashRecoveryContextQuery $m */
        $m = $query;
        return $this->service->context(
            $m->student,
            $m->year,
            $m->id,
            $m->kind
        );
    }
}
