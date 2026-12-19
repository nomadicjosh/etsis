<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\SectionClassificationService;

final readonly class SectionClassificationsQueryHandler implements QueryHandler
{
    public function __construct(private SectionClassificationService $sections)
    {
    }

    /** @return array<string, mixed> */
    public function handle(SectionClassificationsQuery|Query $query): array
    {
        /** @var SectionClassificationsQuery $query */
        return $this->sections->show($query->section);
    }
}
