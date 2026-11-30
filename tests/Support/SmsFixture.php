<?php

declare(strict_types=1);

namespace Tests\Support;

use Closure;
use Domain\Access\Enum\GrantKind;
use Domain\Audit\Repository\AuditTrail;
use Domain\Communications\Service\CampaignBackgroundService;
use Domain\Communications\Service\CampaignService;
use Domain\Communications\Service\MailTransport;
use Domain\Communications\Service\SmsCampaigns;
use Domain\Communications\Service\SmsGateway;
use Domain\Communications\Service\SmsPreferencesService;
use Domain\Communications\Service\SmsSettingsService;
use Domain\Communications\Service\SmsWebhookService;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Service\EmailVerificationPolicy;
use Infrastructure\Communications\AuthorizedCampaignExecutor;
use Infrastructure\Communications\TwilioSmsGateway;
use Infrastructure\Communications\TwilioSmsHttp;
use Infrastructure\Persistence\Repository\SqlAccessRepository;
use Infrastructure\Persistence\Repository\SqlCampaignDispatchRepository;
use Infrastructure\Persistence\Repository\SqlCampaignRepository;
use Infrastructure\Persistence\Repository\SqlSmsRepository;

/** No real numbers, provider requests, native database or mailbox. */
final class SmsFixture implements SmsGateway, EmailVerificationPolicy
{
    public \SisFixture $sis;
    public SqlSmsRepository $records;
    public EntityId $staff;
    public EntityId $owner;
    public EntityId $person;
    public bool $approved = true;
    public bool $failStart = false;
    public bool $failCheck = false;
    public bool $failSend = false;
    public array $starts = [];
    public array $checks = [];
    public array $sent = [];
    public ?Closure $afterSend = null;

    public function __construct()
    {
        require_once __DIR__ . '/SisFixture.php';
        $this->sis = new \SisFixture();
        $this->records = new SqlSmsRepository($this->sis->sql);
        $this->staff = $this->sis->access->actor;
        $this->owner = $this->sis->user();
        $this->sis->sql->update(
            'users',
            ['email' => 'fictional.reader@example.invalid'],
            ['user_id' => $this->owner->value]
        );
        $this->person = $this->sis->legacyPerson($this->owner, 'Fictional', 'Reader')->id;
        $this->configure();
    }

    public function input(): array
    {
        return ['enabled' => true, 'account_sid' => 'AC' . str_repeat('a', 32),
            'verify_service_sid' => 'VA' . str_repeat('b', 32), 'messaging_service_sid' => 'MG' . str_repeat('c', 32),
            'auth_token' => str_repeat('d', 32), 'sender_label' => 'Eastbound',
            'allowed_prefixes' => ['+1'], 'consent_days' => 90];
    }

    public function configure(?array $input = null): array
    {
        $this->asStaff();
        $review = $this->settings()->review(
            $input ?? $this->input(),
            (int) $this->records->settings()['version'],
            true
        );
        return $this->settings()->confirm($review['review_token']);
    }

    public function asStaff(): void
    {
        $this->sis->access->actor = $this->staff;
        $this->sis->access->staff = true;
    }

    public function asOwner(): void
    {
        $this->sis->access->actor = $this->owner;
        $this->sis->access->staff = false;
        $this->sis->access->grants = [];
    }

    public function settings(?AuditTrail $audit = null): SmsSettingsService
    {
        $s = $this->sis;
        return new SmsSettingsService(
            $this->records,
            $s->dropCipher,
            $s->access,
            $s->transactions,
            $audit ?? $s->audit,
            $s->clock,
            $this
        );
    }

    public function preferences(?AuditTrail $audit = null): SmsPreferencesService
    {
        $s = $this->sis;
        return new SmsPreferencesService(
            $this->records,
            $this->settings(),
            $this,
            $s->dropCipher,
            $s->access,
            $s->transactions,
            $audit ?? $s->audit,
            $s->clock
        );
    }

