<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\TaxFormFiguresService;

final readonly class TaxFormCopyQueryHandler implements QueryHandler
{
    public function __construct(private TaxFormFiguresService $figures)
    {
    }

    public function handle(TaxFormCopyQuery|Query $query): array
    {
        /** @var TaxFormCopyQuery $query */
        return $this->figures->copy($query->year, $query->student);
    }
}
