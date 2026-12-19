<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\ProgramPublicationService;

/** Drafts are read with the catalog management permission. */
final readonly class ProgramDraftQueryHandler implements QueryHandler
{
    public function __construct(
        private ProgramPublicationService $programs,
    ) {
    }

    public function handle(ProgramDraftQuery|Query $query): array
    {
        /** @var ProgramDraftQuery $query */
        return $this->programs->draft($query->program);
    }
}
