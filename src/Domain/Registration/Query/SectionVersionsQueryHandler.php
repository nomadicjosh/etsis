<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\SectionPublicationService;

final readonly class SectionVersionsQueryHandler implements QueryHandler
{
    public function __construct(private SectionPublicationService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(SectionVersionsQuery|Query $query): array
    {
        /** @var SectionVersionsQuery $q */
        $q = $query;
        return $this->service->versions($q->section, $q->cursor);
    }
}
