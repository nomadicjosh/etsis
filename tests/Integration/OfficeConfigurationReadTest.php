<?php

declare(strict_types=1);

namespace Tests\Integration;

use DateTimeImmutable;
use Domain\Office\Repository\OfficeRepository;
use Domain\Office\Service\OfficeScope;
use Domain\Office\Service\OfficeService;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlOfficeRepository;
use PHPUnit\Framework\TestCase;
use SisFixture;

final class OfficeConfigurationReadTest extends TestCase
{
    protected function setUp(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
    }

    private function service(SisFixture $fixture, ?OfficeRepository $records = null): OfficeService
    {
        return new OfficeService(
            $records ?? new SqlOfficeRepository($fixture->sql),
            $fixture->officeScope(),
            $fixture->access,
            $fixture->transactions,
            $fixture->audit,
            $fixture->clock,
        );
    }

    public function testExactReadPreservesCurrentConfigurationAndAllProtectedFacts(): void
    {
        $f = new SisFixture();
        $user = $f->user();
        $service = $this->service($f);
        $service->delegate($f->office, $user, new DateTimeImmutable('2026-08-01'), true, -1);
        $before = $f->sql->rows('sis_office_delegations');
        $history = $f->sql->rows('sis_history_events');
        $audit = $f->sql->rows('sis_audit');
        $roles = $f->sql->rows('sis_access_user_roles');
        $result = $service->delegation($f->office, $user);
        self::assertSame($f->office->value, $result['office']['id']);
        self::assertSame($user->value, $result['user_id']);
        self::assertTrue($result['user_enabled']);
        self::assertSame($before[0], $result['delegation']);
        self::assertSame('2026-08-10', $result['today']);
        self::assertSame($before, $f->sql->rows('sis_office_delegations'));
        self::assertSame($history, $f->sql->rows('sis_history_events'));
        self::assertSame($audit, $f->sql->rows('sis_audit'));
        self::assertSame($roles, $f->sql->rows('sis_access_user_roles'));
    }

    public function testOfficeAndAccountPinsDoNotReturnAnotherRelationship(): void
    {
        $f = new SisFixture();
        $service = $this->service($f);
        $other = EntityId::generate();
        $service->save($other, 'FICTIONAL', 'Fictional other office', true, -1);
        $user = $f->user();
        $service->delegate($other, $user, new DateTimeImmutable('2026-08-01'), true, -1);
        self::assertNull($service->delegation($f->office, $user)['delegation']);
        $different = $f->user();
        self::assertNull($service->delegation($other, $different)['delegation']);
        self::assertSame($user->value, $service->delegation($other, $user)['delegation']['user_id']);
        $f->sql->update('users', ['sign_in_enabled' => 0], ['user_id' => $user->value]);
        $current = $service->delegation($other, $user);
        self::assertFalse($current['user_enabled']);
        self::assertNotNull($current['delegation']);
        self::assertSame(['office', 'user_id', 'user_enabled', 'delegation', 'today'], array_keys($current));
    }

    public function testIndependentAdministrativeDutyIsRequiredWithoutGrantingHoldAccess(): void
    {
        $f = new SisFixture();
        $user = $f->user();
        $f->access->staff = false;
        $f->access->grants = [OfficeScope::ADMIN];
        self::assertNull($this->service($f)->delegation($f->office, $user)['delegation']);
        $f->access->grants = [OfficeScope::HOLD_MANAGE];
        $this->expectException(AccessDeniedException::class);
        $this->service($f)->delegation($f->office, $user);
    }

    public function testFinalAdministrativeRevocationRefusesAnEarlierSuccessfulLookup(): void
    {
        $f = new SisFixture();
        $user = $f->user();
        $records = $this->createMock(OfficeRepository::class);
        $records->expects(self::once())->method('office')->willReturn(
            new SqlOfficeRepository($f->sql)->office($f->office)
        );
        $records->expects(self::never())->method('delegates');
        $records->expects(self::once())->method('delegation')->willReturnCallback(function () use ($f): null {
            $f->access->staff = false;
            $f->access->grants = [];
            return null;
        });
        $records->method('userEnabled')->willReturn(true);
        $this->expectException(AccessDeniedException::class);
        $this->service($f, $records)->delegation($f->office, $user);
    }

    public function testMissingOfficeDoesNotCreateConfiguration(): void
    {
        $f = new SisFixture();
        $before = $f->sql->rows('sis_offices');
        try {
            $this->service($f)->delegation(EntityId::generate(), $f->user());
            self::fail('A missing office was accepted.');
        } catch (RecordNotFoundException) {
            self::assertSame($before, $f->sql->rows('sis_offices'));
            self::assertSame([], $f->sql->rows('sis_office_delegations'));
        }
    }
}
