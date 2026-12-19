<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Person\Service\PhotoImportService;

final readonly class StagedPhotoImportQueryHandler implements QueryHandler
{
    public function __construct(
        private PhotoImportService $imports,
    ) {
    }

    public function handle(StagedPhotoImportQuery|Query $query): array
    {
        /** @var StagedPhotoImportQuery $query */
        return $this->imports->staged($query->archive);
    }
}
