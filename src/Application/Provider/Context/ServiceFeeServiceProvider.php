<?php

declare(strict_types=1);

namespace Application\Provider\Context;

/** ServiceFee bounded context: binds the ports declared under Domain\ServiceFee. */
final class ServiceFeeServiceProvider extends ContextServiceProvider
{
    public function ports(): array
    {
        return [
            \Domain\ServiceFee\Repository\ServiceFeeRepository::class =>
                \Infrastructure\Persistence\Repository\SqlServiceFeeRepository::class,
        ];
    }

    protected function wire(): void
    {
        // Finance records account credit moved from a paid fee; this context supplies its meaning.
        \Domain\ServiceFee\Finance\ServiceFeeAccountSources::install();
    }
}
