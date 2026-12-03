<?php

declare(strict_types=1);

namespace Tests\Integration;

use Codefy\Framework\Support\Password;
use Domain\Audit\Repository\AuditTrail;
use Domain\Person\Repository\PersonAccountRepository;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Exception\PublicRegistrationRefusedException;
use Domain\User\Service\PublicAccountRegistration;
use Domain\User\Service\PublicRegistrationPolicyProvider;
use Domain\User\ValueObject\PublicRegistrationPolicy;
use Infrastructure\Identity\RandomInstitutionalIdGenerator;
use Infrastructure\Persistence\Repository\SqlPersonAccountRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SisFixture;

final class PublicAccountRegistrationTest extends TestCase
{
    private const string PASSWORD = 'Fictional applicant password with sufficient length.';

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
        require_once dirname(__DIR__) . '/Support/PersonManagementFixture.php';
    }

    private function fixture(): array
    {
        $s = new SisFixture();
        $s->registrationService();
        $s->connection->pdo->exec('CREATE UNIQUE INDEX fictional_signup_username ON users (username)');
        $s->connection->pdo->exec('CREATE UNIQUE INDEX fictional_signup_email ON users (email)');
        $policy = new class implements PublicRegistrationPolicyProvider {
            public mixed $settings = ['enabled' => true];
            public function current(): PublicRegistrationPolicy
            {
                return PublicRegistrationPolicy::from($this->settings);
            }
        };
        $accounts = new SqlPersonAccountRepository($s->sql, $s->admissions, new RandomInstitutionalIdGenerator());
        return [$s, $policy, $accounts];
    }

    private function service(
        SisFixture $s,
        PublicRegistrationPolicyProvider $policy,
        PersonAccountRepository $accounts,
        ?AuditTrail $audit = null,
    ): PublicAccountRegistration {
        return new PublicAccountRegistration($s->registrationService($audit), $accounts, $policy, $s->transactions);
    }

    private function apply(
        PublicAccountRegistration $service,
        string $email = 'prospect@example.invalid',
        string $username = 'prospect_person'
    ): void {
        $service->register('Fictional', 'Applicant', $email, $username, Password::hash(self::PASSWORD));
    }

    private function facts(SisFixture $s): array
    {
        $tables = ['users', 'sis_persons', 'sis_person_identifiers', 'sis_history_events', 'sis_history_streams',
            'sis_history_operations', 'sis_access_user_roles', 'sis_account_setup', 'sis_audit'];
        return array_map($s->sql->rows(...), $tables);
    }

    public function testProspectGetsOneBasicAccountAndNoStudentEmployeeApplicationOrStaffInvitation(): void
    {
        [$s, $policy, $accounts] = $this->fixture();
        $usersBefore = count($s->sql->rows('users'));
        $this->apply($this->service($s, $policy, $accounts), ' PROSPECT@EXAMPLE.INVALID ');
        $user = $s->sql->one('users', ['email' => 'prospect@example.invalid']);
        self::assertTrue(Password::verify(self::PASSWORD, $user['password']));
        $person = $accounts->findByUser(new EntityId($user['user_id']));
        self::assertNotNull($person);
        self::assertSame('Fictional', $person->givenName);
        self::assertSame([], $s->sql->rows('sis_students'));
        self::assertSame([], $s->sql->rows('sis_applications'));
        self::assertSame([], $s->sql->rows('sis_account_setup'));
        self::assertCount(1, $s->sql->rows('sis_persons'));
        self::assertCount($usersBefore + 1, $s->sql->rows('users'));
        $roles = new \Infrastructure\Persistence\Repository\SqlAccessRepository($s->sql);
        self::assertFalse($roles->isSuper($user['user_id']));
    }

    public static function duplicates(): iterable
    {
        yield 'normalized existing email' => [' PROSPECT@EXAMPLE.INVALID ', 'another_prospect'];
        yield 'existing username with a different email' => ['another@example.invalid', 'prospect_person'];
    }

    #[DataProvider('duplicates')]
    public function testExistingIdentityIsNeutralAndNeverAdopted(string $email, string $username): void
    {
        [$s, $policy, $accounts] = $this->fixture();
        $service = $this->service($s, $policy, $accounts);
        $this->apply($service);
        $before = $this->facts($s);
        self::assertNull($service->register(
            'Different',
            'Person',
            $email,
            $username,
            Password::hash('Other fictional password.')
        ));
        self::assertSame($before, $this->facts($s));
    }

    public function testAnExistingStaffInvitationCannotBeAdoptedOrReplacedThroughApply(): void
    {
        [$s, $policy, $accounts] = $this->fixture();
        $person = $s->registrationService()->staff(
            EntityId::generate(),
            'Fictional',
            'Staff',
            'staff@example.invalid'
        );
        $before = $this->facts($s);
        $this->apply($this->service($s, $policy, $accounts), 'STAFF@EXAMPLE.INVALID');
        self::assertSame($before, $this->facts($s));
        self::assertCount(1, $s->sql->rows('sis_account_setup'));
    }

    public function testApplyCannotRestoreAnAccountDisabledByAnActualAdministratorDecision(): void
    {
        $f = new \PersonManagementFixture();
        $s = $f->sis;
        $person = $f->person();
        $account = $f->accounts->view($person->id);
        $f->accounts->signIn(
            $person->id,
            false,
            $account['version'],
            EntityId::generate(),
            'Fictional ended staff access.'
        );
        $policy = $this->createStub(PublicRegistrationPolicyProvider::class);
        $policy->method('current')->willReturn(PublicRegistrationPolicy::from(['enabled' => true]));
        $accounts = new SqlPersonAccountRepository($s->sql, $s->admissions, new RandomInstitutionalIdGenerator());
        $before = $this->facts($s);
        $this->apply($this->service($s, $policy, $accounts), $account['email']);
        self::assertSame($before, $this->facts($s));
        $current = $s->sql->one('users', ['user_id' => $person->ownerUserId->value]);
        self::assertSame(0, (int) $current['sign_in_enabled']);
    }

    public static function policyChanges(): iterable
    {
        yield 'closed during required audit' => [['enabled' => false], 'closed'];
        yield 'email eligibility changed during audit' => [['email_domains' => ['institution.example']], 'domain'];
        yield 'malformed policy during required audit' => [['enabled' => 'unavailable'], 'unavailable'];
    }

    #[DataProvider('policyChanges')]
    public function testPolicyAtCompletionAndRefusalRollBackAllNewFacts(array $settings, string $reason): void
    {
        [$s, $policy, $accounts] = $this->fixture();
        $before = $this->facts($s);
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(static function (
            EntityId $actor,
            string $action,
            EntityId $subject,
        ) use (
            $s,
            $policy,
            $settings
        ): void {
            $s->audit->record($actor, $action, $subject);
            if ($action === 'person.self_registered') {
                $policy->settings = $settings;
            }
        });
        try {
            $this->apply($this->service($s, $policy, $accounts, $audit));
            self::fail('A new prospect escaped the current institutional policy.');
        } catch (PublicRegistrationRefusedException $error) {
            self::assertSame($reason, $error->reason);
            self::assertSame($before, $this->facts($s));
        }
    }

    public function testActualUniqueConstraintRaceReturnsNeutralOnlyAfterCompleteRollback(): void
    {
        [$s, $policy, $accounts] = $this->fixture();
        $this->apply($this->service($s, $policy, $accounts));
        $before = $this->facts($s);
        $calls = 0;
        $raced = $this->createStub(PersonAccountRepository::class);
        $raced->method('emailInUse')->willReturnCallback($accounts->emailInUse(...));
        $raced->method('usernameInUse')->willReturnCallback(static function (string $name) use (
            $accounts,
            &$calls
        ): bool {
            return ++$calls === 1 ? false : $accounts->usernameInUse($name);
        });
        $this->apply($this->service($s, $policy, $raced), 'another@example.invalid');
        self::assertSame(2, $calls);
        self::assertSame($before, $this->facts($s));
    }

    public function testRequiredAuditFailureCannotLeaveAnAccountOrProfile(): void
    {
        [$s, $policy, $accounts] = $this->fixture();
        $before = $this->facts($s);
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willThrowException(new \RuntimeException('Fictional mandatory audit refusal.'));
        try {
            $this->apply($this->service($s, $policy, $accounts, $audit));
            self::fail('A prospect escaped its required audit.');
        } catch (\RuntimeException $error) {
            self::assertSame('Fictional mandatory audit refusal.', $error->getMessage());
            self::assertSame($before, $this->facts($s));
        }
    }
}
