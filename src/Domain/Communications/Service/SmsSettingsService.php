<?php

declare(strict_types=1);

namespace Domain\Communications\Service;

use Domain\Audit\Repository\AuditTrail;
use Domain\Communications\Repository\SmsRepository;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Service\EmailVerificationPolicy;
use Throwable;

use function Codefy\Framework\Helpers\trans;

/** Reviewed encrypted provider configuration; reading or saving never sends a text. */
final readonly class SmsSettingsService
{
    public const string ID = '00000000000000000000000001';

    public function __construct(
        private SmsRepository $records,
        private MessageCipher $cipher,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private EmailVerificationPolicy $origin,
    ) {
    }

    private function authorize(?EntityId $expected = null): EntityId
    {
        $actor = $this->access->requirePermission('sis:communications:sms:manage');
        if ($expected !== null && $expected->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return $actor;
    }

    /** Internal configuration only. Controllers must use view(), never expose this result. */
    public function configuration(bool $lock = false): array
    {
        $row = $this->records->settings($lock);
        $config = $row['protected_data'] === null ? ['enabled' => false] : $this->open($row['protected_data']);
        return $row + ['config' => $config];
    }

    public function ready(bool $lock = false): array
    {
        $config = $this->configuration($lock)['config'];
        if (($config['enabled'] ?? false) !== true) {
            throw new \DomainException(trans('Institutional text messaging is not available.'));
        }
        return $config;
    }

    public function view(): array
    {
        $actor = $this->authorize();
        $row = $this->configuration();
        $result = $this->publicConfiguration($row['config']) + ['version' => (int) $row['version']];
        $this->authorize($actor);
        return $result;
    }

    private function publicConfiguration(#[\SensitiveParameter] array $config): array
    {
        return [
            'enabled' => $config['enabled'] ?? false,
            'account_sid' => $config['account_sid'] ?? '',
            'verify_service_sid' => $config['verify_service_sid'] ?? '',
            'messaging_service_sid' => $config['messaging_service_sid'] ?? '',
            'sender_label' => $config['sender_label'] ?? '',
            'allowed_prefixes' => $config['allowed_prefixes'] ?? [],
            'consent_days' => $config['consent_days'] ?? 90,
            'token_configured' => !empty($config['auth_token']),
            'inbound_url' => $this->callback('inbound'),
        ];
    }

    public function review(#[\SensitiveParameter] array $input, int $version, bool $qualified): array
    {
        $actor = $this->authorize();
        $row = $this->configuration();
        if ((int) $row['version'] !== $version) {
            throw new ConcurrentModificationException();
        }
        $old = $row['config'];
        $enabled = $input['enabled'] ?? null;
        if (!is_bool($enabled)) {
            throw new \InvalidArgumentException(trans('Choose whether institutional text messaging is enabled.'));
        }
        $config = ['enabled' => $enabled];
        $identifiers = ['account_sid' => 'AC', 'verify_service_sid' => 'VA', 'messaging_service_sid' => 'MG'];
        foreach ($identifiers as $field => $prefix) {
            $value = $input[$field] ?? '';
            if (!is_string($value) || ($value !== '' && !preg_match('/^' . $prefix . '[a-fA-F0-9]{32}$/D', $value))) {
                throw new \InvalidArgumentException(trans('Provide valid Twilio account and service identifiers.'));
            }
            $config[$field] = $value;
        }
        $token = $input['auth_token'] ?? '';
        if (!is_string($token) || ($token !== '' && !preg_match('/^[a-fA-F0-9]{32}$/D', $token))) {
            throw new \InvalidArgumentException(trans('Provide a valid Twilio authentication token.'));
        }
        $config['auth_token'] = $token === '' ? ($old['auth_token'] ?? '') : $token;
        $label = $input['sender_label'] ?? '';
        if (!is_string($label) || mb_strlen($label) > 50 || preg_match('/[\x00-\x1f\x7f]/', $label)) {
            throw new \InvalidArgumentException(trans('Use an institutional sender label of up to 50 characters.'));
        }
        $config['sender_label'] = trim($label);
        $prefixes = $input['allowed_prefixes'] ?? [];
        if (!is_array($prefixes) || !array_is_list($prefixes) || count($prefixes) > 12) {
            throw new \InvalidArgumentException(trans('Choose up to twelve allowed international dialing prefixes.'));
        }
        foreach ($prefixes as $prefix) {
            if (!is_string($prefix) || !preg_match('/^\+[1-9][0-9]{0,4}$/D', $prefix)) {
                throw new \InvalidArgumentException(trans('Use international dialing prefixes such as +1 or +44.'));
            }
        }
        $config['allowed_prefixes'] = array_values(array_unique($prefixes));
        sort($config['allowed_prefixes']);
        $days = $input['consent_days'] ?? 90;
        if (!is_int($days) || $days < 30 || $days > 365) {
            throw new \InvalidArgumentException(trans(
                'Choose a mobile re-verification interval between 30 and 365 days.'
            ));
        }
        $config['consent_days'] = $days;
        $config['lookup_key'] = $old['lookup_key'] ?? bin2hex(random_bytes(32));
        $config['previous_tokens'] = array_values(array_filter(
            $old['previous_tokens'] ?? [],
            fn (array $item): bool => $item['expires'] > $this->clock->now()->getTimestamp(),
        ));
        if (!empty($old['auth_token']) && $config['auth_token'] !== $old['auth_token']) {
            $config['previous_tokens'] = array_slice([
                ['token' => $old['auth_token'], 'expires' => $this->clock->now()->getTimestamp() + 86400],
                ...$config['previous_tokens'],
            ], 0, 2);
        }
        if (
            $enabled && (!$qualified || $config['account_sid'] === '' || $config['verify_service_sid'] === ''
            || $config['messaging_service_sid'] === '' || $config['auth_token'] === ''
            || $config['sender_label'] === '' || $config['allowed_prefixes'] === [])
        ) {
            throw new \InvalidArgumentException(trans(
                'Complete and qualify the Twilio services, sender, consent and opt-out setup before enabling '
                . 'texts.'
            ));
        }
        $proof = ['kind' => 'sms-settings', 'actor' => $actor->value, 'version' => $version,
            'expires' => $this->clock->now()->getTimestamp() + 1200, 'config' => $config];
        $this->authorize($actor);
        return ['review_token' => $this->cipher->seal(json_encode($proof, JSON_THROW_ON_ERROR)),
            'settings' => $this->publicConfiguration($config)];
    }

    public function confirm(#[\SensitiveParameter] string $token): array
    {
        $actor = $this->authorize();
        $proof = $this->open($token);
        if (($proof['kind'] ?? null) !== 'sms-settings' || ($proof['actor'] ?? null) !== $actor->value) {
            throw new AccessDeniedException();
        }
        $this->transactions->run(function () use ($actor, $proof): void {
            $row = $this->configuration(true);
            if (
                $proof['expires'] <= $this->clock->now()->getTimestamp()
                || $proof['version'] !== (int) $row['version']
            ) {
                throw new ConcurrentModificationException();
            }
            $this->records->saveSettings(['version' => $proof['version'] + 1,
                'protected_data' => $this->cipher->seal(json_encode($proof['config'], JSON_THROW_ON_ERROR)),
            ], $proof['version']);
            $this->audit->record($actor, 'sms.settings_updated', new EntityId(self::ID));
            $this->authorize($actor);
            if ($proof['expires'] <= $this->clock->now()->getTimestamp()) {
                throw new ConcurrentModificationException();
            }
        });
        return $this->view();
    }

    public function context(#[\SensitiveParameter] array $config): string
    {
        return hash('sha256', json_encode(array_intersect_key($config, array_flip([
            'account_sid', 'verify_service_sid', 'messaging_service_sid',
            'sender_label', 'allowed_prefixes', 'consent_days',
        ])), JSON_THROW_ON_ERROR));
    }

    public function phoneKey(#[\SensitiveParameter] string $phone, #[\SensitiveParameter] array $config): string
    {
        return hash_hmac('sha256', 'etsis.sms.phone:' . $phone, $config['lookup_key']);
    }

    public function callback(string $action, ?EntityId $delivery = null): string
    {
        return $this->origin->origin() . '/integrations/twilio/sms/' . $action
        . ($delivery === null ? '' : '/' . $delivery->value) . '/';
    }

    public function open(#[\SensitiveParameter] string $sealed): array
    {
        try {
            if (strlen($sealed) > 32768) {
                throw new \RuntimeException();
            }
            $result = json_decode($this->cipher->open($sealed), true, 12, JSON_THROW_ON_ERROR);
            if (!is_array($result)) {
                throw new \RuntimeException();
            }
            return $result;
        } catch (Throwable) {
            throw new \DomainException(trans('The protected text-messaging record is unavailable.'));
        }
    }
}
