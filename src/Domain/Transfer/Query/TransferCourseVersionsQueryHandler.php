<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transfer\Service\TransferService;

final readonly class TransferCourseVersionsQueryHandler implements QueryHandler
{
    public function __construct(private TransferService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(TransferCourseVersionsQuery|Query $query): array
    {
        /** @var TransferCourseVersionsQuery $query */
        return $this->service->courseVersions($query->equivalency, $query->cursor);
    }
}
