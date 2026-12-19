<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\SectionAssistanceService;

final readonly class SectionAssistanceSuggestionQueryHandler implements QueryHandler
{
    public function __construct(private SectionAssistanceService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(SectionAssistanceSuggestionQuery|Query $query): array
    {
        /** @var SectionAssistanceSuggestionQuery $q */
        $q = $query;
        return $this->service->suggest($q->section, $q->consent, $q->revision);
    }
}
