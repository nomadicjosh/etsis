<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\ProgramDiscoveryService;

/** Read with the catalog and portal publishing permissions. */
final readonly class ProgramListingStateQueryHandler implements QueryHandler
{
    public function __construct(
        private ProgramDiscoveryService $discovery,
    ) {
    }

    public function handle(ProgramListingStateQuery|Query $query): array
    {
        /** @var ProgramListingStateQuery $query */
        return $this->discovery->current($query->program);
    }
}
