<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\FederalExchangeService;
use Domain\Aid\ValueObject\FederalFile;

final readonly class FederalFileDownloadQueryHandler implements QueryHandler
{
    public function __construct(private FederalExchangeService $service)
    {
    }

    public function handle(FederalFileDownloadQuery|Query $query): FederalFile
    {
        /** @var FederalFileDownloadQuery $q */
        $q = $query;
        return $this->service->download($q->file);
    }
}
