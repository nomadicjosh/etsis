<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\ProgramDiscoveryService;

/** Returns only published, visible listings. */
final readonly class ProgramListingsQueryHandler implements QueryHandler
{
    public function __construct(
        private ProgramDiscoveryService $discovery,
    ) {
    }

    public function handle(ProgramListingsQuery|Query $query): array
    {
        /** @var ProgramListingsQuery $query */
        return $this->discovery->page($query->search, $query->after);
    }
}
