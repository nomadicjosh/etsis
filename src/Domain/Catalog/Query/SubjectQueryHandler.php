<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\SubjectService;

final readonly class SubjectQueryHandler implements QueryHandler
{
    public function __construct(private SubjectService $subjects)
    {
    }

    /** @return array<string, mixed> */
    public function handle(SubjectQuery|Query $query): array
    {
        /** @var SubjectQuery $query */
        return $this->subjects->current($query->id, $query->code);
    }
}
