<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\ProgramDiscoveryService;

/** Returns only a published, visible listing; anything else is not found. */
final readonly class ProgramListingQueryHandler implements QueryHandler
{
    public function __construct(
        private ProgramDiscoveryService $discovery,
    ) {
    }

    public function handle(ProgramListingQuery|Query $query): array
    {
        /** @var ProgramListingQuery $query */
        return $this->discovery->detail($query->program);
    }
}
