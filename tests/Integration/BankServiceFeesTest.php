<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Payments\Exception\CapturePendingException;
use Domain\Payments\ValueObject\CaptureState;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\BankServiceFeeFixture;

final class BankServiceFeesTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/BankServiceFeeFixture.php';
    }

    public function testBothFeePurposesReserveTheFullBankAmountAndWaitForAuthenticatedReceipt(): void
    {
        foreach (['application', 'transcript'] as $purpose) {
            $f = new BankServiceFeeFixture($purpose);
            $payment = $f->start(null);
            $s = $f->g->sis;
            self::assertSame([], $s->sql->rows('sis_student_accounts'));
            if ($purpose === 'application') {
                self::assertSame([], $s->sql->rows('sis_students'));
            }
            $root = $s->feeLedger()->load($f->fee);
            self::assertSame(2500, CaptureState::held($root->captures()));
            self::assertSame(['ach'], $f->checkout->status($f->fee)['methods']);
            self::assertTrue($f->checkout->status($f->fee)['pending']['can_resume']);
            $f->observe($payment, 'processing');
            self::assertSame(1, $f->g->campus->worker($f->g->gateway)->run()['waiting']);
            self::assertFalse($f->checkout->status($f->fee)['pending']['can_resume']);
            self::assertFalse($s->fees()->show($f->fee, 'owner')['cleared']);
            self::assertSame([], $s->feeLedger()->load($f->fee)->state()['payments']);
            try {
                $s->transactions->run(fn () => $s->feeClearance()->apply(
                    $purpose,
                    $f->person,
                    $s->access->actor,
                    $f->target,
                    EntityId::generate(),
                    $s->access->actor
                ));
                self::fail('Pending bank money cleared a fee.');
            } catch (ValidationException) {
                self::assertNull($s->feeLedger()->load($f->fee)->state()['applied_to']);
            }
            $f->observe($payment, 'paid', 2500);
            self::assertSame(1, $f->g->campus->worker($f->g->gateway)->run()['done']);
            $state = $s->feeLedger()->load($f->fee)->state();
            self::assertTrue($state['cleared']);
            self::assertSame('bank_transfer', $state['payments'][$payment->value]['method']);
            self::assertSame($f->clearing->value, $state['payments'][$payment->value]['asset']['id']);
            $events = $s->sql->rows('sis_history_events');
            $f->observe($payment, 'paid', 2500);
            $f->g->campus->worker($f->g->gateway)->run();
            self::assertSame($events, $s->sql->rows('sis_history_events'));
            self::assertSame([], array_filter($f->g->client->calls, static fn (array $c): bool => $c[0] === 'capture'));
        }
    }

    public function testExpiredProcessingBankAttemptCannotBecomeAnotherCardOrBankCheckout(): void
    {
        $f = new BankServiceFeeFixture(dual: true);
        $payment = $f->start();
        $f->observe($payment, 'processing');
        $f->g->campus->worker($f->g->gateway)->run();
        $f->g->sis->clock->time = $f->g->sis->clock->time->modify('+2 hours');
        $f->g->campus->payments->expire($payment);
        $status = $f->checkout->status($f->fee);
        self::assertSame('processing', $status['pending']['state']);
        self::assertFalse($status['pending']['can_resume']);
        self::assertSame(0, $status['available_minor']);
        foreach (['ach', 'card'] as $method) {
            try {
                $f->start($method);
                self::fail('Local expiry admitted a second debit.');
            } catch (ValidationException) {
                self::assertCount(1, $f->g->sis->sql->rows('sis_portal_payments'));
            }
        }
        $f->observe($payment, 'cancelled');
        self::assertSame(1, $f->g->campus->worker($f->g->gateway)->run()['done']);
        self::assertNull($f->checkout->status($f->fee)['pending']);
        self::assertSame(2500, $f->checkout->status($f->fee)['available_minor']);
        self::assertNotSame($payment->value, $f->start('card')->value);
    }

    public function testExplicitChoiceAndResumesRetainOneOriginalConnectionAfterRoutingChanges(): void
    {
        $f = new BankServiceFeeFixture(dual: true);
        $before = $f->g->sis->sql->rows('sis_history_events');
        try {
            $f->start(null);
            self::fail('Two offered methods were chosen implicitly.');
        } catch (ValidationException) {
            self::assertSame($before, $f->g->sis->sql->rows('sis_history_events'));
            self::assertSame([], $f->g->sis->sql->rows('sis_portal_payments'));
        }
        $payment = $f->start('card');
        try {
            $f->start('ach');
            self::fail('An original fee checkout switched method.');
        } catch (ValidationException) {
            self::assertCount(1, $f->g->sis->sql->rows('sis_portal_payments'));
        }
        $f->g->save('route', ['purpose' => 'transcript', 'currency' => 'USD', 'version' => 2,
            'connection_id' => $f->bank->value]);
        $f->checkout->checkout($f->fee);
        self::assertSame(
            $f->g->connection->value,
            $f->g->configuration->binding($f->g->campus->payments->find($payment))['connection']['id']
        );
        self::assertCount(1, array_filter($f->g->client->calls, static fn (array $c): bool => $c[0] === 'checkout'));
    }

    public function testLateReturnRetainsTheAcceptedTranscriptRequestOriginalReceiptAndOriginalClearing(): void
    {
        $f = new BankServiceFeeFixture();
        $payment = $f->start();
        $f->observe($payment, 'paid', 2500);
        $f->g->campus->worker($f->g->gateway)->run();
        $request = EntityId::generate();
        $f->g->campus->service->requestTranscript($request, $f->student, 'pickup', '');
        $s = $f->g->sis;
        $requests = $s->sql->rows('sis_transcript_requests');
        $original = $s->feeLedger()->load($f->fee)->state();
        $f->g->save('connection', array_replace($f->g->input, ['id' => $f->bank->value, 'version' => 1,
            'collection' => 'ach', 'enabled' => false, 'secret' => '', 'webhook' => '',
            'asset_id' => $f->g->other->value]));
        $f->observe($payment, 'returned', 2500);
        self::assertSame(1, $f->g->campus->worker($f->g->gateway)->run()['done']);
        $state = $s->feeLedger()->load($f->fee)->state();
        self::assertFalse($state['cleared']);
        self::assertSame(0, $state['net_minor']);
        self::assertSame($original['payments'], $state['payments']);
        self::assertSame($original['applied_reference'], $state['applied_reference']);
        self::assertSame($requests, $s->sql->rows('sis_transcript_requests'));
        self::assertSame(2500, $state['bank_returns'][$payment->value]['minor']);
        $journals = $s->sql->rows('sis_journals');
        $last = $journals[array_key_last($journals)];
        $journal = $s->journalRepository()->get(new \Domain\Finance\ValueObject\JournalId($last['id']));
        $parts = [];
        foreach ($journal->lines() as $line) {
            $parts[$line->accountId->value] = $line->amount->minor;
        }
        self::assertSame(-2500, $parts[$f->clearing->value]);
        self::assertArrayNotHasKey($f->g->other->value, $parts);
        $period = $s->studentLedger()->overview('USD')['periods'][0];
        $scan = $s->studentLedger()->reconcile(new EntityId($period['id']));
        self::assertTrue($scan['done']);
        self::assertSame('0', $scan['ar_net_minor']);
        $events = $s->sql->rows('sis_history_events');
        $f->observe($payment, 'returned', 2500);
        $f->g->campus->worker($f->g->gateway)->run();
        self::assertSame($events, $s->sql->rows('sis_history_events'));
        $f->confirm($s->fees()->review(
            $f->fee,
            'payment',
            ['minor' => 2500, 'method' => 'cash',
            'reference' => 'Fictional replacement receipt'],
            'Fictional actual receipt after a returned bank payment.'
        ));
        $recovered = $s->feeLedger()->load($f->fee)->state();
        self::assertTrue($recovered['cleared']);
        $items = $s->fees()->timeline($f->fee, 'owner')['items'];
        $returned = array_column($items, null, 'action')['bank_return'];
        self::assertSame([
            'quote_minor' => 2500,
            'basis' => 'quote',
            'due_minor' => 2500,
            'excess_minor' => 0,
        ], $returned['balance_after']);
        self::assertSame(0, $s->feeLedger()->load($f->fee)->due());
        self::assertSame($original['applied_reference'], $recovered['applied_reference']);
        self::assertSame($requests, $s->sql->rows('sis_transcript_requests'));
    }

    public function testEarlierIndependentRefundSurvivesAFullBankReturnAndCannotBeIssuedAgain(): void
    {
        $f = new BankServiceFeeFixture();
        $payment = $f->start();
        $f->observe($payment, 'paid', 2500);
        $f->g->campus->worker($f->g->gateway)->run();
        $s = $f->g->sis;
        $f->confirm($s->fees()->review($f->fee, 'refund', ['payment_id' => $payment->value,
            'minor' => 500, 'reference' => 'Fictional earlier refund'], 'Fictional completed independent refund.'));
        $refunds = $s->feeLedger()->load($f->fee)->state()['refunds'];
        $f->observe($payment, 'returned', 2500);
        self::assertSame(1, $f->g->campus->worker($f->g->gateway)->run()['done']);
        $state = $s->feeLedger()->load($f->fee)->state();
        self::assertSame($refunds, $state['refunds']);
        self::assertSame(-500, $state['net_minor']);
        self::assertSame(3000, $s->feeLedger()->load($f->fee)->due());
        $history = $s->fees()->timeline($f->fee, 'owner')['items'];
        $decisions = array_column($history, null, 'action');
        self::assertArrayHasKey('capture_reserve', $decisions);
        self::assertSame(-500, $decisions['bank_return']['net_minor']);
        self::assertSame([
            'quote_minor' => 2500,
            'basis' => 'quote',
            'due_minor' => 3000,
            'excess_minor' => 0,
        ], $decisions['bank_return']['balance_after']);
        self::assertSame(500, $decisions['refund']['balance_after']['due_minor']);
        self::assertSame(2000, $decisions['refund']['net_minor']);
        foreach (['bank_return', 'refund'] as $action) {
            self::assertSame($decisions['payment']['version'], $decisions[$action]['payment_version']);
            self::assertNull($decisions[$action]['reason']);
            self::assertArrayNotHasKey('payment_id', $decisions[$action]);
            $trace = $s->fees()->timeline(
                $f->fee,
                'owner',
                paymentVersion: $decisions['payment']['version'],
                adjustmentVersion: $decisions[$action]['version'],
            );
            self::assertSame($decisions[$action], $trace['adjustment']);
            self::assertSame($action === 'refund' ? 2000 : -500, $trace['payment_net_after_minor']);
        }
        self::assertSame([
            'fee_id' => $f->fee->value,
            'payment' => $decisions['payment'],
            'adjustments' => array_map(static fn (array $item): array => [
                'version' => $item['version'],
                'action' => $item['action'],
                'payment_version' => $item['payment_version'],
                'recorded_at' => $item['recorded_at'],
                'minor' => $item['minor'],
                'currency' => $item['currency'],
            ], [$decisions['refund'], $decisions['bank_return']]),
            'refund_minor' => 500,
            'bank_return_minor' => 2500,
        ], $s->fees()->timeline($f->fee, 'owner', paymentVersion: $decisions['payment']['version']));
        $this->expectException(ValidationException::class);
        $s->fees()->review($f->fee, 'refund', ['payment_id' => $payment->value,
            'minor' => 1, 'reference' => 'Fictional duplicate refund'], 'Fictional refused additional refund.');
    }

    public function testActualApplicationSubmissionWaitsForReceiptAndItsOriginalRetrySurvivesALaterBankReturn(): void
    {
        $f = new BankServiceFeeFixture('application');
        $payment = $f->start();
        $s = $f->g->sis;
        $submit = static fn () => $f->forms->submit(
            $f->fee,
            $f->form,
            $f->person,
            $s->term,
            ['statement' => 'Fictional study plans.']
        );
        try {
            $submit();
            self::fail('An unverified bank debit submitted an application.');
        } catch (ValidationException) {
            self::assertSame([], $s->sql->rows('sis_applications'));
        }
        $f->observe($payment, 'paid', 2500);
        $f->g->campus->worker($f->g->gateway)->run();
        $application = $submit();
        $accepted = $s->sql->rows('sis_applications');
        $facts = $s->sql->rows('sis_history_events');
        $f->observe($payment, 'returned', 2500);
        self::assertSame(1, $f->g->campus->worker($f->g->gateway)->run()['done']);
        self::assertSame($accepted, $s->sql->rows('sis_applications'));
        self::assertSame($application->value, $submit()->value);
        self::assertSame($application->value, $s->feeLedger()->load($f->fee)->state()['applied_to']);
        $after = $s->sql->rows('sis_history_events');
        foreach ($facts as $fact) {
            self::assertContains($fact, $after);
        }
        self::assertSame([], $s->sql->rows('sis_students'));
    }

    public function testChangedRoutingDuringRequiredAuditRollsBackBeforeAnyProviderCall(): void
    {
        $audit = $this->createStub(\Domain\Audit\Repository\AuditTrail::class);
        $f = new BankServiceFeeFixture(dual: true, audit: $audit);
        $audit->method('record')->willReturnCallback(static function ($actor, string $action, $subject) use ($f): void {
            if ($action === 'service_fee.checkout_requested') {
                $f->g->save('route', ['purpose' => 'transcript', 'currency' => 'USD', 'version' => 2,
                    'connection_id' => $f->bank->value]);
            }
        });
        $events = $f->g->sis->sql->rows('sis_history_events');
        $calls = $f->g->client->calls;
        try {
            $f->start();
            self::fail('Stale fee routing created a provider session.');
        } catch (ConcurrentModificationException) {
            self::assertSame($events, $f->g->sis->sql->rows('sis_history_events'));
            self::assertSame($calls, $f->g->client->calls);
            self::assertSame([], $f->g->sis->sql->rows('sis_portal_payments'));
            self::assertSame(2, $f->g->setup->routing('transcript', 'USD')['version']);
        }
    }

    public function testUnpostedBankReturnBlocksOtherDecisionsAndRecoversAfterThePeriodOpens(): void
    {
        $f = new BankServiceFeeFixture();
        $payment = $f->start();
        $f->observe($payment, 'paid', 2500);
        $f->g->campus->worker($f->g->gateway)->run();
        $s = $f->g->sis;
        $s->clock->time = $s->clock->time->modify('+1 month');
        $f->observe($payment, 'returned', 2500);
        self::assertSame(1, $f->g->campus->worker($f->g->gateway)->run()['waiting']);
        $root = $s->feeLedger()->load($f->fee);
        self::assertSame('return_pending', $root->captures()[$payment->value]['state']);
        self::assertFalse($root->cleared());
        self::assertSame(2500, $root->net());
        try {
            $s->fees()->review($f->fee, 'refund', ['payment_id' => $payment->value,
                'minor' => 1, 'reference' => 'Fictional blocked refund'], 'Fictional refund before return posting.');
            self::fail('An unposted bank return allowed another fee decision.');
        } catch (CapturePendingException) {
            self::assertSame([], $root->state()['refunds']);
        }
        $review = $s->studentLedger()->reviewPeriod(
            'USD',
            'Fictional September',
            '2026-09-01',
            '2026-09-30',
            'Open the fictional fee return posting period.'
        );
        $s->studentLedger()->confirm($review['review_token']);
        $f->observe($payment, 'returned', 2500);
        self::assertSame(1, $f->g->campus->worker($f->g->gateway)->run()['done']);
        self::assertSame(0, $s->feeLedger()->load($f->fee)->net());
    }

    public function testInterveningReceiptWithholdsAnUnreservableBankUrlWithoutReducingItsOriginalAmount(): void
    {
        $f = new BankServiceFeeFixture();
        $f->g->client->onCheckout = static function () use ($f): void {
            $f->confirm($f->g->sis->fees()->review($f->fee, 'payment', ['minor' => 1000,
                'method' => 'cash', 'reference' => 'Fictional intervening receipt'], 'Fictional actual cash receipt.'));
        };
        try {
            $f->start();
            self::fail('An unreserved bank URL was exposed.');
        } catch (\DomainException) {
            $rows = $f->g->sis->sql->rows('sis_portal_payments');
            self::assertCount(1, $rows);
            self::assertSame(2500, (int) $rows[0]['amount_minor']);
            $root = $f->g->sis->feeLedger()->load($f->fee);
            self::assertSame(1000, $root->net());
            self::assertSame(0, $root->captures()[$rows[0]['id']]['plan']['minor']);
            self::assertFalse($f->checkout->status($f->fee)['pending']['can_resume']);
        }
    }

    public function testReceivedBankMoneyWaitsForPostingWithoutClearingOrCollectingAgain(): void
    {
        $f = new BankServiceFeeFixture();
        $payment = $f->start();
        $s = $f->g->sis;
        $s->clock->time = $s->clock->time->modify('+1 month');
        $f->observe($payment, 'paid', 2500);
        self::assertSame(1, $f->g->campus->worker($f->g->gateway)->run()['waiting']);
        $root = $s->feeLedger()->load($f->fee);
        self::assertSame('received', $root->captures()[$payment->value]['state']);
        self::assertFalse($root->cleared());
        self::assertSame([], $root->state()['payments']);
        $review = $s->studentLedger()->reviewPeriod(
            'USD',
            'Fictional receipt recovery',
            '2026-09-01',
            '2026-09-30',
            'Open the fictional bank receipt posting period.'
        );
        $s->studentLedger()->confirm($review['review_token']);
        $f->observe($payment, 'paid', 2500);
        self::assertSame(1, $f->g->campus->worker($f->g->gateway)->run()['done']);
        self::assertTrue($s->feeLedger()->load($f->fee)->cleared());
        self::assertCount(1, $s->sql->rows('sis_portal_payments'));
        self::assertCount(1, array_filter($f->g->client->calls, static fn (array $c): bool => $c[0] === 'checkout'));
    }

    public function testAnExpiredUncertainCardCapturePreventsAReplacementBankAuthorization(): void
    {
        $f = new BankServiceFeeFixture(dual: true);
        $payment = $f->start('card');
        $f->g->client->onPerform = static fn (): never => throw new \RuntimeException('Fictional uncertain capture.');
        self::assertSame(1, $f->g->campus->worker($f->g->gateway)->run()['waiting']);
        $f->g->sis->clock->time = $f->g->sis->clock->time->modify('+2 hours');
        $f->g->campus->payments->expire($payment);
        self::assertSame('card', $f->checkout->status($f->fee)['pending']['collection']);
        self::assertFalse($f->checkout->status($f->fee)['pending']['can_resume']);
        self::assertSame(0, $f->checkout->status($f->fee)['available_minor']);
        $calls = $f->g->client->calls;
        try {
            $f->start();
            self::fail('An unresolved card capture admitted a bank replacement.');
        } catch (ValidationException) {
            self::assertSame($calls, $f->g->client->calls);
            self::assertCount(1, $f->g->sis->sql->rows('sis_portal_payments'));
        }
    }
}
