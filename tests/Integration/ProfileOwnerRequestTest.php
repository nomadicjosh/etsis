<?php

declare(strict_types=1);

namespace Tests\Integration;

use CampusFixture;
use Domain\Person\Service\PersonProfileAccess;
use Domain\Person\Service\ProfileUpdateRequestService;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Identity\RandomInstitutionalIdGenerator;
use Infrastructure\Persistence\Repository\SqlAccessRepository;
use Infrastructure\Persistence\Repository\SqlPersonAccountRepository;
use Infrastructure\Persistence\Repository\SqlPersonProfileRepository;
use Infrastructure\Persistence\Repository\SqlProfileUpdateRequestRepository;
use PHPUnit\Framework\TestCase;

/** Owner-raised correction requests for facts the owner cannot edit, and the staff review worklist. */
final class ProfileOwnerRequestTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/CampusFixture.php';
    }

    public function testAnApplicantAsksForAnIdentityCorrectionThatStaffFindReviewAndCloseWithoutChangingFacts(): void
    {
        $c = new CampusFixture();
        $s = $c->sis;
        $staff = $s->access->actor;
        $person = $s->registrationService()->staff(
            EntityId::generate(),
            'Fictional',
            'Applicant',
            'owner-identity@example.invalid',
        );
        $service = $this->service($c);
        $journal = $this->journal($c);
        $persons = $s->sql->rows('sis_persons');
        $this->owner($c, $person->ownerUserId);
        $id = EntityId::generate();
        $message = 'Fictional: my family name should read Applicánt.';
        $result = $service->ask(null, $id, 'identity', $message);
        self::assertSame([
            'id' => $id->value, 'status' => 'responded', 'version' => 0, 'person_id' => $person->id->value,
            'channel' => 'owner', 'area' => 'identity', 'action' => 'ask',
        ], $result);
        self::assertSame($result, $service->ask(null, $id, 'identity', $message));
        $this->rejects(
            fn () => $service->ask(null, $id, 'identity', 'Fictional different wording.'),
            ConcurrentModificationException::class,
        );
        $mine = $service->listing(null, false, area: 'identity')['items'];
        self::assertCount(1, $mine);
        self::assertSame(['owner', 'responded', 0, null, $message], [$mine[0]['origin'], $mine[0]['status'],
            $mine[0]['version'], $mine[0]['instructions'], $mine[0]['response']]);
        self::assertSame(['ask'], array_column($service->receipts(null, $id, false), 'action'));
        $this->rejects(
            fn () => $service->act(null, $id, false, 'respond', 0, 'Fictional extra reply.'),
            ConcurrentModificationException::class,
        );
        $this->rejects(
            fn () => $service->act(null, $id, false, 'close', 0, 'Fictional self closure.'),
            AccessDeniedException::class,
        );
        $this->rejects(fn () => $service->reviewQueue(), AccessDeniedException::class);

        $s->access->actor = $staff;
        $s->access->staff = true;
        $queue = $service->reviewQueue();
        self::assertSame([null, null], [$queue['before'], $queue['next_before']]);
        self::assertCount(1, $queue['items']);
        self::assertSame(
            ['id', 'area', 'area_label', 'origin', 'ready_at', 'owner_changed', 'person'],
            array_keys($queue['items'][0])
        );
        self::assertSame([$id->value, 'identity', 'owner', false], [$queue['items'][0]['id'],
            $queue['items'][0]['area'], $queue['items'][0]['origin'], $queue['items'][0]['owner_changed']]);
        self::assertSame(['id' => $person->id->value, 'given_name' => 'Fictional', 'family_name' => 'Applicant',
            'institutional_id' => $person->institutionalId->value], $queue['items'][0]['person']);
        self::assertStringNotContainsString('Applicánt', json_encode($queue, JSON_UNESCAPED_UNICODE));
        $this->rejects(
            fn () => $service->request($person->id, EntityId::generate(), 'identity', 'Fictional staff request.'),
            ConcurrentModificationException::class,
        );
        $closed = $service->act($person->id, $id, true, 'close', 0, 'Fictional: we corrected the spelling.');
        self::assertSame(['closed', 1], [$closed['status'], $closed['version']]);
        self::assertSame([], $service->reviewQueue()['items']);
        self::assertSame($journal, $this->journal($c));
        self::assertSame($persons, $s->sql->rows('sis_persons'));
        self::assertSame([], $s->sql->rows('sis_students'));

        $this->owner($c, $person->ownerUserId);
        $finished = $service->listing(null, false, true, area: 'identity')['items'][0];
        self::assertSame(['closed', 'Fictional: we corrected the spelling.'], [$finished['status'],
            $finished['resolution']]);
        $photo = $service->ask(null, EntityId::generate(), 'photo', 'Fictional: the ID photo is not me.');
        self::assertSame('photo', $photo['area']);
    }

    public function testOwnersRaiseOnlyAreasTheyCannotEditAndNeverForAnotherPerson(): void
    {
        $c = new CampusFixture();
        $s = $c->sis;
        $staff = $s->access->actor;
        $register = $s->registrationService();
        $first = $register->staff(EntityId::generate(), 'Fictional', 'First', 'first-ask@example.invalid');
        $second = $register->staff(EntityId::generate(), 'Fictional', 'Second', 'second-ask@example.invalid');
        $service = $this->service($c);
        $before = $s->sql->rows('sis_profile_update_requests');
        $this->owner($c, $second->ownerUserId);
        foreach (['contact', 'addresses', 'emergency_contacts', 'education', 'unknown'] as $area) {
            $this->rejects(
                fn () => $service->ask(null, EntityId::generate(), $area, 'Fictional.'),
                ValidationException::class,
            );
        }
        $this->rejects(
            fn () => $service->ask($first->id, EntityId::generate(), 'identity', 'Fictional.'),
            AccessDeniedException::class,
        );
        $this->rejects(fn () => $service->ask(null, EntityId::generate(), 'identity', ''), ValidationException::class);
        self::assertSame($before, $s->sql->rows('sis_profile_update_requests'));

        $s->access->actor = $staff;
        $s->access->staff = true;
        $staffRequest = EntityId::generate();
        $service->request($second->id, $staffRequest, 'identity', 'Fictional: confirm your family name.');
        $this->owner($c, $second->ownerUserId);
        $this->rejects(
            fn () => $service->ask(null, EntityId::generate(), 'identity', 'Fictional duplicate.'),
            ConcurrentModificationException::class,
        );
        $reused = $staffRequest;
        $this->rejects(
            fn () => $service->ask(null, $reused, 'identity', 'Fictional: confirm your family name.'),
            ConcurrentModificationException::class,
        );
        $this->owner($c, $first->ownerUserId);
        $this->rejects(
            fn () => $service->ask(null, $staffRequest, 'identity', 'Fictional reuse across people.'),
            ConcurrentModificationException::class,
        );
    }

    public function testTheReviewQueuePagesNewestFirstAndLeavesOutPeopleTheActorMayNotManage(): void
    {
        $c = new CampusFixture();
        $s = $c->sis;
        $staff = $s->access->actor;
        $service = $this->service($c);
        $ids = [];
        $people = [];
        for ($i = 0; $i < 12; $i++) {
            $s->access->actor = $staff;
            $s->access->staff = true;
            $person = $s->registrationService()->staff(
                EntityId::generate(),
                'Fictional',
                'Queue' . $i,
                "queue-$i@example.invalid",
            );
            $people[] = $person;
            $this->owner($c, $person->ownerUserId);
            $id = EntityId::generate();
            $service->ask(null, $id, $i % 2 ? 'photo' : 'identity', "Fictional request $i.");
            $ids[] = $id->value;
        }
        $s->access->actor = $staff;
        $s->access->staff = true;
        rsort($ids);
        $first = $service->reviewQueue();
        self::assertSame(array_slice($ids, 0, 10), array_column($first['items'], 'id'));
        self::assertSame($ids[9], $first['next_before']);
        $second = $service->reviewQueue(new EntityId($first['next_before']));
        self::assertSame(array_slice($ids, 10), array_column($second['items'], 'id'));
        self::assertNull($second['next_before']);

        $roles = new SqlAccessRepository($s->sql);
        $super = $roles->roleNamed('super')->id;
        $roles->assign(\Domain\Access\Enum\GrantKind::UserRole, $people[0]->ownerUserId, $super, true);
        $s->access->staff = false;
        $s->access->grants = ['sis:person:manage'];
        $visible = array_merge(
            array_column($service->reviewQueue()['items'], 'person'),
            array_column($service->reviewQueue(new EntityId($first['next_before']))['items'], 'person'),
        );
        self::assertCount(11, $visible);
        self::assertNotContains($people[0]->id->value, array_column($visible, 'id'));
        $s->access->grants = ['sis:admissions:manage'];
        $this->rejects(fn () => $service->reviewQueue(), AccessDeniedException::class);
    }

    public function testTheReviewQueueRollsBackWhenAuthorityIsLostDuringItsRequiredAudit(): void
    {
        $c = new CampusFixture();
        $s = $c->sis;
        $staff = $s->access->actor;
        $person = $s->registrationService()
            ->staff(EntityId::generate(), 'Fictional', 'Audit', 'audit-ask@example.invalid');
        $this->owner($c, $person->ownerUserId);
        $this->service($c)->ask(null, EntityId::generate(), 'identity', 'Fictional request.');
        $s->access->actor = $staff;
        $s->access->staff = true;
        $audit = $this->createStub(\Domain\Audit\Repository\AuditTrail::class);
        $audit->method('record')->willReturnCallback(static function () use ($s): void {
            $s->access->staff = false;
            $s->access->grants = [];
        });
        $this->rejects(fn () => $this->service($c, $audit)->reviewQueue(), AccessDeniedException::class);
    }

    private function owner(CampusFixture $c, ?EntityId $owner): void
    {
        $c->sis->access->actor = $owner;
        $c->sis->access->staff = false;
        $c->sis->access->grants = [];
    }

    private function service(
        CampusFixture $c,
        ?\Domain\Audit\Repository\AuditTrail $audit = null,
    ): ProfileUpdateRequestService {
        $s = $c->sis;
        return new ProfileUpdateRequestService(
            new SqlProfileUpdateRequestRepository($s->sql, $c->cipher),
            new PersonProfileAccess(
                new SqlPersonAccountRepository($s->sql, $s->admissions, new RandomInstitutionalIdGenerator()),
                $s->admissions,
                new SqlAccessRepository($s->sql),
                $s->access,
            ),
            new SqlPersonProfileRepository($s->sql),
            $s->profileLedger(),
            $s->transactions,
            $audit ?? $s->audit,
            $s->clock,
            $s->accountSecurityNotices(),
        );
    }

    private function journal(CampusFixture $c): array
    {
        return array_map(
            $c->sis->sql->rows(...),
            ['sis_history_events', 'sis_history_streams', 'sis_history_operations'],
        );
    }

    private function rejects(callable $action, string $exceptionClass): void
    {
        try {
            $action();
        } catch (\Throwable $exception) {
            self::assertInstanceOf($exceptionClass, $exception, $exception->getMessage());
            return;
        }
        self::fail('The rejected request action was accepted.');
    }
}
