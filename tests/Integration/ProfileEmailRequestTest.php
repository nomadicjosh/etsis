<?php

declare(strict_types=1);

namespace Tests\Integration;

use CampusFixture;
use Domain\Person\Service\PersonProfileAccess;
use Domain\Person\Service\ProfileUpdateRequestService;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Identity\RandomInstitutionalIdGenerator;
use Infrastructure\Persistence\Repository\SqlAccessRepository;
use Infrastructure\Persistence\Repository\SqlPersonAccountRepository;
use Infrastructure\Persistence\Repository\SqlPersonProfileRepository;
use Infrastructure\Persistence\Repository\SqlProfileUpdateRequestRepository;
use PHPUnit\Framework\TestCase;

/** Owner requests to move their sign-in to another email address: a proposal staff confirm, never a change. */
final class ProfileEmailRequestTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/CampusFixture.php';
    }

    public function testAnOwnerProposesANewSignInEmailThatStaffSeePrivatelyAndCloseWithoutAnyAccountChange(): void
    {
        $c = new CampusFixture();
        $s = $c->sis;
        $staff = $s->access->actor;
        $person = $s->registrationService()->staff(
            EntityId::generate(),
            'Fictional',
            'Mover',
            'mover-old@example.invalid',
        );
        $service = $this->service($c);
        $users = $s->sql->rows('users');
        $journal = $this->journal($c);
        $this->owner($c, $person->ownerUserId);
        $id = EntityId::generate();
        $message = 'Fictional: I no longer have access to my old address.';
        $result = $service->ask(null, $id, 'email', $message, '  Mover.New@Example.Invalid ');
        self::assertSame(['responded', 0, 'email', 'ask'], [$result['status'], $result['version'],
            $result['area'], $result['action']]);
        self::assertSame($result, $service->ask(null, $id, 'email', $message, 'mover.new@example.invalid'));
        $this->rejects(
            fn () => $service->ask(null, $id, 'email', $message, 'someone-else@example.invalid'),
            ConcurrentModificationException::class,
        );
        $mine = $service->listing(null, false, area: 'email')['items'];
        self::assertCount(1, $mine);
        self::assertSame('mover.new@example.invalid', $mine[0]['requested_email']);
        self::assertArrayNotHasKey('requested_email_in_use', $mine[0]);
        self::assertSame(['ask'], array_column($service->receipts(null, $id, false), 'action'));
        $outcome = $service->outcome(null, $id, false, 'ask', 0, $message);
        self::assertSame($result, $outcome);

        // The address is sealed with the request and never reaches plain rows, audit entries or the worklist.
        $raw = json_encode([
            $s->sql->rows('sis_profile_update_requests'),
            $s->sql->rows('sis_audit'),
        ]);
        self::assertStringNotContainsStringIgnoringCase('mover.new', $raw);
        self::assertSame($users, $s->sql->rows('users'));
        self::assertSame($journal, $this->journal($c));

        $s->access->actor = $staff;
        $s->access->staff = true;
        $queue = $service->reviewQueue();
        self::assertSame(['email', 'owner'], [$queue['items'][0]['area'], $queue['items'][0]['origin']]);
        self::assertStringNotContainsStringIgnoringCase('mover.new', json_encode($queue));
        $panel = $service->listing($person->id, true, area: 'email')['items'][0];
        self::assertSame(['mover.new@example.invalid', false], [$panel['requested_email'],
            $panel['requested_email_in_use']]);
        $service->act($person->id, $id, true, 'close', 0, 'Fictional: confirmed by phone and changed.');
        self::assertSame($users, $s->sql->rows('users'));
        self::assertSame($journal, $this->journal($c));
        self::assertSame([], $service->reviewQueue()['items']);
    }

    public function testOwnAddressIsRefusedWhileAnotherAccountsAddressIsAcceptedAndShownOnlyToStaff(): void
    {
        $c = new CampusFixture();
        $s = $c->sis;
        $staff = $s->access->actor;
        $register = $s->registrationService();
        $first = $register->staff(EntityId::generate(), 'Fictional', 'First', 'first-email@example.invalid');
        $register->staff(EntityId::generate(), 'Fictional', 'Second', 'second-email@example.invalid');
        $service = $this->service($c);
        $before = $s->sql->rows('sis_profile_update_requests');
        $this->owner($c, $first->ownerUserId);
        foreach (['First-Email@Example.Invalid', '', 'not an address'] as $email) {
            $this->rejects(
                fn () => $service->ask(null, EntityId::generate(), 'email', 'Fictional.', $email),
                ValidationException::class,
            );
        }
        $this->rejects(
            fn () => $service->ask(null, EntityId::generate(), 'email', 'Fictional.'),
            ValidationException::class,
        );
        $this->rejects(
            fn () => $service->ask(null, EntityId::generate(), 'identity', 'Fictional.', 'x@example.invalid'),
            ValidationException::class,
        );
        self::assertSame($before, $s->sql->rows('sis_profile_update_requests'));

        // Accepted exactly like a free address, so a signed-in account cannot test which addresses have accounts.
        $id = EntityId::generate();
        $taken = $service->ask(null, $id, 'email', 'Fictional: please use this one.', 'SECOND-email@example.invalid');
        self::assertSame(['responded', 0], [$taken['status'], $taken['version']]);
        $mine = $service->listing(null, false, area: 'email')['items'][0];
        self::assertArrayNotHasKey('requested_email_in_use', $mine);
        $this->rejects(
            fn () => $service->ask(null, EntityId::generate(), 'email', 'Fictional again.', 'third@example.invalid'),
            ConcurrentModificationException::class,
        );

        $s->access->actor = $staff;
        $s->access->staff = true;
        $panel = $service->listing($first->id, true, area: 'email')['items'][0];
        self::assertSame(['second-email@example.invalid', true], [$panel['requested_email'],
            $panel['requested_email_in_use']]);
        $staffRequest = $service->listing($first->id, true)['areas'];
        self::assertArrayHasKey('email', $staffRequest);
    }

    private function owner(CampusFixture $c, ?EntityId $owner): void
    {
        $c->sis->access->actor = $owner;
        $c->sis->access->staff = false;
        $c->sis->access->grants = [];
    }

    private function service(CampusFixture $c): ProfileUpdateRequestService
    {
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
            $s->audit,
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
