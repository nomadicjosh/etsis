<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\SectionOfferingAmendmentService;

final readonly class SectionSelectionHistoryQueryHandler implements QueryHandler
{
    public function __construct(private SectionOfferingAmendmentService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(SectionSelectionHistoryQuery|Query $query): array
    {
        /** @var SectionSelectionHistoryQuery $q */
        $q = $query;
        return $this->service->history($q->section, $q->cursor);
    }
}
