<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\SectionContactHoursService;

final readonly class SectionContactHoursQueryHandler implements QueryHandler
{
    public function __construct(private SectionContactHoursService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(SectionContactHoursQuery|Query $query): array
    {
        /** @var SectionContactHoursQuery $q */
        $q = $query;
        return $this->service->view($q->section);
    }
}
