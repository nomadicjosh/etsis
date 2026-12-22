<?php

declare(strict_types=1);

namespace Domain\Access\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Access\Service\AccessService;
use Domain\Access\AccessDefinition;

final readonly class CreatedAccessDefinitionQueryHandler implements QueryHandler
{
    public function __construct(private AccessService $service)
    {
    }

    public function handle(Query $query): array
    {
        if (!$query instanceof CreatedAccessDefinitionQuery) {
            throw new \InvalidArgumentException('Unexpected query.');
        }
        return self::serialize($this->service->created($query->kind, $query->id));
    }

    /** @return array{id: string, name: string, description: string, is_system: bool} */
    public static function serialize(AccessDefinition $definition): array
    {
        return ['id' => $definition->id->value, 'name' => $definition->name,
            'description' => $definition->description, 'is_system' => $definition->isSystem];
    }
}
