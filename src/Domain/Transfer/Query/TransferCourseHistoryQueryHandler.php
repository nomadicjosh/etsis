<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transfer\Service\TransferCourseService;

final readonly class TransferCourseHistoryQueryHandler implements QueryHandler
{
    public function __construct(private TransferCourseService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(TransferCourseHistoryQuery|Query $query): array
    {
        /** @var TransferCourseHistoryQuery $query */
        return $this->service->history($query->student, $query->award, $query->cursor);
    }
}
