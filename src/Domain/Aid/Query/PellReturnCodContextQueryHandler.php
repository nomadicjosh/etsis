<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellReturnCodService;

final readonly class PellReturnCodContextQueryHandler implements QueryHandler
{
    public function __construct(private PellReturnCodService $service)
    {
    }

    public function handle(PellReturnCodContextQuery|Query $query): array
    {
        /** @var PellReturnCodContextQuery $m */
        $m = $query;
        return $this->service->context(
            $m->student,
            $m->year,
            $m->payment,
            $m->return
        );
    }
}
