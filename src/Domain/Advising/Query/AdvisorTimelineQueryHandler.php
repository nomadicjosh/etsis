<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\AdvisorService;

final readonly class AdvisorTimelineQueryHandler implements QueryHandler
{
    public function __construct(private AdvisorService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AdvisorTimelineQuery|Query $query): array
    {
        /** @var AdvisorTimelineQuery $query */
        $q = $query;
        return $this->service->timeline($q->student, $q->pursuit, $q->cursor);
    }
}
