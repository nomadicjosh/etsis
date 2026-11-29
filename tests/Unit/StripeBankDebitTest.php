<?php

declare(strict_types=1);

namespace Tests\Unit;

use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Payments\StripeGatewayClient;
use PHPUnit\Framework\TestCase;

final class StripeBankDebitTest extends TestCase
{
    private function fixture(): array
    {
        $id = EntityId::generate()->value;
        $connection = EntityId::generate()->value;
        $metadata = ['sis_payment_id' => $id, 'sis_connection_id' => $connection, 'sis_connection_version' => '1'];
        $pi = ['id' => 'pi_fictional', 'object' => 'payment_intent', 'capture_method' => 'automatic',
            'amount' => 1000, 'amount_received' => 0, 'amount_capturable' => 0, 'currency' => 'usd',
            'livemode' => false, 'metadata' => $metadata, 'payment_method_types' => ['us_bank_account'],
            'status' => 'processing', 'latest_charge' => ['id' => 'ch_fictional', 'object' => 'charge',
                'payment_intent' => 'pi_fictional', 'amount' => 1000, 'currency' => 'usd', 'disputed' => false,
                'payment_method_details' => ['type' => 'us_bank_account']]];
        $session = ['id' => 'cs_test_fictional', 'object' => 'checkout.session', 'mode' => 'payment',
            'livemode' => false, 'url' => 'https://checkout.stripe.com/c/pay/fictional',
            'client_reference_id' => $id, 'metadata' => $metadata, 'amount_total' => 1000, 'currency' => 'usd',
            'status' => 'complete', 'payment_method_types' => ['us_bank_account'], 'payment_intent' => $pi];
        $binding = ['capture' => 'bank_debit', 'payment' => ['id' => $id, 'purpose' => 'account',
            'amount_minor' => 1000, 'currency' => 'USD', 'expires_at' => time() + 3600],
            'connection' => ['id' => $connection, 'version' => 1, 'secret' => 'sk_test_fictional', 'live' => false]];
        return [$binding, $session];
    }

    private function client(array &$session, array &$requests, array &$disputes): StripeGatewayClient
    {
        $http = $this->createStub(\Stripe\HttpClient\ClientInterface::class);
        $http->method('request')->willReturnCallback(static function (
            $method,
            $url,
            $headers,
            $params
        ) use (
            &$session,
            &$requests,
            &$disputes
        ): array {
            $path = parse_url($url, PHP_URL_PATH);
            $requests[] = ['method' => $method, 'path' => $path, 'params' => $params];
            $result = $path === '/v1/disputes' ? $disputes : ($path === '/v1/account'
                ? ['object' => 'account', 'id' => 'acct_fictional', 'charges_enabled' => true,
                    'capabilities' => ['us_bank_account_ach_payments' => 'active']] : $session);
            return [json_encode($result, JSON_THROW_ON_ERROR), 200, []];
        });
        return new StripeGatewayClient($http);
    }

    public function testHostedBankCheckoutUsesOnlyInstantVerificationAndNeverManualCardCapture(): void
    {
        [$binding, $session] = $this->fixture();
        $requests = $disputes = [];
        $client = $this->client($session, $requests, $disputes);
        self::assertTrue($client->bankReady('sk_test_fictional'));
        $client->checkout($binding, 'https://campus.example.invalid');
        $p = $requests[1]['params'];
        self::assertSame(['us_bank_account'], $p['payment_method_types']);
        self::assertSame('automatic', $p['payment_intent_data']['capture_method']);
        self::assertSame('instant', $p['payment_method_options']['us_bank_account']['verification_method']);
        self::assertSame(
            ['payment_method'],
            $p['payment_method_options']['us_bank_account']['financial_connections']['permissions']
        );
        self::assertSame('processing', $client->inspect($binding, $session['id'])['state']);
        $session['payment_intent']['status'] = 'succeeded';
        $session['payment_intent']['amount_received'] = 1000;
        self::assertSame('paid', $client->inspect($binding, $session['id'])['state']);
        $this->expectException(\DomainException::class);
        $client->perform($binding, []);
    }

    public function testOnlyAnAuthenticatedExactFullLostBankDisputeCanBecomeAReturn(): void
    {
        [$binding, $session] = $this->fixture();
        $session['payment_intent']['status'] = 'succeeded';
        $session['payment_intent']['amount_received'] = 1000;
        $session['payment_intent']['latest_charge']['disputed'] = true;
        $disputes = ['object' => 'list', 'has_more' => false, 'data' => [['id' => 'du_fictional',
            'object' => 'dispute', 'payment_intent' => 'pi_fictional', 'charge' => 'ch_fictional',
            'livemode' => false, 'amount' => 1000, 'currency' => 'usd', 'status' => 'lost',
            'payment_method_details' => ['type' => 'us_bank_account']]]];
        $requests = [];
        $client = $this->client($session, $requests, $disputes);
        self::assertSame('returned', $client->inspect($binding, $session['id'])['state']);
        self::assertSame(['payment_intent' => 'pi_fictional', 'limit' => 2], $requests[1]['params']);
        $disputes['data'][0]['payment_method_details'] = null;
        self::assertSame('returned', $client->inspect($binding, $session['id'])['state']);
        foreach (
            [['amount', 500], ['status', 'needs_response'], ['charge', 'ch_other'], ['livemode', true]] as [$k, $v]
        ) {
            $old = $disputes['data'][0][$k];
            $disputes['data'][0][$k] = $v;
            self::assertSame('return_review', $client->inspect($binding, $session['id'])['state']);
            $disputes['data'][0][$k] = $old;
        }
        $disputes['has_more'] = true;
        self::assertSame('return_review', $client->inspect($binding, $session['id'])['state']);
    }

    public function testExpiryDoesNotCancelAProcessingDebitAndFailedCompletedPaymentsHaveNoMoney(): void
    {
        [$binding, $session] = $this->fixture();
        $requests = $disputes = [];
        $client = $this->client($session, $requests, $disputes);
        $session['status'] = 'expired';
        self::assertSame('processing', $client->inspect($binding, $session['id'])['state']);
        $session['payment_intent']['status'] = 'requires_payment_method';
        self::assertSame('cancelled', $client->inspect($binding, $session['id'])['state']);
        $session['status'] = 'complete';
        self::assertSame('cancelled', $client->inspect($binding, $session['id'])['state']);
        $session['payment_intent']['payment_method_types'] = ['card'];
        $this->expectException(\DomainException::class);
        $client->inspect($binding, $session['id']);
    }

    public function testApplicationAndTranscriptBankCheckoutsRetainTheirPurposeAndReturnDestination(): void
    {
        $destinations = ['application' => '/portal/apply/', 'transcript' => '/portal/student/transcripts/'];
        foreach ($destinations as $purpose => $return) {
            [$binding, $session] = $this->fixture();
            $binding['payment']['purpose'] = $purpose;
            $requests = $disputes = [];
            $client = $this->client($session, $requests, $disputes);
            $client->checkout($binding, 'https://campus.example.invalid');
            $params = $requests[0]['params'];
            self::assertSame(['us_bank_account'], $params['payment_method_types']);
            self::assertSame('automatic', $params['payment_intent_data']['capture_method']);
            self::assertStringStartsWith('https://campus.example.invalid' . $return, $params['success_url']);
            self::assertSame($binding['payment']['id'], $params['client_reference_id']);
        }
    }
}
