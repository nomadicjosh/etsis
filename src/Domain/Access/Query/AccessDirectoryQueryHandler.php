<?php

declare(strict_types=1);

namespace Domain\Access\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Access\Service\AccessService;

final readonly class AccessDirectoryQueryHandler implements QueryHandler
{
    public function __construct(private AccessService $service)
    {
    }

    public function handle(Query $query): array
    {
        if (!$query instanceof AccessDirectoryQuery) {
            throw new \InvalidArgumentException('Unexpected query.');
        }
        return $this->service->directory(
            $query->kind,
            $query->search,
            $query->after,
            $query->limit,
            $query->grant,
            $query->subject,
            $query->assignedOnly,
        );
    }
}
