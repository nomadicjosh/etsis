<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellAwardService;

final readonly class PellAwardContextQueryHandler implements QueryHandler
{
    public function __construct(private PellAwardService $service)
    {
    }

    public function handle(PellAwardContextQuery|Query $query): array
    {
        /** @var PellAwardContextQuery $q */
        $q = $query;
        return $this->service->context($q->student, $q->year);
    }
}
