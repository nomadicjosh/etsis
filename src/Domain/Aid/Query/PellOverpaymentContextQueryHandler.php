<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellOverpaymentService;

final readonly class PellOverpaymentContextQueryHandler implements QueryHandler
{
    public function __construct(private PellOverpaymentService $service)
    {
    }

    public function handle(PellOverpaymentContextQuery|Query $query): array
    {
        /** @var PellOverpaymentContextQuery $q */
        $q = $query;
        return $this->service->context($q->student, $q->year);
    }
}
