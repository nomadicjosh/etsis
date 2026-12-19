<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Person\Service\PhotoImportService;

final readonly class PhotoImportPlanQueryHandler implements QueryHandler
{
    public function __construct(
        private PhotoImportService $imports,
    ) {
    }

    public function handle(PhotoImportPlanQuery|Query $query): array
    {
        /** @var PhotoImportPlanQuery $query */
        return $this->imports->plan($query->bytes, $query->filename, $query->match, $query->reason);
    }
}
