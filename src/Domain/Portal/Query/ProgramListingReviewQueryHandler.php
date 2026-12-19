<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\ProgramDiscoveryService;

/** The review only issues a proof for this actor; the commit re-checks every fact. */
final readonly class ProgramListingReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private ProgramDiscoveryService $discovery,
    ) {
    }

    public function handle(ProgramListingReviewQuery|Query $query): array
    {
        /** @var ProgramListingReviewQuery $query */
        return $this->discovery->review($query->program, $query->catalog, $query->visible, $query->expected);
    }
}
