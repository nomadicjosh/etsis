<?php

declare(strict_types=1);

namespace Application\Provider\Context;

/** Support bounded context: binds the ports declared under Domain\Support. */
final class SupportServiceProvider extends ContextServiceProvider
{
    public function ports(): array
    {
        return [
            \Domain\Support\Repository\HistoryCheckRepository::class =>
                \Infrastructure\Persistence\Repository\SqlHistoryCheckRepository::class,
        ];
    }
}
