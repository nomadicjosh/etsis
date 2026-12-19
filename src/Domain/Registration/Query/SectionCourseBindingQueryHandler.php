<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\SectionCourseBindingService;

final readonly class SectionCourseBindingQueryHandler implements QueryHandler
{
    public function __construct(private SectionCourseBindingService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(SectionCourseBindingQuery|Query $query): array
    {
        /** @var SectionCourseBindingQuery $q */
        $q = $query;
        return $this->service->show($q->section, $q->cursor);
    }
}
