<?php

declare(strict_types=1);

namespace Infrastructure\Payments;

use Domain\Finance\ValueObject\GatewayReceipt;
use Domain\Finance\ValueObject\Money;
use Domain\Payments\Service\GatewayClient;
use Domain\Payments\Service\GatewayConfiguration;
use Domain\Payments\Service\GatewayPolicy;
use Domain\Portal\Repository\PaymentRepository;
use Domain\Portal\Service\PaymentGateway;
use Domain\Shared\ValueObject\EntityId;
use DomainException;
use InvalidArgumentException;
use Throwable;

use function Codefy\Framework\Helpers\trans;

final readonly class ConfiguredPaymentGateway implements PaymentGateway
{
    public function __construct(
        private GatewayConfiguration $configuration,
        private GatewayClient $client,
        private GatewayPolicy $policy,
        private PaymentRepository $payments,
    ) {
    }

    public function enabled(string $purpose = 'account', ?string $currency = null): bool
    {
        if (!$this->policy->enabled()) {
            return false;
        }
        try {
            if ($currency !== null) {
                return $this->methods($purpose, $currency) !== [];
            }
            // Status is informational; actual checkout always resolves its exact purpose/currency route.
            foreach ($this->configuration->records->routes() as $row) {
                if ($row['purpose'] === $purpose && $this->enabled($purpose, $row['currency'])) {
                    return true;
                }
            }
            return false;
        } catch (DomainException | InvalidArgumentException) {
            return false;
        }
    }

    public function methods(string $purpose, string $currency): array
    {
        if (!$this->policy->enabled()) {
            return [];
        }
        try {
            return array_keys(array_filter(
                $this->configuration->choices($purpose, $currency),
                fn (array $c): bool => $c['live'] || $this->policy->allowTest()
            ));
        } catch (DomainException | InvalidArgumentException) {
            return [];
        }
    }

    public function prepare(EntityId $payment, array $record, ?string $collection = null): array
    {
        $methods = $this->methods($record['purpose'], $record['currency']);
        if ($collection === null && count($methods) > 1) {
            throw new DomainException(trans('Choose a payment method before starting checkout.'));
        }
        if ($methods === [] || ($collection !== null && !in_array($collection, $methods, true))) {
            throw new DomainException('Online payments are not configured for this purpose and currency.');
        }
        $row = $this->configuration->bind($payment, $record, $this->policy->baseUrl(), $collection);
        $this->admit($this->configuration->binding(['id' => $payment->value] + $row));
        return $row;
    }

    public function assertCurrent(array $record): void
    {
        $this->admit($this->configuration->binding($record));
        $this->configuration->assertCurrent($record);
    }

    public function checkout(EntityId $payment, Money $amount, int $expiresAt, string $purpose = 'account'): array
    {
        $row = $this->payments->find($payment) ?? throw new DomainException('Unknown checkout.');
        $binding = $this->configuration->binding($row);
        if (
            $binding['payment']['amount_minor'] !== $amount->minor
            || $binding['payment']['currency'] !== $amount->currency
            || $binding['payment']['expires_at'] !== $expiresAt || $binding['payment']['purpose'] !== $purpose
        ) {
            throw new DomainException('Checkout does not match its retained payment.');
        }
        $this->admit($binding);
        if ($binding['connection']['secret'] === null) {
            throw new DomainException('Reuse the retained hosted session instead of creating it again.');
        }
        return $this->client->checkout($binding, $binding['base_url']);
    }

    private function admit(#[\SensitiveParameter] array $binding): void
    {
        if (!$this->policy->enabled() || (!$binding['connection']['live'] && !$this->policy->allowTest())) {
            throw new DomainException('Online payments are unavailable in this installation.');
        }
    }

    private function operationalBinding(array $record): array
    {
        $binding = $this->configuration->binding($record);
        $c = $binding['connection'];
        if (!$c['live'] && !$this->policy->allowTest()) {
            throw new DomainException('Test payments cannot be processed in this installation.');
        }
        $row = $this->configuration->records->connection(new EntityId($c['id']));
        if ($row !== null) {
            $current = $this->configuration->connection($row);
            foreach (['merchant', 'live', 'currency'] as $key) {
                if ($current[$key] !== $c[$key]) {
                    throw new DomainException('The payment connection identity changed.');
                }
            }
            $binding['connection']['secret'] = $current['secret'];
        }
        if ($binding['connection']['secret'] === null) {
            throw new DomainException('An authenticated payment credential is required for reconciliation.');
        }
        return $binding;
    }

    public function inspect(array $record): array
    {
        return $this->client->inspect($this->operationalBinding($record), $record['session_id']);
    }

    public function collection(array $record): string
    {
        return $this->configuration->binding($record)['capture'] === 'bank_debit' ? 'ach' : 'card';
    }

    public function perform(array $record, array $plan): void
    {
        $this->client->perform($this->operationalBinding($record), $plan);
    }

    public function checkpoint(array $record): ?string
    {
        return $this->configuration->checkpoint($record);
    }

    public function receipt(array $record): ?GatewayReceipt
    {
        return GatewayReceipt::fromConnection($this->configuration->binding($record)['connection']);
    }

    public function verify(#[\SensitiveParameter] string $body, #[\SensitiveParameter] string $signature): ?array
    {
        // This is an untrusted routing hint only. No financial effect precedes signature verification.
        try {
            if (strlen($body) > 262144 || strlen($signature) > 1024) {
                throw new InvalidArgumentException();
            }
            $hint = json_decode($body, true, 24, JSON_THROW_ON_ERROR);
            $type = $hint['type'] ?? null;
            if (
                in_array($type, ['charge.dispute.created', 'charge.dispute.closed',
                'charge.dispute.funds_withdrawn'], true)
            ) {
                $intent = $hint['data']['object']['payment_intent'] ?? '';
                if (!is_string($intent)) {
                    throw new InvalidArgumentException();
                }
                $rows = $this->payments->forIntent($intent);
                if (count($rows) > 2) {
                    throw new InvalidArgumentException();
                }
                foreach ($rows as $row) {
                    try {
                        return $this->verifyRecord($body, $signature, $row);
                    } catch (InvalidArgumentException) {
                        // Only a signature from this retained merchant/mode can select its candidate.
                    }
                }
                throw new InvalidArgumentException();
            }
            if (
                !in_array($type, ['checkout.session.completed', 'checkout.session.async_payment_succeeded',
                'checkout.session.async_payment_failed', 'checkout.session.expired'], true)
            ) {
                return null;
            }
            $id = new EntityId($hint['data']['object']['client_reference_id'] ?? '');
            $row = $this->payments->find($id) ?? throw new InvalidArgumentException();
            return $this->verifyRecord($body, $signature, $row);
        } catch (Throwable) {
            throw new InvalidArgumentException('Invalid payment notification.');
        }
    }

    private function verifyRecord(
        #[\SensitiveParameter] string $body,
        #[\SensitiveParameter] string $signature,
        #[\SensitiveParameter] array $row
    ): ?array {
        $id = new EntityId($row['id']);
        $binding = $this->configuration->binding($row);
        $c = $binding['connection'];
        if (!$c['live'] && !$this->policy->allowTest()) {
            throw new InvalidArgumentException('Test payments cannot post in this installation.');
        }
        $secrets = [$c['webhook']];
        $current = $this->configuration->records->connection(new EntityId($c['id']));
        if ($current !== null) {
            $now = $this->configuration->connection($current);
            if (
                $now['merchant'] !== $c['merchant'] || $now['live'] !== $c['live']
                || $now['currency'] !== $c['currency']
            ) {
                throw new InvalidArgumentException('Payment connection identity changed.');
            }
            // Stripe signs old sessions with the endpoint's current key after a signing-secret rotation.
            $secrets[] = $now['webhook'];
        }
        $verified = false;
        $confirmation = null;
        foreach (array_unique($secrets) as $secret) {
            try {
                $confirmation = $this->client->verify($body, $signature, $secret, $c['live']);
                $verified = true;
                break;
            } catch (InvalidArgumentException) {
                // Try only the authenticated current key for the very same retained merchant connection.
            }
        }
        if (!$verified) {
            throw new InvalidArgumentException('Invalid payment notification.');
        }
        if ($confirmation === null) {
            return null;
        }
        if (isset($confirmation['intent'])) {
            if ($binding['capture'] !== 'bank_debit' || ($row['provider_intent'] ?? null) !== $confirmation['intent']) {
                throw new InvalidArgumentException(trans('The bank return does not match its checkout.'));
            }
            return ['payment' => $id->value, 'session' => $row['session_id'],
                'minor' => (int) $row['amount_minor'], 'currency' => $row['currency']];
        }
        if (
            $confirmation['payment'] !== $id->value || $confirmation['connection_id'] !== $c['id']
            || $confirmation['connection_version'] !== (string) $c['version']
        ) {
            throw new InvalidArgumentException('Invalid payment notification.');
        }
        unset($confirmation['connection_id'], $confirmation['connection_version']);
        return $confirmation;
    }
}
