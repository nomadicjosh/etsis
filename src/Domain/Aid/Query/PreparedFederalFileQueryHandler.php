<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\FederalExchangeService;

final readonly class PreparedFederalFileQueryHandler implements QueryHandler
{
    public function __construct(private FederalExchangeService $service)
    {
    }

    public function handle(PreparedFederalFileQuery|Query $query): array
    {
        /** @var PreparedFederalFileQuery $q */
        $q = $query;
        return $this->service->prepared(
            $q->student,
            $q->year,
            $q->awardVersion,
            $q->facts,
            $q->reason,
            $q->file,
            $q->document,
            $q->operation,
            $q->token,
        );
    }
}
