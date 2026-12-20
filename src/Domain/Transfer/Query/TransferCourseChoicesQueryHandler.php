<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transfer\Service\TransferCourseService;

final readonly class TransferCourseChoicesQueryHandler implements QueryHandler
{
    public function __construct(private TransferCourseService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(TransferCourseChoicesQuery|Query $query): array
    {
        /** @var TransferCourseChoicesQuery $query */
        return $this->service->choices($query->student, $query->award, $query->cursor, $query->course);
    }
}
