<?php

declare(strict_types=1);

namespace Application\Provider\Context;

/** Transfer bounded context: binds the ports declared under Domain\Transfer. */
final class TransferServiceProvider extends ContextServiceProvider
{
    public function ports(): array
    {
        return [
            \Domain\Transfer\Repository\TransferCreditRepository::class =>
                \Infrastructure\Persistence\Repository\SqlTransferCreditRepository::class,
            \Domain\Transfer\Repository\TransferAwardRepository::class =>
                \Infrastructure\Persistence\Repository\SqlTransferAwardRepository::class,
            \Domain\Transfer\Repository\TransferCatalogRepository::class =>
                \Infrastructure\Persistence\Repository\SqlTransferCatalogRepository::class,
            \Domain\Transfer\Repository\TransferRepository::class =>
                \Infrastructure\Persistence\Repository\SqlTransferRepository::class,
        ];
    }
}
