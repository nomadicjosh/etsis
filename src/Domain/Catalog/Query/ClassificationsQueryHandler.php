<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\ClassificationService;

final readonly class ClassificationsQueryHandler implements QueryHandler
{
    public function __construct(private ClassificationService $classifications)
    {
    }

    /** @return array<string, mixed> */
    public function handle(ClassificationsQuery|Query $query): array
    {
        /** @var ClassificationsQuery $query */
        return $this->classifications->page($query->kind, $query->search, $query->after);
    }
}
