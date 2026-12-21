<?php

declare(strict_types=1);

namespace Domain\User\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\User\Service\InstitutionalOwnershipCorrectionService;

/** The service authorizes the reader and takes its locks. */
final readonly class ReviewInstitutionalOwnershipCorrectionQueryHandler implements QueryHandler
{
    public function __construct(private InstitutionalOwnershipCorrectionService $corrections)
    {
    }

    public function handle(ReviewInstitutionalOwnershipCorrectionQuery|Query $query): array
    {
        /** @var ReviewInstitutionalOwnershipCorrectionQuery $m */
        $m = $query;
        return $this->corrections->review(
            $m->source,
            $m->input,
            $m->reason,
        );
    }
}
