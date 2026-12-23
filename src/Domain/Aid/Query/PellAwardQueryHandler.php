<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellAwardService;

final readonly class PellAwardQueryHandler implements QueryHandler
{
    public function __construct(private PellAwardService $service)
    {
    }

    public function handle(PellAwardQuery|Query $query): array
    {
        /** @var PellAwardQuery $q */
        $q = $query;
        return $this->service->show(
            $q->student,
            $q->year,
            $q->mode,
            $q->version,
            $q->before,
        );
    }
}
