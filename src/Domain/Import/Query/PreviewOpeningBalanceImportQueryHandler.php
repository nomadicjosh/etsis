<?php

declare(strict_types=1);

namespace Domain\Import\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Import\Service\OpeningBalanceImportService;

final readonly class PreviewOpeningBalanceImportQueryHandler implements QueryHandler
{
    public function __construct(
        private OpeningBalanceImportService $balances,
    ) {
    }

    public function handle(PreviewOpeningBalanceImportQuery|Query $query): array
    {
        /** @var PreviewOpeningBalanceImportQuery $query */
        return $this->balances->preview($query->request);
    }
}
