<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Finance\ValueObject\AccountId;
use Domain\Payments\ValueObject\CaptureState;
use Domain\Payments\ValueObject\ReceiptChoice;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\PaymentMethodsFixture;

final class PaymentMethodsTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/PaymentMethodsFixture.php';
    }

    public function testOwnerGetsOnlyMethodCodesAndExplicitChoicePinsTheConnectionAndProtectedIntent(): void
    {
        foreach (['card', 'ach'] as $method) {
            $f = new PaymentMethodsFixture();
            self::assertSame(['card', 'ach'], $f->checkout->methods($f->account));
            $id = EntityId::generate();
            $f->checkout->checkout($id, $f->account, 3000, new ReceiptChoice(), $method);
            $row = $f->g->campus->payments->find($id);
            $binding = $f->g->configuration->binding($row);
            self::assertSame(
                $method === 'card' ? $f->g->connection->value : $f->bank->value,
                $binding['connection']['id']
            );
            self::assertSame($method, $f->g->sis->paymentSharing()->checkout($row)['definition']['collection']);
            self::assertSame(2, $binding['routing']['version']);
            $root = $f->g->sis->accounts->get(new AccountId($f->account->value));
            self::assertSame($method === 'ach' ? 3000 : 0, CaptureState::held($root->captures()));
        }
    }

    public function testMissingOrUnavailableMethodCannotCreateAnImplicitAlternativeCheckout(): void
    {
        $f = new PaymentMethodsFixture();
        foreach ([null, 'cash'] as $method) {
            $before = $f->g->sis->sql->rows('sis_history_events');
            $calls = $f->g->client->calls;
            try {
                $f->checkout->checkout(EntityId::generate(), $f->account, 3000, new ReceiptChoice(), $method);
                self::fail('A missing or unsupported method created a checkout.');
            } catch (ValidationException) {
                self::assertSame($before, $f->g->sis->sql->rows('sis_history_events'));
                self::assertSame($calls, $f->g->client->calls);
                self::assertSame([], $f->g->sis->sql->rows('sis_portal_payments'));
            }
        }
    }

    public function testOriginalCheckoutCannotSwitchMethodAndResumesItsOriginalBindingAfterRoutingChanges(): void
    {
        $f = new PaymentMethodsFixture();
        $id = EntityId::generate();
        $url = $f->checkout->checkout($id, $f->account, 3000, new ReceiptChoice(), 'card');
        foreach ([$id, EntityId::generate()] as $attempt) {
            try {
                $f->checkout->checkout($attempt, $f->account, 3000, new ReceiptChoice(), 'ach');
                self::fail('An earlier checkout silently switched method.');
            } catch (\DomainException) {
                self::assertCount(1, $f->g->sis->sql->rows('sis_portal_payments'));
            }
        }
        $f->g->save('route', ['purpose' => 'account', 'currency' => 'USD', 'version' => 2,
            'connection_id' => $f->bank->value, 'alternate_connection_id' => $f->g->connection->value]);
        $before = $f->g->sis->sql->rows('sis_history_events');
        self::assertSame($url, $f->checkout->resume($f->account));
        $row = $f->g->campus->payments->find($id);
        self::assertSame('card', $f->g->gateway->collection($row));
        self::assertSame($before, $f->g->sis->sql->rows('sis_history_events'));
        self::assertCount(1, array_filter($f->g->client->calls, static fn (array $c): bool => $c[0] === 'checkout'));
    }

    public function testRouteReviewsPinBothConnectionsAndRejectDuplicateMethodsAndServiceFeeAlternatives(): void
    {
        $f = new PaymentMethodsFixture();
        foreach (
            [
            ['connection_id' => null, 'alternate_connection_id' => $f->bank->value],
            ['alternate_connection_id' => $f->g->connection->value],
            ['purpose' => 'application', 'version' => 1],
            ] as $change
        ) {
            try {
                $f->g->setup->review('route', array_replace([
                    'purpose' => 'account', 'currency' => 'USD', 'version' => 2,
                    'connection_id' => $f->g->connection->value, 'alternate_connection_id' => $f->bank->value,
                ], $change), 'Fictional invalid alternate route.');
                self::fail('An invalid alternate payment route was reviewed.');
            } catch (\InvalidArgumentException) {
                self::assertSame(2, $f->g->setup->routing('account', 'USD')['version']);
            }
        }
        $review = $f->g->setup->review(
            'route',
            ['purpose' => 'account', 'currency' => 'USD', 'version' => 2,
            'connection_id' => $f->g->connection->value, 'alternate_connection_id' => $f->bank->value],
            'Fictional reviewed two-method routing.'
        );
        self::assertSame($f->bank->value, $review['preview']['selected_alternate']['id']);
        $f->g->save('connection', array_replace($f->g->input, ['id' => $f->bank->value, 'version' => 1,
            'collection' => 'ach', 'asset_id' => $f->clearing->value, 'name' => 'Fictional changed bank label',
            'secret' => '', 'webhook' => '']));
        $this->expectException(ConcurrentModificationException::class);
        $f->g->setup->confirm(new EntityId($review['review_id']), $review['review_token']);
    }

    public function testCardAndBankPayersCompeteWithinOneAccountBudgetAndKeepTheirOwnClearingAssets(): void
    {
        $f = new PaymentMethodsFixture();
        [$payers, $cardCookie] = $f->cookie();
        [, $bankCookie] = $f->cookie();
        self::assertSame(['card', 'ach'], $payers->state($cardCookie)['methods']);
        $payers->checkout($cardCookie, 6000, new ReceiptChoice(), 'card');
        $payers->checkout($bankCookie, 8000, new ReceiptChoice(), 'ach');
        $rows = $f->g->sis->sql->rows('sis_portal_payments');
        foreach ($rows as $row) {
            if ($f->g->gateway->collection($row) === 'ach') {
                $bank = new EntityId($row['id']);
                $f->observe($bank, 'processing');
            } else {
                $card = new EntityId($row['id']);
            }
        }
        $f->g->campus->worker($f->g->gateway)->run(2);
        $root = $f->g->sis->accounts->get(new AccountId($f->account->value));
        self::assertSame(4345, $root->captures()[$card->value]['received_minor']);
        self::assertSame(8000, CaptureState::held($root->captures()));
        self::assertSame(8000, $root->balance()->minor);
        $f->observe($bank, 'paid', 8000);
        $f->g->campus->worker($f->g->gateway)->run(2);
        $root = $f->g->sis->accounts->get(new AccountId($f->account->value));
        self::assertSame(0, $root->balance()->minor);
        self::assertSame($f->g->bank->value, $root->captures()[$card->value]['plan']['receipt']['asset']['id']);
        self::assertSame($f->clearing->value, $root->captures()[$bank->value]['plan']['receipt']['asset']['id']);
    }

    public function testAnUnavailableMethodDisappearsWithoutDisablingTheOtherMethodOrChangingAnEarlierCheckout(): void
    {
        $f = new PaymentMethodsFixture();
        $id = EntityId::generate();
        $url = $f->checkout->checkout($id, $f->account, 3000, new ReceiptChoice(), 'card');
        $f->g->save('connection', array_replace($f->g->input, ['id' => $f->g->connection->value,
            'version' => 1, 'enabled' => false, 'secret' => '', 'webhook' => '']));
        self::assertSame(['ach'], $f->checkout->methods($f->account));
        self::assertSame($url, $f->checkout->resume($f->account));
        self::assertSame('card', $f->g->gateway->collection($f->g->campus->payments->find($id)));
        $f->g->sis->access->actor = $f->g->sis->user();
        $f->g->sis->student();
        $this->expectException(\Domain\Shared\Exception\AccessDeniedException::class);
        $f->checkout->methods($f->account);
    }

    public function testASecondCardConnectionCannotBecomeAnAlternativeMethod(): void
    {
        $f = new PaymentMethodsFixture();
        $card = $f->g->save('connection', array_replace($f->g->input, ['name' => 'Fictional other card']));
        $this->expectException(\InvalidArgumentException::class);
        $f->g->save('route', ['purpose' => 'account', 'currency' => 'USD', 'version' => 2,
            'connection_id' => $f->g->connection->value, 'alternate_connection_id' => $card['id']]);
    }

    public function testRoutingAndSelectedSourceChangesDuringRequiredAuditRollBackTheWholeNewIntent(): void
    {
        foreach (['route', 'connection'] as $kind) {
            $audit = $this->createStub(\Domain\Audit\Repository\AuditTrail::class);
            $f = new PaymentMethodsFixture($audit);
            $audit->method('record')->willReturnCallback(static function (
                $actor,
                string $action,
                $subject,
            ) use (
                $f,
                $kind
): void {
                if ($action === 'payment.checkout_requested') {
                    if ($kind === 'route') {
                        $f->g->save('route', ['purpose' => 'account', 'currency' => 'USD', 'version' => 2,
                            'connection_id' => $f->bank->value, 'alternate_connection_id' => $f->g->connection->value]);
                    } else {
                        $f->g->save('connection', array_replace($f->g->input, ['id' => $f->g->connection->value,
                            'version' => 1, 'name' => 'Fictional intervening change',
                            'secret' => '', 'webhook' => '']));
                    }
                }
            });
            $before = $f->g->sis->sql->rows('sis_history_events');
            $calls = $f->g->client->calls;
            try {
                $f->checkout->checkout(EntityId::generate(), $f->account, 3000, new ReceiptChoice(), 'card');
                self::fail('A stale source created a checkout.');
            } catch (ConcurrentModificationException) {
                self::assertSame($before, $f->g->sis->sql->rows('sis_history_events'));
                self::assertSame([], $f->g->sis->sql->rows('sis_portal_payments'));
                self::assertSame([], $f->g->sis->sql->rows('sis_payment_checkouts'));
                self::assertSame($calls, $f->g->client->calls);
                self::assertSame(2, $f->g->setup->routing('account', 'USD')['version']);
                self::assertSame(1, $f->g->setup->show($f->g->connection)['version']);
            }
        }
    }

    public function testAResealedOperationalMethodCannotOverrideTheProtectedCheckoutChoice(): void
    {
        $f = new PaymentMethodsFixture();
        $id = EntityId::generate();
        $f->checkout->checkout($id, $f->account, 3000, new ReceiptChoice(), 'card');
        $row = $f->g->campus->payments->find($id);
        $binding = $f->g->configuration->binding($row);
        $binding['connection'] = $f->g->configuration->select('account', 'USD', collection: 'ach');
        $binding['capture'] = 'bank_debit';
        $f->g->sis->sql->update(
            'sis_portal_payments',
            ['sealed_gateway' => $f->g->configuration->seal($binding)],
            ['id' => $id->value]
        );
        $this->expectException(\Domain\Shared\EventSourcing\CorruptHistoryException::class);
        $f->g->campus->captureLedger($f->g->gateway)->states($f->g->campus->payments->find($id));
    }

    public function testGenuineEarlierCheckoutFactsKeepTheirOriginalShapeAndBytes(): void
    {
        $f = new PaymentMethodsFixture();
        $g = $f->g;
        $id = EntityId::generate();
        $scope = $g->sis->payerLinks()->scope($f->account);
        $definition = ['payment_id' => $id->value, 'account_id' => $f->account->value,
            'student_id' => $scope['student']->id->value, 'person_id' => $scope['person']->id->value,
            'owner_id' => $scope['owner']->value, 'term_id' => $scope['account']->termId()->value,
            'origin' => 'owner', 'link_id' => null, 'link_event_id' => null, 'session_hash' => null,
            'minor' => 3000, 'currency' => 'USD', 'student_email' => null, 'payer_email' => null,
            'email_student' => false, 'email_payer' => false];
        $ctx = $g->sis->paymentSharing()->record(
            'checkout',
            $id,
            $definition,
            0,
            new \Domain\Shared\EventSourcing\EventContext(
                $scope['owner'],
                $g->sis->clock->now(),
                $id,
                reason: 'Fictional earlier checkout without a recorded method choice.'
            )
        );
        $row = ['purpose' => 'account', 'fee_id' => null, 'account_id' => $f->account->value,
            'owner_user_id' => $scope['owner']->value, 'amount_minor' => 3000, 'currency' => 'USD',
            'session_id' => 'pending:' . $id->value, 'status' => 'pending',
            'expires_at' => $g->sis->clock->now()->getTimestamp() + 3600,
            'context_event_id' => $ctx['event_id'], 'payer_link_id' => null];
        $row = $g->gateway->prepare($id, $row, 'card');
        $binding = $g->configuration->binding(['id' => $id->value] + $row);
        unset($binding['routing']);
        $row['sealed_gateway'] = $g->configuration->seal($binding);
        $g->campus->payments->add($id, $row);
        $before = $g->sis->sql->rows('sis_history_events');
        ksort($definition, SORT_STRING);
        self::assertSame('https://checkout.stripe.com/c/pay/fictional', $f->checkout->resume($f->account));
        $earlier = $g->sis->paymentSharing()->checkout($g->campus->payments->find($id));
        self::assertSame($definition, $earlier['definition']);
        self::assertSame($before, $g->sis->sql->rows('sis_history_events'));
        self::assertArrayNotHasKey('routing', $g->configuration->binding($g->campus->payments->find($id)));
    }
}
