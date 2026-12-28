<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\TaxFormFiguresService;

final readonly class TaxFilerQueryHandler implements QueryHandler
{
    public function __construct(private TaxFormFiguresService $figures)
    {
    }

    public function handle(TaxFilerQuery|Query $query): array
    {
        /** @var TaxFilerQuery $query */
        return $this->figures->filer();
    }
}
