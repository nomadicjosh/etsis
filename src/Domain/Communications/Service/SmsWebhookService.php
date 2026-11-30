<?php

declare(strict_types=1);

namespace Domain\Communications\Service;

use Domain\Communications\Repository\SmsRepository;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;

/** Authenticated provider observations only. START never grants consent or account access. */
final readonly class SmsWebhookService
{
    public function __construct(
        private SmsRepository $records,
        private SmsSettingsService $settings,
        private SmsGateway $gateway,
        private MessageCipher $cipher,
        private UnitOfWork $transactions,
        private Clock $clock,
    ) {
    }

    public function receive(
        string $action,
        ?EntityId $delivery,
        #[\SensitiveParameter] array $fields,
        #[\SensitiveParameter] string $signature,
    ): void {
        if (!in_array($action, ['inbound', 'status'], true) || ($action === 'status') !== ($delivery !== null)) {
            throw new AccessDeniedException();
        }
        $this->transactions->run(function () use ($action, $delivery, $fields, $signature): void {
            $config = $this->settings->configuration(true)['config'];
            $url = $this->settings->callback($action, $delivery);
            $tokens = [$config['auth_token'] ?? ''];
            foreach ($config['previous_tokens'] ?? [] as $prior) {
                if ($prior['expires'] > $this->clock->now()->getTimestamp()) {
                    $tokens[] = $prior['token'];
                }
            }
            if (
                ($fields['AccountSid'] ?? null) !== ($config['account_sid'] ?? null)
                || !array_any($tokens, fn (string $token): bool => $token !== ''
                    && $this->gateway->authentic($token, $url, $fields, $signature))
            ) {
                throw new AccessDeniedException();
            }
            if (
                !is_string($fields['MessageSid'] ?? null)
                || !preg_match('/^SM[a-fA-F0-9]{32}$/D', $fields['MessageSid'])
            ) {
                throw new AccessDeniedException();
            }
            if ($action === 'inbound') {
                $this->inbound($config, $fields);
            } else {
                $this->status($delivery, $config, $fields);
            }
        });
    }

    private function inbound(#[\SensitiveParameter] array $config, #[\SensitiveParameter] array $fields): void
    {
        // Provider Advanced Opt-Out interprets configured keywords. Never execute or retain an incoming body.
        if (($fields['MessagingServiceSid'] ?? null) !== $config['messaging_service_sid']) {
            throw new AccessDeniedException();
        }
        if (($fields['OptOutType'] ?? null) !== 'STOP') {
            return;
        }
        $phone = $fields['From'] ?? '';
        if (!is_string($phone) || !preg_match('/^\+[1-9][0-9]{7,14}$/D', $phone)) {
            throw new AccessDeniedException();
        }
        $key = $this->settings->phoneKey($phone, $config);
        $row = $this->records->byPhoneKey($key);
        if ($row === null) {
            return;
        }
        $this->records->lockPerson(new EntityId($row['id']));
        $row = $this->records->byPhoneKey($key);
        if ($row === null || ($row['state'] === 'off' && (int) $row['blocked'] === 1)) {
            return;
        }
        $version = (int) $row['version'];
        $this->records->savePreference(array_replace($row, [
            'version' => $version + 1, 'state' => 'off', 'blocked' => 1,
            'consent_id' => null, 'protected_data' => null,
            'phone_key' => hash('sha256', 'released-sms-contact:' . random_bytes(32)),
        ]), $version);
        // This is the authenticated provider's suppression, not a fabricated staff/person action.
    }

    private function status(EntityId $delivery, array $config, #[\SensitiveParameter] array $fields): void
    {
        $row = $this->records->delivery($delivery);
        $phone = $fields['To'] ?? '';
        if (
            $row === null || !is_string($phone)
            || ($fields['MessagingServiceSid'] ?? null) !== $config['messaging_service_sid']
            || !hash_equals($row['phone_key'], $this->settings->phoneKey($phone, $config))
        ) {
            throw new AccessDeniedException();
        }
        $data = $row['protected_data'] === null ? [] : $this->settings->open($row['protected_data']);
        if (isset($data['sid']) && $data['sid'] !== $fields['MessageSid']) {
            throw new AccessDeniedException();
        }
        $state = $fields['MessageStatus'] ?? '';
        $ranks = ['queued' => 0, 'accepted' => 0, 'sending' => 1, 'sent' => 2,
            'delivered' => 3, 'failed' => 3, 'undelivered' => 3, 'canceled' => 3];
        if (!isset($ranks[$state]) || $ranks[$state] < ($ranks[$row['state']] ?? 0)) {
            return;
        }
        if (($ranks[$row['state']] ?? 0) === 3 && $row['state'] !== $state) {
            // Contradictory terminal receipts require human review, never automatic resend or rewriting success.
            $data['conflict'] = true;
        } else {
            $row['state'] = $state;
        }
        if (isset($data['sid']) && $row['state'] === $state && !isset($data['conflict'])) {
            $existing = $this->settings->open($row['protected_data']);
            if (($existing['status'] ?? null) === $state) {
                return;
            }
        }
        $data['sid'] = $fields['MessageSid'];
        $data['status'] = $row['state'];
        $data['observed_at'] = $this->clock->now()->getTimestamp();
        $this->records->saveDelivery(['id' => $delivery->value, 'version' => (int) $row['version'] + 1,
            'state' => $row['state'], 'protected_data' => $this->cipher->seal(json_encode($data, JSON_THROW_ON_ERROR)),
        ], (int) $row['version']);
    }
}
