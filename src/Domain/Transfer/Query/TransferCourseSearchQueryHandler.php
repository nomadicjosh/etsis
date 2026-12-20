<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transfer\Service\TransferCourseService;

final readonly class TransferCourseSearchQueryHandler implements QueryHandler
{
    public function __construct(private TransferCourseService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(TransferCourseSearchQuery|Query $query): array
    {
        /** @var TransferCourseSearchQuery $query */
        return $this->service->search($query->student, $query->award, $query->search, $query->after);
    }
}
