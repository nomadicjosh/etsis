<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Portal\Service\PortalPaymentService;
use Domain\Shared\ValueObject\EntityId;

final class PaymentMethodsFixture
{
    public PaymentGatewayFixture $g;
    public EntityId $bank;
    public EntityId $clearing;
    public EntityId $account;
    public PortalPaymentService $checkout;
    private ?string $token = null;

    public function __construct(?\Domain\Audit\Repository\AuditTrail $audit = null)
    {
        require_once __DIR__ . '/PaymentGatewayFixture.php';
        $this->g = $g = new PaymentGatewayFixture();
        $this->clearing = $g->ledger->addAccount('BANK.CLEAR', 'Fictional bank clearing', 'USD', 'asset');
        $this->bank = new EntityId($g->save('connection', array_replace($g->input, [
            'name' => 'Fictional ACH connection', 'collection' => 'ach', 'asset_id' => $this->clearing->value,
        ]))['id']);
        $g->save('route', ['purpose' => 'account', 'currency' => 'USD', 'version' => 1,
            'connection_id' => $g->connection->value, 'alternate_connection_id' => $this->bank->value]);
        [$this->account, $this->checkout] = $g->charged($audit);
    }

    public function cookie(): array
    {
        if ($this->token === null) {
            $links = $this->g->sis->payerLinks();
            $review = $links->review($this->account, 0, 'regenerate');
            $links->confirm($review['review_token']);
            $this->token = parse_url($links->view($this->account)['url'], PHP_URL_FRAGMENT);
        }
        $sessions = $this->g->payers($this->checkout);
        return [$sessions, $sessions->exchange($this->token)];
    }

    public function observe(EntityId $payment, string $state, int $received = 0): void
    {
        $row = $this->g->campus->payments->find($payment);
        $this->g->client->states[$payment->value] = ['state' => $state, 'session' => $row['session_id'],
            'intent' => 'pi_test_' . $payment->value, 'authorized_minor' => (int) $row['amount_minor'],
            'currency' => $row['currency'], 'received_minor' => $received];
        $this->g->campus->payments->wake($payment, $this->g->sis->clock->now()->getTimestamp());
    }
}
