<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\ProgramDiscoveryService;

/** Read with the catalog and portal publishing permissions. */
final readonly class ProgramListingChoicesQueryHandler implements QueryHandler
{
    public function __construct(
        private ProgramDiscoveryService $discovery,
    ) {
    }

    public function handle(ProgramListingChoicesQuery|Query $query): array
    {
        /** @var ProgramListingChoicesQuery $query */
        return $this->discovery->choices($query->program, $query->after);
    }
}
