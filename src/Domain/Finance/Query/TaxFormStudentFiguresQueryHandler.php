<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\TaxFormFiguresService;

final readonly class TaxFormStudentFiguresQueryHandler implements QueryHandler
{
    public function __construct(private TaxFormFiguresService $figures)
    {
    }

    public function handle(TaxFormStudentFiguresQuery|Query $query): array
    {
        /** @var TaxFormStudentFiguresQuery $query */
        return $this->figures->student($query->year, $query->student);
    }
}
