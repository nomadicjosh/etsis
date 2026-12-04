<?php

declare(strict_types=1);

namespace Tests\Integration;

use Application\Console\Commands\BootstrapAccessCommand;
use Codefy\Framework\Application;
use Codefy\Framework\Support\Password;
use Domain\Access\Service\BootstrapAccess;
use Domain\Access\Service\CreateFirstAdministrator;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlAccessRepository;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use RuntimeException;
use SisFixture;
use Symfony\Component\Console\Application as ConsoleApplication;
use Symfony\Component\Console\Tester\CommandTester;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class FirstAdministratorCreationTest extends TestCase
{
    private const string PASSWORD = 'Fictional first administrator password for testing.';

    private function fixture(): SisFixture
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
        $f = new SisFixture();
        $f->registrationService();
        return $f;
    }

    private function service(SisFixture $f, ?AuditTrail $audit = null, int $minimum = 26): CreateFirstAdministrator
    {
        $roles = new SqlAccessRepository($f->sql);
        return new CreateFirstAdministrator(
            $roles,
            $f->registrationService($audit),
            new BootstrapAccess($roles, $f->transactions, $audit ?? $f->audit),
            $f->transactions,
            $minimum,
        );
    }

    private function command(SisFixture $f, ?string $encryptionKey = null): CommandTester
    {
        $app = new Application(['basePath' => dirname(__DIR__, 2)]);
        $app->configContainer->setConfigKey('auth', ['password_min_length' => 26]);
        $app->configContainer->setConfigKey('app', [
            'crypto_key' => $encryptionKey ?? \Defuse\Crypto\Key::createNewRandomKey()->saveToAsciiSafeString(),
        ]);
        $service = $this->service($f);
        $app->delegate(CreateFirstAdministrator::class, static fn() => $service);
        $command = new BootstrapAccessCommand($app);
        new ConsoleApplication()->add($command);
        return new CommandTester($command);
    }

    private function snapshot(SisFixture $f): array
    {
        return array_map($f->sql->rows(...), [
            'users', 'sis_persons', 'sis_person_identifiers', 'sis_account_setup',
            'sis_access_user_roles', 'sis_history_events', 'sis_history_streams', 'sis_history_operations', 'sis_audit',
        ]);
    }

    public function testCreationUsesOneCanonicalPersonAndLinkedAccountWithNoProspectOrInvitation(): void
    {
        $f = $this->fixture();
        $before = count($f->sql->rows('users'));
        $id = $this->service($f)->create('Fictional', 'Administrator', 'FIRST@example.invalid', self::PASSWORD);
        $user = $f->sql->one('users', ['user_id' => $id->value]);
        $people = $f->sql->rows('sis_persons', ['owner_user_id' => $id->value]);
        self::assertCount(1, $people);
        self::assertCount($before + 1, $f->sql->rows('users'));
        self::assertSame('first@example.invalid', $user['email']);
        self::assertTrue(password_verify(self::PASSWORD, $user['password']));
        self::assertTrue(new SqlAccessRepository($f->sql)->isSuper($id->value));
        self::assertSame('Fictional', $people[0]['given_name']);
        self::assertSame([], $f->sql->rows('sis_account_setup'));
        self::assertSame([], $f->sql->rows('sis_applications'));
        self::assertNotEmpty($f->sql->rows('sis_history_events'));
    }

    public function testInteractiveCreationHidesInputsAndRefusesSubsequentAdministrators(): void
    {
        $f = $this->fixture();
        $tester = $this->command($f);
        $inputs = ['Fictional', 'Administrator', 'first@example.invalid', self::PASSWORD, self::PASSWORD, 'yes'];
        $tester->setInputs($inputs);
        self::assertSame(0, $tester->execute(['--create' => true]));
        self::assertStringContainsString(
            'Initial person, sign-in account and super administrator created.',
            $tester->getDisplay(),
        );
        foreach (array_slice($inputs, 0, 5) as $private) {
            self::assertStringNotContainsString($private, $tester->getDisplay());
        }
        $before = $this->snapshot($f);
        $tester->setInputs([
            'Another', 'Administrator', 'second@example.invalid', self::PASSWORD, self::PASSWORD, 'yes',
        ]);
        self::assertSame(1, $tester->execute(['--create' => true]));
        self::assertSame($before, $this->snapshot($f));
    }

    public function testMissingOrMalformedEncryptionKeyIsRefusedBeforeAnyPrivatePrompt(): void
    {
        foreach (['', 'FICTIONAL_PRIVATE_INVALID_KEY'] as $key) {
            $f = $this->fixture();
            $before = $this->snapshot($f);
            $tester = $this->command($f, $key);
            self::assertSame(2, $tester->execute(['--create' => true]));
            self::assertStringContainsString(
                'application encryption key is missing, unreadable or invalid',
                $tester->getDisplay()
            );
            self::assertStringContainsString('generate:key:file', $tester->getDisplay());
            self::assertStringNotContainsString('Given name (input hidden)', $tester->getDisplay());
            self::assertStringNotContainsString('FICTIONAL_PRIVATE_INVALID_KEY', $tester->getDisplay());
            self::assertSame($before, $this->snapshot($f));
        }
    }

    public function testInvalidCancelledAndNoninteractiveCreationCannotWriteAccountsOrRoles(): void
    {
        $f = $this->fixture();
        $tester = $this->command($f);
        $before = $this->snapshot($f);
        foreach (
            [
            ['Fictional', 'Administrator', 'first@example.invalid', 'short', 'short', 'yes'],
            ['Fictional', 'Administrator', 'first@example.invalid', self::PASSWORD, 'Different password.', 'yes'],
            ['Fictional', 'Administrator', 'not-an-email', self::PASSWORD, self::PASSWORD, 'yes'],
            ['Fictional', 'Administrator', 'first@example.invalid', self::PASSWORD, self::PASSWORD, 'no'],
            ] as $inputs
        ) {
            $tester->setInputs($inputs);
            self::assertSame(2, $tester->execute(['--create' => true]));
            self::assertSame($before, $this->snapshot($f));
        }
        self::assertSame(2, $tester->execute(['--create' => true], ['interactive' => false]));
        self::assertSame(2, $tester->execute(['--create' => true, 'user_id' => $f->access->actor->value]));
        self::assertSame($before, $this->snapshot($f));
    }

    public function testCreationNeverAdoptsAnExistingAccountAndKeepsItsCredentialsAndRoles(): void
    {
        $f = $this->fixture();
        $f->registrationService()->register(
            EntityId::generate(),
            'Existing',
            'Person',
            'first@example.invalid',
            'fictional_person',
            Password::hash(self::PASSWORD),
        );
        $before = $this->snapshot($f);
        try {
            $this->service($f)->create('Fictional', 'Administrator', 'first@example.invalid', self::PASSWORD);
            self::fail('Creation adopted an existing account.');
        } catch (ValidationException) {
            self::assertSame($before, $this->snapshot($f));
            self::assertFalse(new SqlAccessRepository($f->sql)->anySuper());
        }
    }

    public function testRequiredAuditFailureRollsBackPersonAccountEventsAndSuperTogether(): void
    {
        foreach (['person.self_registered', 'access.bootstrap'] as $failAt) {
            $f = $this->fixture();
            $audit = $this->createStub(AuditTrail::class);
            $audit->method('record')->willReturnCallback(static function ($actor, $action) use ($failAt): void {
                if ($action === $failAt) {
                    throw new RuntimeException('Fictional required bootstrap audit failure.');
                }
            });
            $service = $this->service($f, $audit);
            $before = $this->snapshot($f);
            try {
                $service->create('Fictional', 'Administrator', 'first@example.invalid', self::PASSWORD);
                self::fail('An incompletely audited administrator was accepted.');
            } catch (RuntimeException $error) {
                self::assertSame('Fictional required bootstrap audit failure.', $error->getMessage());
                self::assertSame($before, $this->snapshot($f));
            }
        }
    }
}
