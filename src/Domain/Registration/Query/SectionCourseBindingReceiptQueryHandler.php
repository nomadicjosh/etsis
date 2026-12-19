<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\SectionCourseBindingService;

final readonly class SectionCourseBindingReceiptQueryHandler implements QueryHandler
{
    public function __construct(private SectionCourseBindingService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(SectionCourseBindingReceiptQuery|Query $query): array
    {
        /** @var SectionCourseBindingReceiptQuery $q */
        $q = $query;
        return $this->service->bound($q->section, $q->token);
    }
}
