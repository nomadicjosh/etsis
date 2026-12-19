<?php

declare(strict_types=1);

namespace Application\Provider\Context;

/** Office bounded context: binds the ports declared under Domain\Office. */
final class OfficeServiceProvider extends ContextServiceProvider
{
    public function ports(): array
    {
        return [
            \Domain\Office\Repository\OfficeRepository::class =>
                \Infrastructure\Persistence\Repository\SqlOfficeRepository::class,
        ];
    }
}
