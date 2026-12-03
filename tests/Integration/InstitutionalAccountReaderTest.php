<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Access\Enum\GrantKind;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\ValueObject\InstitutionalSsoAudience;
use Infrastructure\Security\SqlInstitutionalAccountReader;
use Infrastructure\Security\SqlLoginAccountStateReader;
use PersonManagementFixture;
use PHPUnit\Framework\TestCase;

final class InstitutionalAccountReaderTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/PersonManagementFixture.php';
    }

    private function reader(PersonManagementFixture $f): SqlInstitutionalAccountReader
    {
        return new SqlInstitutionalAccountReader($f->sis->sql, new SqlLoginAccountStateReader($f->sis->sql));
    }

    public function testDashboardPermissionDoesNotTurnAProspectIntoSsoStaffAndReadingCreatesNoFacts(): void
    {
        $f = new PersonManagementFixture();
        $p = $f->person();
        $before = $f->sis->sql->rows('sis_history_events');
        $account = $this->reader($f)->current($p->ownerUserId);
        self::assertFalse($f->access->allows($p->ownerUserId->value, 'admin:dashboard'));
        self::assertFalse($account->eligible(new InstitutionalSsoAudience()));
        self::assertSame($p->id->value, $account->person->value);
        self::assertSame('{"institutional_account":"[protected]"}', json_encode($account, JSON_THROW_ON_ERROR));
        self::assertSame($before, $f->sis->sql->rows('sis_history_events'));
        $f->access->assign(GrantKind::UserRole, $p->ownerUserId, $f->access->roleNamed('staff')->id, true);
        $staff = $this->reader($f)->current($p->ownerUserId);
        self::assertTrue($staff->eligible(new InstitutionalSsoAudience()));
        self::assertNotSame($account->revision, $staff->revision);
    }

    public function testActualStudentCapabilityNeedsItsSeparateOptInAndDoesNotBorrowAnotherPersonsStudent(): void
    {
        $f = new PersonManagementFixture();
        $p = $f->person();
        $f->sis->student();
        self::assertFalse($this->reader($f)->current($p->ownerUserId)->eligible(new InstitutionalSsoAudience(true)));
        $a = $f->sis->legacyApplication($p->id, $f->sis->program, $f->sis->term);
        $f->sis->legacyAdmissionDecision($a->id, true);
        $student = $f->sis->legacyStudent($a->id);
        $account = $this->reader($f)->current($p->ownerUserId);
        self::assertTrue($account->hasOwnStudentRecord);
        self::assertFalse($account->eligible(new InstitutionalSsoAudience()));
        self::assertTrue($account->eligible(new InstitutionalSsoAudience(true)));
        $f->sis->sql->update('sis_students', ['active' => 0], ['id' => $student->id->value]);
        self::assertTrue($this->reader($f)->current($p->ownerUserId)->eligible(new InstitutionalSsoAudience(true)));
    }

    public function testAnActualAdministratorDisableBlocksBothAudiencesAndChangesTheSourceReference(): void
    {
        $f = new PersonManagementFixture();
        $p = $f->person();
        $f->access->assign(GrantKind::UserRole, $p->ownerUserId, $f->access->roleNamed('staff')->id, true);
        $before = $this->reader($f)->current($p->ownerUserId);
        $version = $f->accounts->view($p->id)['version'];
        $f->accounts->signIn(
            $p->id,
            false,
            $version,
            EntityId::generate(),
            'Fictional administrator disabled sign-in.'
        );
        $disabled = $this->reader($f)->current($p->ownerUserId);
        self::assertFalse($disabled->signInEnabled);
        self::assertFalse($disabled->eligible(new InstitutionalSsoAudience()));
        self::assertFalse($disabled->eligible(new InstitutionalSsoAudience(true)));
        self::assertNotSame($before->revision, $disabled->revision);
    }

    public function testCredentialChangesAndRoleRemoveRestoreCyclesDoNotKeepAnEarlierSourceReference(): void
    {
        $f = new PersonManagementFixture();
        $p = $f->person();
        $role = $f->access->roleNamed('staff')->id;
        $f->access->assign(GrantKind::UserRole, $p->ownerUserId, $role, true);
        $original = $this->reader($f)->current($p->ownerUserId);
        $f->access->assign(GrantKind::UserRole, $p->ownerUserId, $role, false);
        $f->access->assign(GrantKind::UserRole, $p->ownerUserId, $role, true);
        $restored = $this->reader($f)->current($p->ownerUserId);
        self::assertTrue($restored->eligible(new InstitutionalSsoAudience()));
        self::assertNotSame($original->revision, $restored->revision);
        $f->accounts->password(
            $p->id,
            'fictional-new-password-for-this-account',
            $f->accounts->view($p->id)['version']
        );
        self::assertNotSame($restored->revision, $this->reader($f)->current($p->ownerUserId)->revision);
    }

    public function testLostCanonicalOwnershipAndMissingAccountsReturnNoCandidate(): void
    {
        $f = new PersonManagementFixture();
        $p = $f->person();
        self::assertNull($this->reader($f)->current(EntityId::generate()));
        $f->sis->sql->update('sis_persons', ['owner_user_id' => null], ['id' => $p->id->value]);
        self::assertNull($this->reader($f)->current($p->ownerUserId));
    }

    public function testAnUnboundedRoleInventoryCannotProducePartialEligibility(): void
    {
        $f = new PersonManagementFixture();
        $p = $f->person();
        for ($i = 0; $i < 101; $i++) {
            $role = EntityId::generate();
            $f->sis->sql->insert('sis_access_roles', ['id' => $role->value, 'name' => 'Fictional-' . $i,
                'description' => 'Fictional bounded source.', 'is_system' => 0]);
            $f->access->assign(GrantKind::UserRole, $p->ownerUserId, $role, true);
        }
        $this->expectException(HistoryReadLimitException::class);
        $this->reader($f)->current($p->ownerUserId);
    }
}
