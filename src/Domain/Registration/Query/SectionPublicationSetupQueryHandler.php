<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\SectionPublicationWorkflow;

final readonly class SectionPublicationSetupQueryHandler implements QueryHandler
{
    public function __construct(private SectionPublicationWorkflow $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(SectionPublicationSetupQuery|Query $query): array
    {
        /** @var SectionPublicationSetupQuery $q */
        $q = $query;
        return $this->service->setup($q->section);
    }
}
