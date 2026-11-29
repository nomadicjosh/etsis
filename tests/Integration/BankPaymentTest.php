<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Finance\ValueObject\AccountId;
use Domain\Payments\ValueObject\CaptureState;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\PaymentGatewayFixture;

final class BankPaymentTest extends TestCase
{
    private function fixture(): array
    {
        require_once dirname(__DIR__) . '/Support/PaymentGatewayFixture.php';
        $f = new PaymentGatewayFixture(false);
        $f->input['collection'] = 'ach';
        $f->connection = new EntityId($f->save('connection', $f->input)['id']);
        $f->save('route', ['purpose' => 'account', 'currency' => 'USD', 'version' => 0,
            'connection_id' => $f->connection->value]);
        [$account, $checkout, $confirmation] = $f->charged();
        return [$f, $account, $checkout, $confirmation];
    }

    private function observe(PaymentGatewayFixture $f, EntityId $id, string $state, int $received = 0): void
    {
        $r = $f->campus->payments->find($id);
        $f->client->states[$id->value] = ['state' => $state, 'session' => $r['session_id'],
            'intent' => 'pi_test_' . $id->value, 'authorized_minor' => (int) $r['amount_minor'],
            'currency' => $r['currency'], 'received_minor' => $received];
        $f->campus->payments->wake($id, $f->sis->clock->now()->getTimestamp());
    }

    public function testTheWholeDebitIsReservedBeforeItsUrlIsExposedAndPendingMoneyDoesNotClearTheBill(): void
    {
        [$f, $account, $checkout] = $this->fixture();
        $id = EntityId::generate();
        self::assertStringStartsWith('https://checkout.stripe.com/', $checkout->checkout($id, $account));
        $root = $f->sis->accounts->get(new AccountId($account->value));
        self::assertSame(12345, CaptureState::held($root->captures()));
        self::assertSame('ach', $root->captures()[$id->value]['plan']['collection']);
        self::assertNull($root->entry($id));
        $this->observe($f, $id, 'processing');
        self::assertSame(1, $f->campus->worker($f->gateway)->run()['waiting']);
        $root = $f->sis->accounts->get(new AccountId($account->value));
        self::assertSame('processing', $root->captures()[$id->value]['state']);
        self::assertSame(12345, $root->balance()->minor);
        self::assertSame('pi_test_' . $id->value, $f->campus->payments->find($id)['provider_intent']);
        $root->reverse(new EntityId($root->entries()[0]['operation_id']), $f->sis->access->actor);
        $this->expectException(\Domain\Payments\Exception\CapturePendingException::class);
        $f->sis->saveAccount($root);
    }

    public function testDelayedSuccessPostsExactlyOnceWithoutAnyCardCaptureCommand(): void
    {
        [$f, $account, $checkout] = $this->fixture();
        $id = EntityId::generate();
        $checkout->checkout($id, $account);
        $this->observe($f, $id, 'paid', 12345);
        self::assertSame(1, $f->campus->worker($f->gateway)->run()['done']);
        $before = $f->sis->sql->rows('sis_history_events');
        $this->observe($f, $id, 'paid', 12345);
        self::assertSame(1, $f->campus->worker($f->gateway)->run()['done']);
        self::assertSame($before, $f->sis->sql->rows('sis_history_events'));
        self::assertSame(0, $f->sis->accounts->get(new AccountId($account->value))->balance()->minor);
        self::assertSame([], array_filter($f->client->calls, static fn(array $c): bool => $c[0] === 'capture'));
        self::assertNull($f->configuration->binding($f->campus->payments->find($id))['connection']['secret']);
    }

    public function testLocalExpiryCannotReleaseAProcessingDebitButVerifiedFailureCan(): void
    {
        [$f, $account, $checkout] = $this->fixture();
        $id = EntityId::generate();
        $checkout->checkout($id, $account);
        $f->sis->clock->time = $f->sis->clock->time->modify('+2 hours');
        $f->campus->payments->expire($id);
        $this->observe($f, $id, 'processing');
        self::assertSame(1, $f->campus->worker($f->gateway)->run()['waiting']);
        self::assertSame(12345, CaptureState::held($f->sis->accounts->get(new AccountId($account->value))->captures()));
        self::assertFalse($checkout->pending($account)['can_resume']);
        self::assertSame(0, $checkout->available($account));
        $this->observe($f, $id, 'cancelled');
        self::assertSame(1, $f->campus->worker($f->gateway)->run()['done']);
        $root = $f->sis->accounts->get(new AccountId($account->value));
        self::assertSame(0, CaptureState::held($root->captures()));
        self::assertNull($root->entry($id));
    }

