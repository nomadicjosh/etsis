<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\ApplicantApplicationHistoryService;

final readonly class ApplicantApplicationHistoryQueryHandler implements QueryHandler
{
    public function __construct(private ApplicantApplicationHistoryService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(ApplicantApplicationHistoryQuery|Query $query): array
    {
        /** @var ApplicantApplicationHistoryQuery $m */
        $m = $query;
        return $this->service->page($m->application, $m->cursor);
    }
}
