<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellPostingService;

final readonly class PellPostingContextQueryHandler implements QueryHandler
{
    public function __construct(private PellPostingService $service)
    {
    }

    public function handle(PellPostingContextQuery|Query $query): array
    {
        /** @var PellPostingContextQuery $q */
        $q = $query;
        return $this->service->context($q->student, $q->year);
    }
}
