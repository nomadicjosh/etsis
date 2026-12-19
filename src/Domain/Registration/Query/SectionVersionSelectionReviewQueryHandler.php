<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\SectionPublicationService;

final readonly class SectionVersionSelectionReviewQueryHandler implements QueryHandler
{
    public function __construct(private SectionPublicationService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(SectionVersionSelectionReviewQuery|Query $query): array
    {
        /** @var SectionVersionSelectionReviewQuery $q */
        $q = $query;
        return $this->service->reviewSelection($q->section, $q->version, $q->reason);
    }
}