    private function notification(EntityId $payment, string $secret = 'whsec_fictional'): array
    {
        $body = json_encode(['type' => 'charge.dispute.created', 'object' => 'event', 'livemode' => false,
            'data' => ['object' => ['id' => 'du_fictional', 'object' => 'dispute',
                'payment_intent' => 'pi_test_' . $payment->value]]], JSON_THROW_ON_ERROR);
        $time = time();
        return [$body, 't=' . $time . ',v1=' . hash_hmac('sha256', $time . '.' . $body, $secret)];
    }

    public function testASignedLateBankReturnReversesItsOriginalReceiptAndJournalExactlyOnce(): void
    {
        [$f, $account, $checkout, $confirmation] = $this->fixture();
        $id = EntityId::generate();
        $checkout->checkout($id, $account);
        $this->observe($f, $id, 'paid', 12345);
        $f->campus->worker($f->gateway)->run();
        $f->save('connection', array_replace($f->input, ['id' => $f->connection->value, 'version' => 1,
            'asset_id' => $f->other->value, 'enabled' => false,
            'secret' => 'sk_test_rotated', 'webhook' => 'whsec_rotated']));
        $f->client->states[$id->value]['state'] = 'returned';
        $confirmation->receive(...$this->notification($id, 'whsec_rotated'));
        self::assertSame(1, $f->campus->worker($f->gateway)->run()['done']);
        $root = $f->sis->accounts->get(new AccountId($account->value));
        self::assertSame(12345, $root->balance()->minor);
        self::assertTrue($root->entry($id)['reversed']);
        self::assertSame('returned', $root->captures()[$id->value]['state']);
        self::assertSame($f->bank->value, $root->captures()[$id->value]['plan']['receipt']['asset']['id']);
        self::assertFalse($f->gateway->enabled('account', 'USD'));
        self::assertSame('paid', $f->campus->payments->find($id)['status']);
        self::assertTrue($f->sis->paymentReceipts()->verified($f->campus->payments->find($id))['returned']);
        $before = $f->sis->sql->rows('sis_history_events');
        $confirmation->receive(...$this->notification($id));
        $f->campus->worker($f->gateway)->run();
        self::assertSame($before, $f->sis->sql->rows('sis_history_events'));
        self::assertSame('verified', new \Infrastructure\Projection\SqlAccountProjectionVerifier(
            $f->sis->sql,
            \EventStoreFixture::history($f->sis->connection->queryBuilder())
        )->verify($root->aggregateId())->status);
    }

    public function testBankReturnEvidenceSurvivesAClosedPostingPeriodAndRecoveryNeedsNoFurtherCollection(): void
    {
        [$f, $account, $checkout] = $this->fixture();
        $id = EntityId::generate();
        $checkout->checkout($id, $account);
        $this->observe($f, $id, 'paid', 12345);
        $f->campus->worker($f->gateway)->run();
        $f->sis->clock->time = $f->sis->clock->time->modify('+1 month');
        $this->observe($f, $id, 'returned', 12345);
        self::assertSame(1, $f->campus->worker($f->gateway)->run()['waiting']);
        $root = $f->sis->accounts->get(new AccountId($account->value));
        self::assertSame('return_pending', $root->captures()[$id->value]['state']);
        self::assertFalse($root->entry($id)['reversed']);
        $charge = new EntityId($root->entries()[0]['operation_id']);
        $amount = new \Domain\Finance\ValueObject\Money(1, 'USD');
        foreach (
            [
            fn() => $root->postingBalance(\Domain\Finance\Enum\EntryType::Refund, $amount),
            fn() => $root->creditBalance($charge, $amount),
            fn() => $root->reversalBalance($charge),
            fn() => $root->correctedBalance($charge, $amount, null),
            ] as $decision
        ) {
            try {
                $decision();
                self::fail('Unposted bank-return credit became available for another financial decision.');
            } catch (\Domain\Payments\Exception\CapturePendingException) {
                self::assertTrue(true);
            }
        }
        $service = $f->sis->studentLedger();
        $review = $service->reviewPeriod(
            'USD',
            'Fictional September',
            '2026-09-01',
            '2026-09-30',
            'Open the next fictional posting period.'
        );
        $service->confirm($review['review_token']);
        $this->observe($f, $id, 'returned', 12345);
        self::assertSame(1, $f->campus->worker($f->gateway)->run()['done']);
        self::assertSame(12345, $f->sis->accounts->get(new AccountId($account->value))->balance()->minor);
    }

