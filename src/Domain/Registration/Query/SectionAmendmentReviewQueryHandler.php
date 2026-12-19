<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\SectionOfferingAmendmentService;

final readonly class SectionAmendmentReviewQueryHandler implements QueryHandler
{
    public function __construct(private SectionOfferingAmendmentService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(SectionAmendmentReviewQuery|Query $query): array
    {
        /** @var SectionAmendmentReviewQuery $q */
        $q = $query;
        return $this->service->review($q->section, $q->version, $q->reason);
    }
}
