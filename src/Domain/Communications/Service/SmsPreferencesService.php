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
use Throwable;

use function Codefy\Framework\Helpers\trans;

/** Owner-controlled current proof and consent. No profile writer, historical archive or code storage. */
final readonly class SmsPreferencesService
{
    public const string CONSENT_POLICY = 'institutional-operational-sms-1';

    public function __construct(
        private SmsRepository $records,
        private SmsSettingsService $settings,
        private SmsGateway $gateway,
        private MessageCipher $cipher,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {
    }

    public function currentPerson(): EntityId
    {
        return $this->records->personForUser($this->access->authenticatedUserId());
    }

    private function authorize(EntityId $person, bool $ownerOnly = false, ?EntityId $expected = null): EntityId
    {
        $actor = $this->access->authenticatedUserId();
        $owner = $this->records->owner($person, $ownerOnly);
        if (
            ($expected !== null && $actor->value !== $expected->value)
            || ($ownerOnly && $actor->value !== $owner->value)
            || $this->access->requireOwnerOrPermission($owner, 'sis:person:manage')->value !== $actor->value
        ) {
            throw new AccessDeniedException();
        }
        return $actor;
    }

    public function view(EntityId $person): array
    {
        $actor = $this->authorize($person);
        $row = $this->records->preference($person);
        $config = $this->settings->configuration()['config'];
        $data = $row === null || $row['protected_data'] === null ? [] : $this->settings->open($row['protected_data']);
        try {
            $activeOwner = $this->records->owner($person, true)->value;
        } catch (AccessDeniedException | \Domain\Shared\Exception\RecordNotFoundException) {
            $activeOwner = null;
        }
        $current = $row !== null && $row['state'] === 'verified' && (int) $row['blocked'] === 0
        && $row['owner_user_id'] === $activeOwner
        && ($config['enabled'] ?? false) === true
        && ($data['context'] ?? null) === $this->settings->context($config)
        && ($data['expires'] ?? 0) > $this->clock->now()->getTimestamp();
        $this->authorize($person, expected: $actor);
        return [
            'version' => (int) ($row['version'] ?? 0),
            'own' => $actor->value === $this->records->owner($person)->value,
            'available' => ($config['enabled'] ?? false) === true,
            'enabled' => $current, 'state' => $row['state'] ?? 'off',
            'blocked' => (int) ($row['blocked'] ?? 0) === 1,
            'phone_mask' => isset($data['phone']) ? '•••• ' . substr($data['phone'], -4) : null,
            'sender_label' => $config['sender_label'] ?? '',
            'consent_days' => $config['consent_days'] ?? 90,
        ];
    }

    private function fresh(EntityId $person, int $version): ?array
    {
        $this->records->lockPerson($person);
        $row = $this->records->preference($person);
        if ((int) ($row['version'] ?? 0) !== $version) {
            throw new ConcurrentModificationException();
        }
        return $row;
    }

    private function store(EntityId $person, ?array $row, array $changes): array
    {
        $version = (int) ($row['version'] ?? 0);
        $saved = array_replace($row ?? [
            'id' => $person->value, 'owner_user_id' => $this->records->owner($person)->value,
            'state' => 'off', 'consent_id' => null, 'blocked' => 0,
            'verify_window' => 0, 'verify_count' => 0, 'last_request' => '0',
            'check_count' => 0, 'protected_data' => null,
        ], $changes, ['version' => $version + 1]);
        $this->records->savePreference($saved, $version);
        return $saved;
    }

    public function start(EntityId $person, int $version, #[\SensitiveParameter] string $phone, bool $requested): array
    {
        $actor = $this->authorize($person, true);
        if (!$requested || !preg_match('/^\+[1-9][0-9]{7,14}$/D', $phone)) {
            throw new \InvalidArgumentException(trans(
                'Enter your own mobile number in international format and request one verification text.'
            ));
        }
        $intent = $this->transactions->run(function () use ($person, $version, $phone, $actor): array {
            $config = $this->settings->ready(true);
            $row = $this->fresh($person, $version);
            $this->authorize($person, true, $actor);
            if (
                !array_any(
                    $config['allowed_prefixes'],
                    static fn (string $prefix): bool => str_starts_with($phone, $prefix)
                )
            ) {
                throw new \InvalidArgumentException(trans(
                    'This international dialing prefix is not enabled by your institution.'
                ));
            }
            $key = $this->settings->phoneKey($phone, $config);
            $existing = $this->records->byPhoneKey($key);
            $now = $this->clock->now()->getTimestamp();
            if ($existing !== null && $existing['id'] !== $person->value) {
                // The settings lock serializes reservations. Abandoned challenges cannot reserve a number forever.
                $this->records->lockPerson(new EntityId($existing['id']));
                $proof = $existing['protected_data'] === null ? [] : $this->settings->open($existing['protected_data']);
                if (!is_int($proof['expires'] ?? null) || $proof['expires'] > $now) {
                    throw new \DomainException(trans(
                        'This mobile number is unavailable for this account. Contact your institution.'
                    ));
                }
                $this->store(new EntityId($existing['id']), $existing, [
                    'state' => 'off', 'consent_id' => null, 'protected_data' => null,
                    'phone_key' => hash('sha256', 'released-sms-contact:' . random_bytes(32)),
                ]);
                $this->audit->record($actor, 'sms.expired_mobile_reservation_released', new EntityId($existing['id']));
            }
            $hour = intdiv($now, 3600);
            $count = (int) ($row['verify_window'] ?? 0) === $hour ? (int) $row['verify_count'] : 0;
            $control = $this->records->settings();
            $day = intdiv($now, 86400);
            $global = (int) $control['verify_window'] === $day ? (int) $control['verify_count'] : 0;
            if ($count >= 3 || $global >= 100 || $now - (int) ($row['last_request'] ?? 0) < 60) {
                throw new \DomainException(trans('Please wait before requesting another verification text.'));
            }
            $proof = ['phone' => $phone, 'context' => $this->settings->context($config),
                'expires' => $now + 600, 'request' => EntityId::generate()->value];
            $saved = $this->store($person, $row, [
                'owner_user_id' => $actor->value, 'state' => 'starting', 'phone_key' => $key,
                'consent_id' => null,
                'blocked' => $row !== null && $row['phone_key'] === $key ? (int) $row['blocked'] : 0,
                'verify_window' => $hour, 'verify_count' => $count + 1, 'last_request' => (string) $now,
                'check_count' => 0, 'protected_data' => $this->seal($proof),
            ]);
            $this->records->saveSettings(
                ['verify_window' => $day, 'verify_count' => $global + 1],
                (int) $control['version']
            );
            $this->audit->record($actor, 'sms.verification_requested', $person);
            $this->authorize($person, true, $actor);
            $this->sameConfiguration($config);
            return ['row' => $saved, 'proof' => $proof, 'config' => $config];
        });
        try {
            $verification = $this->gateway->start($intent['config'], $phone);
            if (!preg_match('/^VE[a-fA-F0-9]{32}$/D', $verification)) {
                throw new \RuntimeException();
            }
        } catch (Throwable) {
            // A provider timeout might still have sent the code. Never resend automatically.
            return $this->view($person);
        }
        $this->transactions->run(function () use ($person, $intent, $verification, $actor): void {
            $this->settings->ready(true);
            $row = $this->fresh($person, (int) $intent['row']['version']);
            $this->authorize($person, true, $actor);
            $this->sameConfiguration($intent['config']);
            if ($row['state'] !== 'starting' || $intent['proof']['expires'] <= $this->clock->now()->getTimestamp()) {
                throw new ConcurrentModificationException();
            }
            $this->store($person, $row, ['state' => 'pending',
                'protected_data' => $this->seal($intent['proof'] + ['verification_sid' => $verification])]);
            $this->audit->record($actor, 'sms.verification_started', $person);
            $this->authorize($person, true, $actor);
            $this->sameConfiguration($intent['config']);
        });
        return $this->view($person);
    }

    public function confirm(EntityId $person, int $version, #[\SensitiveParameter] string $code, bool $consent): array
    {
        $actor = $this->authorize($person, true);
        if (!$consent || !preg_match('/^[0-9]{4,10}$/D', $code)) {
            throw new \InvalidArgumentException(trans(
                'Enter your verification code and explicitly agree to institutional text messages.'
            ));
        }
        $intent = $this->transactions->run(function () use ($person, $version, $actor): array {
            $config = $this->settings->ready(true);
            $row = $this->fresh($person, $version);
            $this->authorize($person, true, $actor);
            $proof = $row === null || $row['protected_data'] === null
                ? [] : $this->settings->open($row['protected_data']);
            if (
                $row === null || $row['state'] !== 'pending' || (int) $row['check_count'] >= 5
                || $row['owner_user_id'] !== $actor->value
                || ($proof['expires'] ?? 0) <= $this->clock->now()->getTimestamp()
                || ($proof['context'] ?? null) !== $this->settings->context($config)
                || !isset($proof['verification_sid'])
            ) {
                throw new \DomainException(trans('Request a current verification code before opting in.'));
            }
            $saved = $this->store($person, $row, [
                'state' => 'checking', 'check_count' => (int) $row['check_count'] + 1,
            ]);
            $this->audit->record($actor, 'sms.verification_check_requested', $person);
            $this->authorize($person, true, $actor);
            $this->sameConfiguration($config);
            return ['row' => $saved, 'proof' => $proof, 'config' => $config];
        });
        try {
            $approved = $this->gateway->check($intent['config'], $intent['proof']['verification_sid'], $code);
        } catch (Throwable) {
            return $this->view($person);
        }
        $this->transactions->run(function () use ($person, $intent, $approved, $actor): void {
            $config = $this->settings->ready(true);
            $row = $this->fresh($person, (int) $intent['row']['version']);
            $this->authorize($person, true, $actor);
            $this->sameConfiguration($intent['config']);
            if (
                $row['state'] !== 'checking'
                || $intent['proof']['expires'] <= $this->clock->now()->getTimestamp()
            ) {
                throw new ConcurrentModificationException();
            }
            $proof = $intent['proof'];
            if ($approved) {
                $proof['expires'] = $this->clock->now()->getTimestamp() + $config['consent_days'] * 86400;
                $proof['consented_at'] = $this->clock->now()->getTimestamp();
                $proof['policy'] = self::CONSENT_POLICY;
            }
            $this->store($person, $row, [
                'state' => $approved ? 'verified' : 'pending',
                'blocked' => $approved ? 0 : (int) $row['blocked'],
                'consent_id' => $approved ? EntityId::generate()->value : null,
                'protected_data' => $this->seal($proof),
            ]);
            $this->audit->record($actor, $approved ? 'sms.owner_opted_in' : 'sms.code_not_approved', $person);
            $this->authorize($person, true, $actor);
            $this->sameConfiguration($config);
        });
        return $this->view($person);
    }

    public function stop(EntityId $person, int $version): array
    {
        $actor = $this->authorize($person);
        $this->transactions->run(function () use ($person, $version, $actor): void {
            $this->records->settings(true);
            $row = $this->fresh($person, $version);
            $this->authorize($person, expected: $actor);
            if ($row !== null && ($row['state'] !== 'off' || $row['protected_data'] !== null)) {
                $this->store($person, $row, ['state' => 'off', 'consent_id' => null, 'protected_data' => null,
                    'phone_key' => hash('sha256', 'released-sms-contact:' . random_bytes(32))]);
                $this->audit->record($actor, 'sms.consent_stopped', $person);
                $this->authorize($person, expected: $actor);
            }
        });
        return $this->view($person);
    }

    private function sameConfiguration(#[\SensitiveParameter] array $config): void
    {
        if ($this->settings->context($this->settings->ready()) !== $this->settings->context($config)) {
            throw new ConcurrentModificationException();
        }
    }

    private function seal(#[\SensitiveParameter] array $data): string
    {
        return $this->cipher->seal(json_encode($data, JSON_THROW_ON_ERROR));
    }
}
