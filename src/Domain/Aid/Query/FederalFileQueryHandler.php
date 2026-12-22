<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\FederalExchangeService;

final readonly class FederalFileQueryHandler implements QueryHandler
{
    public function __construct(private FederalExchangeService $service)
    {
    }

    public function handle(FederalFileQuery|Query $query): array
    {
        /** @var FederalFileQuery $q */
        $q = $query;
        return $this->service->show($q->file, $q->before);
    }
}
