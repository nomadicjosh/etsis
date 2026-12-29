<?php

declare(strict_types=1);

namespace Domain\Import\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Import\Service\MappedImportService;

final readonly class PreviewMappedImportQueryHandler implements QueryHandler
{
    public function __construct(
        private MappedImportService $imports,
    ) {
    }

    public function handle(PreviewMappedImportQuery|Query $query): array
    {
        /** @var PreviewMappedImportQuery $query */
        return $this->imports->preview(
            $query->source,
            $query->csv,
            $query->mapping,
            $query->delimiter,
            $query->choices,
            $query->target,
            $query->mode,
        );
    }
}
