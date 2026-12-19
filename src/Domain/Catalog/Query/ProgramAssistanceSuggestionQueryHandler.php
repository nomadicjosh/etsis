<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\ProgramAssistanceService;

/** Enforces role policy and explicit consent; only metadata is audited and the provider is configured without training. */
final readonly class ProgramAssistanceSuggestionQueryHandler implements QueryHandler
{
    public function __construct(
        private ProgramAssistanceService $assistance,
    ) {
    }

    public function handle(ProgramAssistanceSuggestionQuery|Query $query): array
    {
        /** @var ProgramAssistanceSuggestionQuery $query */
        return $this->assistance->suggest($query->program, $query->task, $query->consent, $query->revision);
    }
}
