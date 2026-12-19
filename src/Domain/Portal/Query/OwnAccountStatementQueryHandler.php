<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\CampusService;

final readonly class OwnAccountStatementQueryHandler implements QueryHandler
{
    public function __construct(
        private CampusService $campus,
    ) {
    }

    public function handle(OwnAccountStatementQuery|Query $query): array
    {
        /** @var OwnAccountStatementQuery $query */
        return $this->campus->statement($query->account);
    }
}
