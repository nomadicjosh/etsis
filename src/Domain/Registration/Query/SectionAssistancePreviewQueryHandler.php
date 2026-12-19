<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\SectionAssistanceService;

final readonly class SectionAssistancePreviewQueryHandler implements QueryHandler
{
    public function __construct(private SectionAssistanceService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(SectionAssistancePreviewQuery|Query $query): array
    {
        /** @var SectionAssistancePreviewQuery $q */
        $q = $query;
        return $this->service->preview($q->section);
    }
}