    public function testChangedBalancesCannotExposeAnUnreservedBankUrlOrSilentlyReduceTheDebit(): void
    {
        [$f, $account, $checkout] = $this->fixture();
        $f->client->onCheckout = static function () use ($f, $account): void {
            $root = $f->sis->accounts->get(new AccountId($account->value));
            $root->reverse(new EntityId($root->entries()[0]['operation_id']), $f->sis->access->actor);
            $f->sis->saveAccount($root);
        };
        $id = EntityId::generate();
        try {
            $checkout->checkout($id, $account);
            self::fail('An unreserved bank checkout URL was exposed.');
        } catch (\DomainException) {
            self::assertSame(
                0,
                $f->sis->accounts->get(new AccountId($account->value))->captures()[$id->value]['plan']['minor']
            );
        }
        $this->observe($f, $id, 'paid', 12345);
        self::assertSame(1, $f->campus->worker($f->gateway)->run()['review']);
        $root = $f->sis->accounts->get(new AccountId($account->value));
        self::assertSame(12345, $root->captures()[$id->value]['received_minor']);
        self::assertNull($root->entry($id));
    }

    public function testUnsupportedAmountsRequireReconciliationAndCannotBePostedAsAPartialDebit(): void
    {
        [$f, $account, $checkout] = $this->fixture();
        $id = EntityId::generate();
        $checkout->checkout($id, $account);
        $this->observe($f, $id, 'paid', 12000);
        self::assertSame(1, $f->campus->worker($f->gateway)->run()['review']);
        self::assertNull($f->sis->accounts->get(new AccountId($account->value))->entry($id));
        $f->client->states[$id->value]['intent'] = 'pi_different';
        $f->campus->payments->wake($id, $f->sis->clock->now()->getTimestamp());
        self::assertSame(1, $f->campus->worker($f->gateway)->run()['waiting']);
        self::assertSame('pi_test_' . $id->value, $f->campus->payments->find($id)['provider_intent']);
    }

    public function testBankConnectionsRequireCapabilityUsdAndAccountOnlyRoutingAndRejectForeignSignatures(): void
    {
        [$f, , $checkout, $confirmation] = $this->fixture();
        foreach (['application', 'transcript'] as $purpose) {
            try {
                $f->save('route', ['purpose' => $purpose, 'currency' => 'USD', 'version' => 0,
                    'connection_id' => $f->connection->value]);
                self::fail('A service fee used an unqualified bank route.');
            } catch (\InvalidArgumentException) {
                self::assertFalse($f->gateway->enabled($purpose, 'USD'));
            }
        }
        foreach (
            [['currency' => 'EUR'], ['id' => $f->connection->value, 'version' => 1,
            'collection' => 'card']] as $changes
        ) {
            try {
                $f->save('connection', array_replace($f->input, $changes));
                self::fail('Bank currency or collection identity changed.');
            } catch (\InvalidArgumentException) {
                self::assertSame('ach', $f->setup->show($f->connection)['collection']);
            }
        }
        $f->client->bankAvailable = false;
        try {
            $f->save('connection', array_replace($f->input, ['id' => $f->connection->value, 'version' => 1]));
            self::fail('An inactive bank capability was enabled.');
        } catch (\DomainException) {
            self::assertSame(1, $f->setup->show($f->connection)['version']);
        }
        $account = new EntityId($f->campus->service->me()['accounts'][0]['id']);
        $id = EntityId::generate();
        $checkout->checkout($id, $account);
        $this->observe($f, $id, 'paid', 12345);
        $f->campus->worker($f->gateway)->run();
        $this->expectException(\InvalidArgumentException::class);
        $confirmation->receive(...$this->notification($id, 'whsec_unrelated'));
    }

