<?php

declare(strict_types=1);

namespace Application\Provider\Context;

/** Payments bounded context: binds the ports declared under Domain\Payments. */
final class PaymentsServiceProvider extends ContextServiceProvider
{
    public function ports(): array
    {
        return [
            \Domain\Payments\Service\GatewayClient::class => \Infrastructure\Payments\StripeGatewayClient::class,
            \Domain\Payments\Service\GatewayPolicy::class => \Infrastructure\Payments\ConfiguredGatewayPolicy::class,
            \Domain\Payments\Repository\GatewayRepository::class =>
                \Infrastructure\Persistence\Repository\SqlGatewayRepository::class,
            \Domain\Payments\Repository\SettlementRepository::class =>
                \Infrastructure\Persistence\Repository\SqlSettlementRepository::class,
            \Domain\Payments\Repository\ProcessorStatementRepository::class =>
                \Infrastructure\Persistence\Repository\SqlProcessorStatementRepository::class,
            \Domain\Payments\Service\ProcessorStatementGateway::class =>
                \Infrastructure\Payments\StripeProcessorStatementGateway::class,
            \Domain\Payments\Service\SettlementGateway::class =>
                \Infrastructure\Payments\StripeSettlementGateway::class,
            \Domain\Payments\Repository\PaymentSharingRepository::class =>
                \Infrastructure\Persistence\Repository\SqlPaymentSharingRepository::class,
        ];
    }

    protected function wire(): void
    {
        $this->codefy->delegate(
            \Infrastructure\Payments\StripeGatewayClient::class,
            static fn() => new \Infrastructure\Payments\StripeGatewayClient()
        );
    }
}
