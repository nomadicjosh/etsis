<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\ProgramSpecializationService;

/** Read with the catalog management permission. */
final readonly class ProgramSpecializationsQueryHandler implements QueryHandler
{
    public function __construct(
        private ProgramSpecializationService $specializations,
    ) {
    }

    public function handle(ProgramSpecializationsQuery|Query $query): array
    {
        /** @var ProgramSpecializationsQuery $query */
        return $this->specializations->page($query->program, $query->search, $query->after, $query->kind);
    }
}
