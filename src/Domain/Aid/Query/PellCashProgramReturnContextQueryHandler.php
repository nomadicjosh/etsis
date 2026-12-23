<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellCashProgramReturnService;

final readonly class PellCashProgramReturnContextQueryHandler implements QueryHandler
{
    public function __construct(private PellCashProgramReturnService $service)
    {
    }

    public function handle(PellCashProgramReturnContextQuery|Query $query): array
    {
        /** @var PellCashProgramReturnContextQuery $m */
        $m = $query;
        return $this->service->context(
            $m->student,
            $m->year,
            $m->id
        );
    }
}
