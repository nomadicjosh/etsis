<?php

declare(strict_types=1);

namespace Domain\User\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\User\Service\InstitutionalOwnershipCorrectionService;

/** The service authorizes the reader and takes its locks. */
final readonly class CorrectedInstitutionalOwnershipQueryHandler implements QueryHandler
{
    public function __construct(private InstitutionalOwnershipCorrectionService $corrections)
    {
    }

    public function handle(CorrectedInstitutionalOwnershipQuery|Query $query): array
    {
        /** @var CorrectedInstitutionalOwnershipQuery $m */
        $m = $query;
        return $this->corrections->confirmed(
            $m->source,
            $m->input,
            $m->reason,
            $m->operation,
            $m->token,
        );
    }
}
