<?php

declare(strict_types=1);

namespace Infrastructure\Communications;

use Domain\Communications\Service\SmsGateway;

final readonly class TwilioSmsGateway implements SmsGateway
{
    public function __construct(private TwilioSmsHttp $http)
    {
    }

    public function start(#[\SensitiveParameter] array $settings, #[\SensitiveParameter] string $phone): string
    {
        $response = $this->http->post('https://verify.twilio.com/v2/Services/'
            . $settings['verify_service_sid'] . '/Verifications', $settings, ['To' => $phone, 'Channel' => 'sms']);
        $this->verification($response, $settings);
        if (
            ($response['status'] ?? null) !== 'pending' || ($response['to'] ?? null) !== $phone
            || ($response['channel'] ?? null) !== 'sms'
        ) {
            throw new \DomainException('Verification could not be confirmed.');
        }
        return $response['sid'];
    }

    public function check(
        #[\SensitiveParameter] array $settings,
        string $verification,
        #[\SensitiveParameter] string $code,
    ): bool {
        if (!preg_match('/^VE[a-fA-F0-9]{32}$/D', $verification)) {
            throw new \DomainException('Verification could not be confirmed.');
        }
        $response = $this->http->post(
            'https://verify.twilio.com/v2/Services/'
            . $settings['verify_service_sid'] . '/VerificationCheck',
            $settings,
            ['VerificationSid' => $verification, 'Code' => $code]
        );
        $this->verification($response, $settings);
        if (
            $response['sid'] !== $verification
            || !in_array($response['status'] ?? null, ['pending', 'approved'], true)
        ) {
            throw new \DomainException('Verification could not be confirmed.');
        }
        if ($response['status'] === 'approved' && ($response['valid'] ?? null) !== true) {
            throw new \DomainException('Verification could not be confirmed.');
        }
        return $response['status'] === 'approved';
    }

    private function verification(#[\SensitiveParameter] array $response, #[\SensitiveParameter] array $settings): void
    {
        if (
            ($response['account_sid'] ?? null) !== $settings['account_sid']
            || ($response['service_sid'] ?? null) !== $settings['verify_service_sid']
            || !is_string($response['sid'] ?? null) || !preg_match('/^VE[a-fA-F0-9]{32}$/D', $response['sid'])
        ) {
            throw new \DomainException('Verification could not be confirmed.');
        }
    }

    public function send(
        #[\SensitiveParameter] array $settings,
        #[\SensitiveParameter] string $phone,
        #[\SensitiveParameter] string $message,
        string $callback,
    ): string {
        $response = $this->http->post('https://api.twilio.com/2010-04-01/Accounts/'
            . $settings['account_sid'] . '/Messages.json', $settings, [
                'To' => $phone, 'MessagingServiceSid' => $settings['messaging_service_sid'], 'Body' => $message,
                'StatusCallback' => $callback, 'ValidityPeriod' => '300',
                'ContentRetention' => 'discard', 'AddressRetention' => 'obfuscate',
            ]);
        if (
            ($response['account_sid'] ?? null) !== $settings['account_sid']
            || ($response['messaging_service_sid'] ?? null) !== $settings['messaging_service_sid']
            || !is_string($response['sid'] ?? null) || !preg_match('/^SM[a-fA-F0-9]{32}$/D', $response['sid'])
            || !in_array($response['status'] ?? null, ['accepted', 'queued', 'sending', 'sent', 'delivered'], true)
        ) {
            throw new \DomainException('Text-message acceptance could not be confirmed.');
        }
        return $response['sid'];
    }

    public function authentic(
        #[\SensitiveParameter] string $token,
        string $url,
        #[\SensitiveParameter] array $fields,
        #[\SensitiveParameter] string $signature,
    ): bool {
        if (strlen($signature) > 128 || count($fields) > 128) {
            return false;
        }
        // Twilio's documented form-POST signature contract; no JSON/bodySHA256 webhook is admitted here.
        ksort($fields, SORT_STRING);
        $value = $url;
        foreach ($fields as $key => $field) {
            if (!is_string($key) || !is_string($field)) {
                return false;
            }
            $value .= $key . $field;
        }
        return hash_equals(base64_encode(hash_hmac('sha1', $value, $token, true)), $signature);
    }
}
