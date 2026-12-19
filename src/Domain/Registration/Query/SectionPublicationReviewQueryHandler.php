<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\SectionPublicationWorkflow;

final readonly class SectionPublicationReviewQueryHandler implements QueryHandler
{
    public function __construct(private SectionPublicationWorkflow $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(SectionPublicationReviewQuery|Query $query): array
    {
        /** @var SectionPublicationReviewQuery $q */
        $q = $query;
        return $this->service->review($q->section, $q->startsOn, $q->endsOn, $q->reason, $q->createInMoodle);
    }
}
