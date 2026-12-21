<?php

declare(strict_types=1);

namespace Domain\User\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\User\Service\InstitutionalOwnershipCorrectionService;

/** The service authorizes the reader and takes its locks. */
final readonly class InstitutionalOwnershipCorrectionContextQueryHandler implements QueryHandler
{
    public function __construct(private InstitutionalOwnershipCorrectionService $corrections)
    {
    }

    public function handle(InstitutionalOwnershipCorrectionContextQuery|Query $query): array
    {
        /** @var InstitutionalOwnershipCorrectionContextQuery $m */
        $m = $query;
        return $this->corrections->context(
            $m->source,
        );
    }
}
