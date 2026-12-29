<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\SectionInstructorService;

final readonly class SectionInstructorsQueryHandler implements QueryHandler
{
    public function __construct(private SectionInstructorService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(SectionInstructorsQuery|Query $query): array
    {
        /** @var SectionInstructorsQuery $q */
        $q = $query;
        return $this->service->view($q->section);
    }
}
