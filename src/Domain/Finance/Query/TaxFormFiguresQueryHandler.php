<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\TaxFormFiguresService;

final readonly class TaxFormFiguresQueryHandler implements QueryHandler
{
    public function __construct(private TaxFormFiguresService $figures)
    {
    }

    public function handle(TaxFormFiguresQuery|Query $query): array
    {
        /** @var TaxFormFiguresQuery $query */
        return $this->figures->page($query->year, $query->after);
    }
}
