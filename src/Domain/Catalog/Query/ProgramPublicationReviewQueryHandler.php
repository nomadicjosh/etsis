<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\ProgramPublicationService;

/** The review only seals a proof for this actor; publishing re-checks every fact. */
final readonly class ProgramPublicationReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private ProgramPublicationService $programs,
    ) {
    }

    public function handle(ProgramPublicationReviewQuery|Query $query): array
    {
        /** @var ProgramPublicationReviewQuery $query */
        return $this->programs->review($query->program, $query->year, $query->reason);
    }
}
