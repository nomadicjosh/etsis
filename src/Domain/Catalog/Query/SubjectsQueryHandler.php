<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\SubjectService;

final readonly class SubjectsQueryHandler implements QueryHandler
{
    public function __construct(private SubjectService $subjects)
    {
    }

    /** @return array<string, mixed> */
    public function handle(SubjectsQuery|Query $query): array
    {
        /** @var SubjectsQuery $query */
        return $this->subjects->page($query->search, $query->after);
    }
}
