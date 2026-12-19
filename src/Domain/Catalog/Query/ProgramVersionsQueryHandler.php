<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\ProgramPublicationService;

/** Curated publication history for catalog managers. */
final readonly class ProgramVersionsQueryHandler implements QueryHandler
{
    public function __construct(
        private ProgramPublicationService $programs,
    ) {
    }

    public function handle(ProgramVersionsQuery|Query $query): array
    {
        /** @var ProgramVersionsQuery $query */
        return $this->programs->versions($query->program, $query->cursor);
    }
}
