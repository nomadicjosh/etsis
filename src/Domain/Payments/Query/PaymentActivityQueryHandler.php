<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Payments\Service\CaptureActivity;

final readonly class PaymentActivityQueryHandler implements QueryHandler
{
    public function __construct(
        private CaptureActivity $activity,
    ) {
    }

    public function handle(PaymentActivityQuery|Query $query): array
    {
        /** @var PaymentActivityQuery $q */
        $q = $query;
        return $this->activity->show($q->kind, $q->target, $q->mode, $q->after);
    }
}
