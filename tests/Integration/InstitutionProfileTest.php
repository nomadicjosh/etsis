<?php

declare(strict_types=1);

namespace Tests\Integration;

use CampusFixture;
use Domain\Communications\Service\MailTransport;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Service\AccountSecurityNoticeWorker;
use Domain\Workspace\Repository\InstitutionProfileRepository;
use Domain\Workspace\Service\InstitutionProfileService;
use Domain\Workspace\ValueObject\InstitutionName;
use Infrastructure\Persistence\Repository\SqlAccountSecurityNoticeRepository;
use Infrastructure\Persistence\Repository\SqlInstitutionIdentity;
use Infrastructure\Persistence\Repository\SqlInstitutionProfileRepository;
use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Migration\Adapter\DbalMigrationAdapter;
use Tests\Support\NotificationEmailFixture;
use Tests\Support\SecurityNoticeMail;

/** The administrator-maintained institution name and where person-facing messages use it. */
final class InstitutionProfileTest extends TestCase
{
    private const string NAME = 'Fictional Harbor College';

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/CampusFixture.php';
        require_once dirname(__DIR__) . '/Support/SecurityNoticeMail.php';
        require_once dirname(__DIR__, 2) . '/database/migrations/20261226000004_GrantAdminInstitutionProfile.php';
    }

    public function testOnlyTheSystemAdministratorAndSuperRolesCarryTheDuty(): void
    {
        $s = new \SisFixture();
        $r = new \Infrastructure\Persistence\Repository\SqlAccessRepository($s->sql);
        $expected = ['admin' => true, 'super' => true, 'staff' => false, 'manager' => false, 'faculty' => false,
            'parent' => false, 'student' => false, 'user' => false];
        foreach ($expected as $role => $allowed) {
            $user = $s->user();
            $r->assign(\Domain\Access\Enum\GrantKind::UserRole, $user, $r->roleNamed($role)->id, true);
            self::assertSame($allowed, $r->allows($user->value, 'admin:institution:configure'), $role);
        }
    }

    public function testTheGrantMigrationMatchesTheSeedAndIsIdempotent(): void
    {
        $s = new \SisFixture();
        $r = new \Infrastructure\Persistence\Repository\SqlAccessRepository($s->sql);
        $admin = $r->roleNamed('admin')->id;
        $permission = new EntityId(
            $s->sql->one('sis_access_permissions', ['name' => 'admin:institution:configure'])['id']
        );
        $pair = ['role_id' => $admin->value, 'permission_id' => $permission->value];
        self::assertCount(1, $s->sql->rows('sis_access_role_permissions', $pair));
        $seeded = count($s->sql->rows('sis_access_role_permissions'));
        // An installation from before the grant: the role lacks it until the migration runs.
        $r->assign(\Domain\Access\Enum\GrantKind::RolePermission, $admin, $permission, false);
        $others = ['users', 'sis_access_roles', 'sis_access_permissions', 'sis_access_user_roles',
            'sis_access_user_permissions', 'sis_access_implications'];
        $before = array_map($s->sql->rows(...), $others);
        $migration = new \GrantAdminInstitutionProfile('20261226000004');
        $migration->setObjectMap(new \ArrayObject([
            'phpmig.adapter' => new DbalMigrationAdapter($s->connection, 'migration'),
        ]));
        $migration->up();
        $migration->up();
        self::assertCount(1, $s->sql->rows('sis_access_role_permissions', $pair));
        self::assertCount($seeded, $s->sql->rows('sis_access_role_permissions'));
        self::assertSame($before, array_map($s->sql->rows(...), $others));
        $this->expectException(\LogicException::class);
        $migration->down();
    }

    public function testAnAuthorizedAdministratorSavesAuditsAndClearsTheNameAgainstItsVersion(): void
    {
        $s = new \SisFixture();
        $service = $this->service($s);
        self::assertSame(['name' => '', 'version' => 0, 'updated_at' => null, 'maximum' => 120,
            'notify_new_browser' => true, 'notify_sign_in_access' => true,
            'moodle_hide_restricted_contact' => true, 'enrollment_verification_enabled' => true,
            'enrollment_verification_note' => '', 'note_maximum' => 500], $service->view());

        $service->save(0, "  Fictional   Harbor College  ");
        $view = $service->view();
        self::assertSame([self::NAME, 1, '2026-08-10T17:00:00Z'], [$view['name'], $view['version'],
            $view['updated_at']]);
        $row = $s->sql->one('sis_institution_profile', ['id' => InstitutionProfileRepository::ID]);
        self::assertSame($s->access->actor->value, $row['updated_by']);
        $audit = $s->audit->forSubject(new EntityId(InstitutionProfileRepository::ID));
        self::assertSame(['institution.profile_updated'], array_column($audit, 'action'));

        try {
            $service->save(0, 'Fictional Stale College');
            self::fail('A stale version must be refused.');
        } catch (ConcurrentModificationException) {
        }
        self::assertSame(self::NAME, $service->view()['name']);

        $service->save(1, '   ');
        self::assertSame(['', 2], [$service->view()['name'], $service->view()['version']]);
        self::assertNull($s->sql->one('sis_institution_profile', ['id' => InstitutionProfileRepository::ID])['name']);
        self::assertCount(2, $s->audit->forSubject(new EntityId(InstitutionProfileRepository::ID)));
    }

    public function testOnlyTheConfigurationPermissionReadsOrChangesTheName(): void
    {
        $s = new \SisFixture();
        $service = $this->service($s);
        $s->access->staff = false;
        $s->access->grants = ['sis:person:manage', 'admin:dashboard'];
        foreach ([static fn() => $service->view(), static fn() => $service->save(0, self::NAME)] as $attempt) {
            try {
                $attempt();
                self::fail('The institution name requires its configuration permission.');
            } catch (AccessDeniedException) {
            }
        }
        $s->access->grants = [InstitutionProfileService::PERMISSION];
        try {
            $service->view();
            self::fail('The institution name also requires current workspace entry.');
        } catch (AccessDeniedException) {
        }
        $s->access->grants = [InstitutionProfileService::PERMISSION, 'admin:dashboard'];
        $service->save(0, self::NAME);
        self::assertSame(self::NAME, $service->view()['name']);
        self::assertSame(['institution.profile_updated'], array_column(
            $s->audit->forSubject(new EntityId(InstitutionProfileRepository::ID)),
            'action',
        ));
    }

    public function testSecurityNoticeSwitchesAreSavedAuditedAndVersionedWithTheProfile(): void
    {
        $s = new \SisFixture();
        $service = $this->service($s);
        $service->saveNotices(0, false, true);
        $view = $service->view();
        self::assertSame([false, true, 1], [$view['notify_new_browser'], $view['notify_sign_in_access'],
            $view['version']]);
        $settings = new \Infrastructure\Persistence\Repository\SqlSecurityNoticeSettings($s->sql);
        self::assertSame([false, true], [$settings->newBrowser(), $settings->signInAccess()]);
        try {
            $service->saveNotices(0, true, true);
            self::fail('A stale version must be refused.');
        } catch (ConcurrentModificationException) {
        }
        // Saving the name keeps the switches; saving the switches keeps the name.
        $service->save(1, self::NAME);
        $service->saveNotices(2, false, false);
        self::assertSame([self::NAME, false, false], [$service->view()['name'],
            $service->view()['notify_new_browser'], $service->view()['notify_sign_in_access']]);
        self::assertSame(
            ['institution.security_notices_updated', 'institution.profile_updated',
                'institution.security_notices_updated'],
            array_column($s->audit->forSubject(new EntityId(InstitutionProfileRepository::ID)), 'action'),
        );
        $s->access->staff = false;
        $s->access->grants = ['sis:person:manage', 'admin:dashboard'];
        try {
            $service->saveNotices(3, true, true);
            self::fail('The switches require the configuration permission.');
        } catch (AccessDeniedException) {
        }
    }

    public function testMoodleContactPrivacySwitchIsOnByDefaultSavedAuditedAndVersioned(): void
    {
        $s = new \SisFixture();
        $service = $this->service($s);
        $policy = new \Infrastructure\Lms\SqlMoodleContactPrivacyPolicy($s->sql);
        self::assertTrue($policy->hideRestrictedContact());
        $service->saveMoodlePrivacy(0, false);
        self::assertSame([false, 1], [$service->view()['moodle_hide_restricted_contact'],
            $service->view()['version']]);
        self::assertFalse($policy->hideRestrictedContact());
        try {
            $service->saveMoodlePrivacy(0, true);
            self::fail('A stale version must be refused.');
        } catch (ConcurrentModificationException) {
        }
        // The other settings on the screen keep their values.
        $service->saveNotices(1, false, true);
        $service->saveMoodlePrivacy(2, true);
        $view = $service->view();
        self::assertSame([true, false, true], [$view['moodle_hide_restricted_contact'],
            $view['notify_new_browser'], $view['notify_sign_in_access']]);
        self::assertSame(
            ['institution.moodle_privacy_updated', 'institution.security_notices_updated',
                'institution.moodle_privacy_updated'],
            array_column($s->audit->forSubject(new EntityId(InstitutionProfileRepository::ID)), 'action'),
        );
        $s->access->staff = false;
        $s->access->grants = ['sis:person:manage', 'admin:dashboard'];
        try {
            $service->saveMoodlePrivacy(3, false);
            self::fail('The switch requires the configuration permission.');
        } catch (AccessDeniedException) {
        }
        self::assertTrue($policy->hideRestrictedContact());
    }

    public function testMultiLineControlAndOverlongNamesAreRefusedBeforeAnythingIsSaved(): void
    {
        $s = new \SisFixture();
        $service = $this->service($s);
        foreach (
            [
                "Fictional College\r\nBcc: someone@example.invalid", "Fictional\nCollege", "Fictional\tCollege",
                "Fictional\u{2028}College", "Fictional\u{200B}College", str_repeat('F', 121), "\xC3\x28",
            ] as $bad
        ) {
            try {
                $service->save(0, $bad);
                self::fail('An unsafe institution name was accepted.');
            } catch (ValidationException $error) {
                self::assertSame('name', $error->errors[0]['field']);
            }
        }
        self::assertSame(0, $service->view()['version']);
        self::assertSame([], $s->audit->forSubject(new EntityId(InstitutionProfileRepository::ID)));
        self::assertSame(str_repeat('F', 120), InstitutionName::from(str_repeat('F', 120))->value);
        self::assertNull(InstitutionName::stored("Fictional\r\nCollege"));
        self::assertNull(InstitutionName::stored(42));
    }

    public function testTheIdentityPrefersTheSavedNameThenAConfiguredPortalNameButNeverTheProductName(): void
    {
        $s = new \SisFixture();
        self::assertNull($this->identity($s, 'etsis')->name());
        self::assertNull($this->identity($s, 'ETSIS')->name());
        self::assertNull($this->identity($s, '')->name());
        self::assertSame('Fictional Portal College', $this->identity($s, 'Fictional Portal College')->name());
        self::assertNull($this->identity($s, "Fictional\r\nPortal")->name());
        $this->service($s)->save(0, self::NAME);
        self::assertSame(self::NAME, $this->identity($s, 'Fictional Portal College')->name());
        // A stored value that no longer passes the rules reads as unset rather than reaching a message.
        $s->sql->update('sis_institution_profile', ['name' => "Fictional\r\nBroken"], [
            'id' => InstitutionProfileRepository::ID,
        ]);
        self::assertNull($this->identity($s, 'etsis')->name());
    }

    public function testSecurityNoticesNameTheInstitutionWhenSavedAndKeepGeneralWordingOtherwise(): void
    {
        $c = new CampusFixture();
        $s = $c->sis;
        $s->securityMail = true;
        $s->registrationService()->staff(EntityId::generate(), 'Fictional', 'Named', 'named@example.invalid');
        $s->institution = $this->identity($s, 'etsis');
        $notices = $s->accountSecurityNotices();
        $user = new EntityId($s->sql->one('users', ['email' => 'named@example.invalid'])['user_id']);

        $notices->requested($user, 'named.new@example.invalid', EntityId::generate());
        $general = new SecurityNoticeMail();
        self::assertSame(1, $this->worker($s, $general)->run()['sent']);
        self::assertSame('A change to your campus sign-in email was requested', $general->sent[0]['subject']);
        self::assertStringContainsString('your campus account', $general->sent[0]['body']);
        self::assertStringContainsString('contact the campus office', $general->sent[0]['body']);

        // Rendered at send time: a notice staged before the name was saved still uses the current name.
        $notices->requested($user, 'named.other@example.invalid', EntityId::generate());
        $this->service($s)->save(0, self::NAME);
        $named = new SecurityNoticeMail();
        self::assertSame(1, $this->worker($s, $named)->run()['sent']);
        self::assertSame(
            'A change to your Fictional Harbor College sign-in email was requested',
            $named->sent[0]['subject']
        );
        self::assertStringContainsString('your Fictional Harbor College account', $named->sent[0]['body']);
        self::assertStringContainsString('contact Fictional Harbor College using', $named->sent[0]['body']);
        self::assertStringContainsString('n…@example.invalid', $named->sent[0]['body']);
        self::assertStringNotContainsString('{', $named->sent[0]['subject'] . $named->sent[0]['body']);
        self::assertStringNotContainsString("\n", $named->sent[0]['subject']);
    }

    public function testCampusUpdateEmailsNameTheInstitutionOnlyWhenOneIsSaved(): void
    {
        require_once dirname(__DIR__) . '/Support/NotificationEmailFixture.php';
        $f = new NotificationEmailFixture();
        $f->enable();
        $f->notice();
        self::assertSame(1, $f->worker(institution: $this->identity($f->sis, 'etsis'))->run()['sent']);
        self::assertSame('A new campus update is available', $f->email->sent[0][2]);
        self::assertStringStartsWith('Sign in to your campus account', $f->email->sent[0][3]);

        $f->sis->access->staff = true;
        $this->service($f->sis)->save(0, self::NAME);
        $f->notice();
        self::assertSame(1, $f->worker(institution: $this->identity($f->sis, 'etsis'))->run()['sent']);
        self::assertSame('A new Fictional Harbor College update is available', $f->email->sent[1][2]);
        self::assertStringStartsWith(
            'Sign in to your Fictional Harbor College account to review your notifications.',
            $f->email->sent[1][3],
        );
        self::assertStringEndsWith('/portal/', $f->email->sent[1][3]);
    }

    private function service(\SisFixture $s): InstitutionProfileService
    {
        return new InstitutionProfileService(
            new SqlInstitutionProfileRepository($s->sql),
            $s->access,
            $s->transactions,
            $s->audit,
            $s->clock,
        );
    }

    private function identity(\SisFixture $s, string $portal): SqlInstitutionIdentity
    {
        return new SqlInstitutionIdentity($s->sql, $portal);
    }

    private function worker(\SisFixture $s, MailTransport $mail): AccountSecurityNoticeWorker
    {
        return new AccountSecurityNoticeWorker(
            new SqlAccountSecurityNoticeRepository($s->sql),
            $s->accountSecurityNotices(),
            $mail,
            $s->transactions,
            $s->clock,
            $s->securityMailPolicy(),
        );
    }
}
