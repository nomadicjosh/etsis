<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\FederalExchangeService;

final readonly class ConfirmedFederalFileActionQueryHandler implements QueryHandler
{
    public function __construct(private FederalExchangeService $service)
    {
    }

    public function handle(ConfirmedFederalFileActionQuery|Query $query): array
    {
        /** @var ConfirmedFederalFileActionQuery $q */
        $q = $query;
        return $this->service->confirmed($q->file, $q->version, $q->input, $q->reason, $q->operation, $q->token);
    }
}
