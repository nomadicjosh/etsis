<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Access\Enum\GrantKind;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Service\ReviewProof;
use Domain\User\Service\{EmailVerificationPolicy, InstitutionalSsoSettingsData, InstitutionalSsoSettingsService};
use Infrastructure\Persistence\Repository\SqlAccessRepository;
use Infrastructure\Security\SqlInstitutionalSsoSettingsRepository;
use SisFixture;

final class InstitutionalSsoSettingsFixture
{
    public SisFixture $sis;
    public SqlAccessRepository $permissions;
    public SqlInstitutionalSsoSettingsRepository $records;
    public InstitutionalSsoSettingsData $data;

    public function __construct()
    {
        require_once __DIR__ . '/SisFixture.php';
        $this->sis = new SisFixture();
        $this->permissions = new SqlAccessRepository($this->sis->sql);
        $this->permissions->assign(
            GrantKind::UserRole,
            $this->sis->access->actor,
            $this->permissions->roleNamed('super')->id,
            true
        );
        $this->records = new SqlInstitutionalSsoSettingsRepository($this->sis->sql);
        $this->data = new InstitutionalSsoSettingsData($this->sis->dropCipher);
    }

    public function service(?AuditTrail $audit = null): InstitutionalSsoSettingsService
    {
        $origin = new class implements EmailVerificationPolicy {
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
        };
        $s = $this->sis;
        return new InstitutionalSsoSettingsService(
            $this->records,
            $this->data,
            $this->permissions,
            $s->access,
            $s->transactions,
            $audit ?? $s->audit,
            $s->clock,
            new ReviewProof($s->dropCipher, $s->clock),
            $origin
        );
    }

    public function input(string $provider = 'google'): array
    {
        return ['enabled' => true, 'students_enabled' => false, 'remove_credentials' => false,
            'client_id' => $provider === 'google' ? 'fictional-client.apps.googleusercontent.com'
                : '11111111-2222-3333-4444-555555555555',
            'client_secret' => 'Fictional-client-secret-only',
            'authority' => $provider === 'google' ? 'fictional.example' : 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
            'email_domains' => ['fictional.example']];
    }
}
