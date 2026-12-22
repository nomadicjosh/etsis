<?php

declare(strict_types=1);

namespace Domain\Access\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Access\Service\AccessService;

final readonly class AccessAssignmentsQueryHandler implements QueryHandler
{
    public function __construct(private AccessService $service)
    {
    }

    public function handle(Query $query): array
    {
        if (!$query instanceof AccessAssignmentsQuery) {
            throw new \InvalidArgumentException('Unexpected query.');
        }
        return $this->service->assignments($query->kind, $query->subject, $query->after, $query->limit);
    }
}
