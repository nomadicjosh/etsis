<?php

declare(strict_types=1);

namespace Tests\Unit;

use Infrastructure\Communications\CurlTwilioSmsHttp;
use Infrastructure\Communications\TwilioSmsGateway;
use Infrastructure\Communications\TwilioSmsHttp;
use PHPUnit\Framework\TestCase;

final class TwilioSmsGatewayTest extends TestCase
{
    private function settings(): array
    {
        return ['account_sid' => 'AC' . str_repeat('a', 32), 'auth_token' => str_repeat('b', 32),
            'verify_service_sid' => 'VA' . str_repeat('c', 32), 'messaging_service_sid' => 'MG' . str_repeat('d', 32)];
    }

    private function transport(array $response): TwilioSmsHttp
    {
        return new class ($response) implements TwilioSmsHttp {
            public array $calls = [];
            public function __construct(public array $response)
            {
            }
            public function post(string $url, array $credentials, array $fields): array
            {
                $this->calls[] = [$url, $credentials, $fields];
                return $this->response;
            }
        };
    }

    public function testTwilioPublishedSignatureVectorAndAllAdditionalFieldsAreAuthenticated(): void
    {
        $gateway = new TwilioSmsGateway($this->transport([]));
        $url = 'https://example.com/myapp.php?foo=1&bar=2';
        $fields = ['CallSid' => 'CA1234567890ABCDE', 'Caller' => '+14158675310', 'Digits' => '1234',
            'From' => '+14158675310', 'To' => '+18005551212'];
        self::assertTrue($gateway->authentic('12345', $url, $fields, 'L/OH5YylLD5NRKLltdqwSvS0BnU='));
        $fields['UnrecognizedFutureParameter'] = 'fictional';
        self::assertFalse($gateway->authentic('12345', $url, $fields, 'L/OH5YylLD5NRKLltdqwSvS0BnU='));
        self::assertFalse($gateway->authentic('12345', $url . 'changed', [], 'forged'));
    }

    public function testSmsVerificationAndChecksPinTheExactAccountServiceAndVerification(): void
    {
        $config = $this->settings();
        $sid = 'VE' . str_repeat('e', 32);
        $http = $this->transport(['account_sid' => $config['account_sid'],
            'service_sid' => $config['verify_service_sid'],
            'sid' => $sid, 'to' => '+15005550006', 'channel' => 'sms', 'status' => 'pending']);
        $gateway = new TwilioSmsGateway($http);
        self::assertSame($sid, $gateway->start($config, '+15005550006'));
        self::assertSame(['To' => '+15005550006', 'Channel' => 'sms'], $http->calls[0][2]);
        self::assertStringStartsWith('https://verify.twilio.com/', $http->calls[0][0]);
        $http->response['status'] = 'approved';
        $http->response['valid'] = true;
        self::assertTrue($gateway->check($config, $sid, '123456'));
        self::assertSame(['VerificationSid' => $sid, 'Code' => '123456'], $http->calls[1][2]);
        $http->response['sid'] = 'VE' . str_repeat('f', 32);
        $this->expectException(\DomainException::class);
        $gateway->check($config, $sid, '123456');
    }

    public function testMessageRequestUsesOneServiceShortValidityAndProviderPrivacyOptions(): void
    {
        $config = $this->settings();
        $sid = 'SM' . str_repeat('f', 32);
        $http = $this->transport(['account_sid' => $config['account_sid'],
            'messaging_service_sid' => $config['messaging_service_sid'], 'sid' => $sid, 'status' => 'accepted']);
        $gateway = new TwilioSmsGateway($http);
        self::assertSame(
            $sid,
            $gateway->send($config, '+15005550006', 'Fictional text.', 'https://campus.example.invalid/status/')
        );
        $fields = $http->calls[0][2];
        self::assertSame('300', $fields['ValidityPeriod']);
        self::assertSame('discard', $fields['ContentRetention']);
        self::assertSame('obfuscate', $fields['AddressRetention']);
        self::assertSame($config['messaging_service_sid'], $fields['MessagingServiceSid']);
        $http->response['account_sid'] = 'AC' . str_repeat('0', 32);
        $this->expectException(\DomainException::class);
        $gateway->send($config, '+15005550006', 'Fictional text.', 'https://campus.example.invalid/status/');
    }

    public function testHttpAdapterRefusesUnsupportedEndpointsBeforeAnyNetworkOrCredentialUse(): void
    {
        foreach (
            ['http://api.twilio.com/', 'https://localhost/', 'https://api.twilio.com:443/',
            'https://secret@api.twilio.com/', 'https://api.twilio.com/unknown',
            'https://verify.twilio.com/v2/Services/invalid/Verifications'] as $url
        ) {
            try {
                new CurlTwilioSmsHttp()->post($url, ['account_sid' => 'fictional', 'auth_token' => 'secret'], []);
                self::fail('An unsupported endpoint was admitted.');
            } catch (\DomainException $error) {
                self::assertStringNotContainsString('secret', $error->getMessage());
            }
        }
    }
}
