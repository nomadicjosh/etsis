<?php

declare(strict_types=1);

namespace Application\Provider\Context;

/** Tuition bounded context: binds the ports declared under Domain\Tuition. */
final class TuitionServiceProvider extends ContextServiceProvider
{
    public function ports(): array
    {
        return [
            \Domain\Tuition\Repository\PaymentPlanRepository::class =>
                \Infrastructure\Persistence\Repository\SqlPaymentPlanRepository::class,
            \Domain\Tuition\Repository\RefundRepository::class =>
                \Infrastructure\Persistence\Repository\SqlRefundRepository::class,
            \Domain\Tuition\Repository\TuitionRepository::class =>
                \Infrastructure\Persistence\Repository\SqlTuitionRepository::class,
        ];
    }
}
