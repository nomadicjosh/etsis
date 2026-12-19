<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\ProgramAssistanceService;

/** The preview sends nothing to the provider. */
final readonly class ProgramAssistancePreviewQueryHandler implements QueryHandler
{
    public function __construct(
        private ProgramAssistanceService $assistance,
    ) {
    }

    public function handle(ProgramAssistancePreviewQuery|Query $query): array
    {
        /** @var ProgramAssistancePreviewQuery $query */
        return $this->assistance->preview($query->program);
    }
}