    public function sms(): SmsCampaigns
    {
        $s = $this->sis;
        return new SmsCampaigns($this->records, $this->settings(), $this, $s->dropCipher, $s->transactions, $s->clock);
    }

    public function webhook(): SmsWebhookService
    {
        $s = $this->sis;
        return new SmsWebhookService(
            $this->records,
            $this->settings(),
            $this,
            $s->dropCipher,
            $s->transactions,
            $s->clock
        );
    }

    private function mail(): MailTransport
    {
        return new class implements MailTransport {
            public function assertReady(): void
            {
                throw new \DomainException('Fictional email disabled.');
            }
            public function send(EntityId $delivery, string $recipient, string $subject, string $body): void
            {
                throw new \RuntimeException('An SMS used the email transport.');
            }
        };
    }

    public function campaigns(): CampaignService
    {
        $s = $this->sis;
        return new CampaignService(
            new SqlCampaignRepository($s->sql),
            $s->dropCipher,
            $this->mail(),
            $s->access,
            $s->transactions,
            $s->audit,
            $this->sms()
        );
    }

    public function background(): CampaignBackgroundService
    {
        $s = $this->sis;
        $messages = new SqlCampaignRepository($s->sql);
        $jobs = new SqlCampaignDispatchRepository($s->sql);
        $permissions = new SqlAccessRepository($s->sql);
        $permissions->assign(GrantKind::UserRole, $this->staff, $permissions->roleNamed('super')->id, true);
        return new CampaignBackgroundService(
            $this->campaigns(),
            $messages,
            $jobs,
            new AuthorizedCampaignExecutor(
                $messages,
                $jobs,
                $permissions,
                $s->dropCipher,
                $this->mail(),
                $s->transactions,
                $s->audit,
                $s->clock,
                $this->sms()
            ),
            $s->dropCipher,
            $s->access,
            $s->transactions,
            $s->audit,
            $s->clock
        );
    }

    public function verify(string $phone = '+15005550006'): array
    {
        $this->asOwner();
        $version = (int) ($this->records->preference($this->person)['version'] ?? 0);
        $pending = $this->preferences()->start($this->person, $version, $phone, true);
        return $this->preferences()->confirm($this->person, $pending['version'], '123456', true);
    }

    public function start(array $settings, string $phone): string
    {
        $this->starts[] = $phone;
        if ($this->failStart) {
            throw new \RuntimeException('FICTIONAL PROVIDER SECRET');
        }
        return 'VE' . str_repeat('e', 32);
    }

    public function check(array $settings, string $verification, string $code): bool
    {
        $this->checks[] = $verification;
        if ($this->failCheck) {
            throw new \RuntimeException('FICTIONAL PROVIDER SECRET');
        }
        return $this->approved;
    }

    public function send(array $settings, string $phone, string $message, string $callback): string
    {
        $this->sent[] = ['phone' => $phone, 'message' => $message, 'callback' => $callback];
        if ($this->afterSend !== null) {
            ($this->afterSend)();
        }
        if ($this->failSend) {
            throw new \RuntimeException('FICTIONAL PROVIDER SECRET');
        }
        return 'SM' . str_repeat('f', 32);
    }

    public function authentic(string $token, string $url, array $fields, string $signature): bool
    {
        $never = new class implements TwilioSmsHttp {
            public function post(string $url, array $credentials, array $fields): array
            {
                throw new \RuntimeException('Unexpected provider request.');
            }
        };
        return new TwilioSmsGateway($never)->authentic($token, $url, $fields, $signature);
    }

    public function signature(string $action, ?EntityId $delivery, array $fields): string
    {
        ksort($fields, SORT_STRING);
        $text = $this->settings()->callback($action, $delivery);
        foreach ($fields as $key => $value) {
            $text .= $key . $value;
        }
        return base64_encode(hash_hmac('sha1', $text, $this->input()['auth_token'], true));
    }

    public function requiredForApplications(): bool
    {
        return false;
    }
    public function deliveryEnabled(): bool
    {
        return false;
    }
    public function origin(): string
    {
        return 'https://campus.example.invalid';
    }
}
