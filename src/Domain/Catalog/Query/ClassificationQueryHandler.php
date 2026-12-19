<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\ClassificationService;

final readonly class ClassificationQueryHandler implements QueryHandler
{
    public function __construct(private ClassificationService $classifications)
    {
    }

    /** @return array<string, mixed> */
    public function handle(ClassificationQuery|Query $query): array
    {
        /** @var ClassificationQuery $query */
        return $this->classifications->classification($query->kind, $query->id);
    }
}
