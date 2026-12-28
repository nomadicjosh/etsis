<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Access\Enum\GrantKind;
use Domain\Audit\Repository\AuditTrail;
use Domain\Person\Person;
use Domain\Person\Service\PersonProfileAccess;
use Domain\Shared\Service\ReviewProof;
use Domain\User\Service\{InstitutionalBindingLedger, InstitutionalBindingService, InstitutionalSsoSettingsData,
InstitutionalSsoSettingsService, EmailVerificationPolicy};
use Infrastructure\Identity\RandomInstitutionalIdGenerator;
use Infrastructure\Persistence\Repository\SqlPersonAccountRepository;
use Infrastructure\Security\{
SqlInstitutionalAccountReader,
SqlInstitutionalSsoSettingsRepository,
SqlLoginAccountStateReader
};
use PersonManagementFixture;

final class InstitutionalBindingFixture
{
    public PersonManagementFixture $people;
    public InstitutionalSsoSettingsData $data;
    public SqlInstitutionalSsoSettingsRepository $settings;
    public InstitutionalSsoSettingsService $setup;
    public InstitutionalBindingLedger $ledger;

    public function __construct()
    {
        require_once __DIR__ . '/PersonManagementFixture.php';
        $this->people = new PersonManagementFixture();
        $f = $this->people;
        $s = $f->sis;
        $f->access->assign(GrantKind::UserRole, $s->access->actor, $f->access->roleNamed('super')->id, true);
        $this->data = new InstitutionalSsoSettingsData($s->dropCipher);
        $this->settings = new SqlInstitutionalSsoSettingsRepository($s->sql);
        $this->setup = new InstitutionalSsoSettingsService(
            $this->settings,
            $this->data,
            $f->access,
            $s->access,
            $s->transactions,
            $s->audit,
            $s->clock,
            new ReviewProof($s->dropCipher, $s->clock),
            new class implements EmailVerificationPolicy {
                public function origin(): string
                {
                    return 'https://campus.example.invalid';
                }
                public function deliveryEnabled(): bool
                {
                    return false;
                }
                public function requiredForApplications(): bool
                {
                    return false;
                }
            }
        );
        $this->ledger = new InstitutionalBindingLedger(\EventStoreFixture::history($s->connection->queryBuilder()));
    }

    public function person(): Person
    {
        $p = $this->people->person();
        $this->people->access->assign(
            GrantKind::UserRole,
            $p->ownerUserId,
            $this->people->access->roleNamed('staff')->id,
            true
        );
        return $p;
    }

    public function configure(string $provider = 'google', bool $students = false): array
    {
        $input = ['enabled' => false, 'students_enabled' => $students, 'remove_credentials' => false,
            'client_id' => $provider === 'google' ? 'fictional-client.apps.googleusercontent.com'
                : '11111111-2222-3333-4444-555555555555',
            'client_secret' => 'Fictional-binding-client-secret',
            'authority' => $provider === 'google' ? 'example.invalid' : 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
            'email_domains' => ['example.invalid']];
        $version = (int) $this->settings->settings($provider)['version'];
        $r = $this->setup->review($provider, $version, $input, 'Fictional preparation.');
        $this->setup->confirm(
            $provider,
            $version,
            $input,
            'Fictional preparation.',
            new \Domain\Shared\ValueObject\EntityId($r['operation_id']),
            $r['review_token']
        );
        return $input;
    }

    public function input(Person $p, string $provider = 'google'): array
    {
        return ['provider' => $provider, 'action' => 'linked',
            'subject' => $provider === 'google'
                ? 'fictional-stable-google-subject' : '12345678-abcd-1234-abcd-123456789abc',
            'provider_email' => $this->people->sis->sql->one('users', ['user_id' => $p->ownerUserId->value])['email'],
            'evidence_reference' => 'FICTIONAL-DIRECTORY-REVIEW-1', 'verified_identity' => true];
    }

    public function service(?AuditTrail $audit = null): InstitutionalBindingService
    {
        $f = $this->people;
        $s = $f->sis;
        $credentials = new SqlLoginAccountStateReader($s->sql);
        $people = new SqlPersonAccountRepository($s->sql, $s->admissions, new RandomInstitutionalIdGenerator());
        $verifier = new \Domain\User\Service\InstitutionalAccountVerifier(
            new SqlInstitutionalAccountReader($s->sql, $credentials),
            $credentials,
            $s->profileLedger(),
            \EventStoreFixture::history($s->connection->queryBuilder())
        );
        return new InstitutionalBindingService(
            $this->ledger,
            $this->settings,
            $this->data,
            $verifier,
            $s->admissions,
            new PersonProfileAccess($people, $s->admissions, $f->access, $s->access),
            $f->access,
            $s->access,
            $s->transactions,
            $audit ?? $s->audit,
            $s->clock,
            new ReviewProof($s->dropCipher, $s->clock),
            $s->accountSecurityNotices(),
        );
    }

    public function guard(): \Domain\User\Service\InstitutionalBindingGuard
    {
        $f = $this->people;
        $s = $f->sis;
        $credentials = new SqlLoginAccountStateReader($s->sql);
        $verifier = new \Domain\User\Service\InstitutionalAccountVerifier(
            new SqlInstitutionalAccountReader($s->sql, $credentials),
            $credentials,
            $s->profileLedger(),
            \EventStoreFixture::history($s->connection->queryBuilder())
        );
        return new \Domain\User\Service\InstitutionalBindingGuard(
            $this->ledger,
            $this->settings,
            $this->data,
            $verifier,
            $s->admissions,
            $f->access,
            $s->transactions
        );
    }

    public function recovery(?AuditTrail $audit = null): \Domain\User\Service\InstitutionalOwnershipCorrectionService
    {
        $f = $this->people;
        $s = $f->sis;
        $credentials = new SqlLoginAccountStateReader($s->sql);
        $people = new SqlPersonAccountRepository($s->sql, $s->admissions, new RandomInstitutionalIdGenerator());
        return new \Domain\User\Service\InstitutionalOwnershipCorrectionService(
            $this->ledger,
            $this->settings,
            $this->data,
            new \Domain\User\Service\InstitutionalAccountVerifier(
                new SqlInstitutionalAccountReader($s->sql, $credentials),
                $credentials,
                $s->profileLedger(),
                \EventStoreFixture::history($s->connection->queryBuilder())
            ),
            $s->admissions,
            new PersonProfileAccess($people, $s->admissions, $f->access, $s->access),
            $f->access,
            $s->access,
            $s->transactions,
            $audit ?? $s->audit,
            $s->clock,
            new ReviewProof($s->dropCipher, $s->clock),
            $s->accountSecurityNotices(),
        );
    }
}