    public function testSharedPayerBankAttemptsResumeBeforeProcessingAndStayReadableAfterRevocation(): void
    {
        [$f, $account, $checkout] = $this->fixture();
        $r = $f->sis->payerLinks()->review($account, 0, 'regenerate');
        $f->sis->payerLinks()->confirm($r['review_token']);
        $url = $f->sis->payerLinks()->view($account)['url'];
        $payers = $f->payers($checkout);
        $cookie = $payers->exchange(parse_url($url, PHP_URL_FRAGMENT));
        $payers->checkout($cookie, 12345, new \Domain\Payments\ValueObject\ReceiptChoice());
        $state = $payers->state($cookie);
        self::assertTrue($state['can_resume']);
        self::assertSame('ach', $state['payment']['collection']);
        $payers->resume($cookie);
        $row = $f->sis->sql->rows('sis_portal_payments')[0];
        $id = new EntityId($row['id']);
        $this->observe($f, $id, 'processing');
        $f->campus->worker($f->gateway)->run();
        self::assertFalse($payers->state($cookie)['can_resume']);
        $r = $f->sis->payerLinks()->review($account, 1, 'revoke');
        $f->sis->payerLinks()->confirm($r['review_token']);
        $this->observe($f, $id, 'paid', 12345);
        self::assertSame(1, $f->campus->worker($f->gateway)->run()['done']);
        $state = $payers->state($cookie);
        self::assertFalse($state['access_active']);
        self::assertSame('paid', $state['payment']['state']);
        self::assertStringNotContainsString('pi_', json_encode($state, JSON_THROW_ON_ERROR));
        self::assertSame(0, $f->sis->accounts->get(new AccountId($account->value))->balance()->minor);
    }

    public function testAnEarlierIssuedRefundRemainsAnIndependentFactAfterAFullBankReturn(): void
    {
        [$f, $account, $checkout] = $this->fixture();
        $id = EntityId::generate();
        $checkout->checkout($id, $account);
        $this->observe($f, $id, 'paid', 12345);
        $f->campus->worker($f->gateway)->run();
        $root = $f->sis->accounts->get(new AccountId($account->value));
        $refund = EntityId::generate();
        $root->creditCharge(
            new EntityId($root->entries()[0]['operation_id']),
            EntityId::generate(),
            new \Domain\Finance\ValueObject\Money(1000, 'USD'),
            $f->sis->access->actor,
            hash('sha256', 'Fictional refund-eligible price credit.')
        );
        $root->post(
            $refund,
            \Domain\Finance\Enum\EntryType::Refund,
            new \Domain\Finance\ValueObject\Money(1000, 'USD'),
            $f->sis->access->actor,
            staffRecorded: true,
            reviewHash: hash('sha256', 'Fictional independently issued refund.'),
            allocation: \Domain\Finance\ValueObject\RefundAllocation::forPayment($id, 1000)
        );
        $f->sis->saveAccount($root);
        $before = $root->entry($refund);
        $this->observe($f, $id, 'returned', 12345);
        self::assertSame(1, $f->campus->worker($f->gateway)->run()['done']);
        $root = $f->sis->accounts->get(new AccountId($account->value));
        self::assertSame(12345, $root->balance()->minor);
        self::assertSame($before, $root->entry($refund));
        self::assertTrue($root->entry($id)['reversed']);
    }

    public function testSeveralVerifiedReturnsCanRecoverIndependentlyWithoutDeadlockingTheirAccount(): void
    {
        [$f, $account, $checkout] = $this->fixture();
        $first = EntityId::generate();
        $checkout->checkout($first, $account, 5000);
        $this->observe($f, $first, 'paid', 5000);
        $f->campus->worker($f->gateway)->run();
        $second = EntityId::generate();
        $checkout->checkout($second, $account);
        $this->observe($f, $second, 'paid', 7345);
        $f->campus->worker($f->gateway)->run();
        $f->sis->clock->time = $f->sis->clock->time->modify('+1 month');
        foreach ([[$first, 5000], [$second, 7345]] as [$id, $minor]) {
            $this->observe($f, $id, 'returned', $minor);
            self::assertSame(1, $f->campus->worker($f->gateway)->run()['waiting']);
        }
        $service = $f->sis->studentLedger();
        $r = $service->reviewPeriod(
            'USD',
            'Fictional September',
            '2026-09-01',
            '2026-09-30',
            'Open the fictional return recovery period.'
        );
        $service->confirm($r['review_token']);
        foreach ([$first, $second] as $id) {
            $f->campus->payments->wake($id, $f->sis->clock->now()->getTimestamp());
            self::assertSame(1, $f->campus->worker($f->gateway)->run()['done']);
        }
        self::assertSame(12345, $f->sis->accounts->get(new AccountId($account->value))->balance()->minor);
    }
}
