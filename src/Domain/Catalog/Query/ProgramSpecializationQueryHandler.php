<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\ProgramSpecializationService;

/** Read with the catalog management permission. */
final readonly class ProgramSpecializationQueryHandler implements QueryHandler
{
    public function __construct(
        private ProgramSpecializationService $specializations,
    ) {
    }

    public function handle(ProgramSpecializationQuery|Query $query): array
    {
        /** @var ProgramSpecializationQuery $query */
        return $this->specializations->get($query->program, $query->id);
    }
}
