<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellPaidRevisionService;

final readonly class PellPaidRevisionContextQueryHandler implements QueryHandler
{
    public function __construct(private PellPaidRevisionService $service)
    {
    }

    public function handle(PellPaidRevisionContextQuery|Query $query): array
    {
        /** @var PellPaidRevisionContextQuery $q */
        $q = $query;
        return $this->service->context($q->student, $q->year);
    }
}
