<?php

declare(strict_types=1);

namespace Domain\Access\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Access\Service\AccessService;

final readonly class AccessDefinitionsQueryHandler implements QueryHandler
{
    public function __construct(private AccessService $service)
    {
    }

    public function handle(Query $query): array
    {
        if (!$query instanceof AccessDefinitionsQuery) {
            throw new \InvalidArgumentException('Unexpected query.');
        }
        return array_map(
            CreatedAccessDefinitionQueryHandler::serialize(...),
            $this->service->definitions($query->kind, $query->after, $query->limit),
        );
    }
}
