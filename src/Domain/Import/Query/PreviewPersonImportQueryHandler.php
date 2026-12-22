<?php

declare(strict_types=1);

namespace Domain\Import\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Import\Service\PersonImportService;

final readonly class PreviewPersonImportQueryHandler implements QueryHandler
{
    public function __construct(
        private PersonImportService $people,
    ) {
    }

    public function handle(PreviewPersonImportQuery|Query $query): array
    {
        /** @var PreviewPersonImportQuery $query */
        return $this->people->analyze($query->csv, $query->mapping, $query->delimiter, $query->reason);
    }
}
