<?php

declare(strict_types=1);

namespace Tests\Integration;

use CampusFixture;
use DateTimeImmutable;
use Domain\Admissions\Service\AdmissionCaseworkService;
use Domain\Portal\Query\NextStepsQuery;
use Domain\Portal\Query\NextStepsQueryHandler;
use Domain\Portal\Service\AgreementNextSteps;
use Domain\Portal\Service\ApplicationNextSteps;
use Domain\Portal\Service\BalanceNextSteps;
use Domain\Portal\Service\HoldNextSteps;
use Domain\Portal\Service\NextStepsService;
use Domain\Portal\Service\RegistrationNextSteps;
use Domain\Portal\Service\WaitlistNextSteps;
use Domain\Portal\ValueObject\NextSteps;
use Domain\Registration\Repository\RegistrationRepository;
use Domain\Registration\Waitlist\WaitlistPolicy;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\ValueObject\DateRange;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Restriction;
use EventStoreFixture;
use PHPUnit\Framework\TestCase;
use SisFixture;
use Tests\Support\AdmissionChangeRequestFixture;

/** The portal's read-only next steps: fictional applicants, students, sections and deadlines only. */
final class PortalNextStepsTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/CampusFixture.php';
        require_once dirname(__DIR__) . '/Support/AdmissionChangeRequestFixture.php';
    }

    public function testApplicantSeesRequestedChecklistItemsAndTheirPendingQuestionInPriorityOrder(): void
    {
        $f = new AdmissionChangeRequestFixture();
        $s = $f->sis;
        $casework = $f->casework();
        $casework->save($f->application, [
            'office' => 'Admissions',
            'private_notes' => 'Fictional private staff note.',
            'items' => [
                $this->checklist('transcript', 'Previous transcript', '2026-09-01'),
                $this->checklist('essay', 'Personal statement', ''),
                $this->checklist('private', 'Private staff task', '2026-08-20', false),
                ['status' => 'received'] + $this->checklist('test', 'Placement result', ''),
            ],
        ], 0, 'me');
        $owner = $f->owner();
        $page = $owner->listing($f->application, true);
        $owner->request(
            $f->application,
            new EntityId($page['new_id']),
            'checklist',
            'Fictional question about my transcript.',
            $page['application_revision'],
        );
        $campus = new CampusFixture($s);
        $facts = $this->facts($s);
        $result = $this->service($campus, $casework)->forOwner();

        self::assertSame($facts, $this->facts($s));
        self::assertFalse($result['students']);
        self::assertSame(0, $result['more']);
        self::assertSame(
            [
                ['application_item', NextSteps::DEADLINE, ['on' => '2026-09-01'], 'Previous transcript'],
                ['application_item', NextSteps::ACTION, null, 'Personal statement'],
                ['application_request_pending', NextSteps::INFO, null, null],
            ],
            array_map(
                static fn(array $item): array => [$item['code'], $item['priority'], $item['due'],
                    $item['params']['item'] ?? null],
                $result['items'],
            ),
        );
        self::assertSame('BSCS', $result['items'][0]['params']['program']);
        self::assertSame('/portal/student/applications/', $result['items'][0]['link']);
        $json = json_encode($result, JSON_THROW_ON_ERROR);
        $hidden = ['Private staff task', 'Fictional private staff note', 'Fictional question', 'Placement result'];
        foreach ($hidden as $text) {
            self::assertStringNotContainsString($text, $json);
        }
        self::assertNoReasonKeys($result);
    }

    public function testStudentSeesHoldSeatOfferOpenWindowAndBalanceWithoutAnotherStudentsFacts(): void
    {
        $s = new SisFixture();
        $campus = new CampusFixture($s);
        $owner = $s->access->actor;
        $student = $s->student();
        $s->service->register($student->id, $s->section()->id, true);
        [$section, $other] = $this->offeredSeat($s, $student->id);
        $window = $s->registration->window($s->term);
        $pending = $s->windowPolicies()->review($s->term, $window, 0, 'Fictional policy approval.');
        $s->windowPolicies()->publish($s->term, $pending['review_token']);
        $this->hold($s, $student->personId);
        $this->hold($s, $other->personId);
        $calendar = $s->sql->rows('sis_term_calendar', ['id' => $s->term->value], 1)[0] ?? null;
        if ($calendar === null) {
            $s->sql->insert('sis_term_calendar', ['id' => $s->term->value, 'kind' => 'standard',
                'name' => 'Fictional Fall 2026', 'version' => 0]);
        } else {
            $s->sql->update('sis_term_calendar', ['name' => 'Fictional Fall 2026'], ['id' => $s->term->value]);
        }
        $s->access->actor = $owner;
        $s->access->staff = false;
        $facts = $this->facts($s);

        $result = $this->service($campus)->forOwner($student->personId);

        self::assertSame($facts, $this->facts($s));
        self::assertTrue($result['students']);
        self::assertSame($student->personId->value, $result['person_id']);
        self::assertSame($s->clock->now()->getTimezone()->getName(), $result['timezone']);
        $codes = array_map(static fn(array $item): array => [$item['code'], $item['priority']], $result['items']);
        self::assertSame([
            ['waitlist_offer', NextSteps::DEADLINE],
            ['hold_blocks_registration', NextSteps::ACTION],
            ['balance_due', NextSteps::ACTION],
            ['registration_open', NextSteps::INFO],
        ], $codes);
        $offer = $result['items'][0];
        self::assertSame(
            ['at' => $s->clock->now()->setTimezone(new \DateTimeZone('UTC'))->modify('+48 hours')
                ->format('Y-m-d\TH:i:s\Z')],
            $offer['due'],
        );
        self::assertSame($section->code, $offer['params']['section']);
        self::assertSame(['amount_minor' => 10000, 'currency' => 'USD'], $result['items'][2]['params']);
        self::assertSame(['at' => '2026-08-31T07:00:00Z'], $result['items'][3]['due']);
        self::assertSame(['term' => 'Fictional Fall 2026'], $result['items'][3]['params']);
        self::assertSame([], $result['items'][1]['params']);
        $json = json_encode($result, JSON_THROW_ON_ERROR);
        foreach (['NEXTHOLD', $other->id->value, $other->personId->value, $student->id->value] as $text) {
            self::assertStringNotContainsString($text, $json);
        }
        self::assertNoReasonKeys($result);
    }

    public function testAPersonWithNothingOutstandingGetsAnEmptyList(): void
    {
        $s = new SisFixture();
        $campus = new CampusFixture($s);
        $s->legacyPerson($s->access->actor, 'Fictional', 'Visitor');
        $facts = $this->facts($s);

        $result = $this->service($campus)->forOwner();

        self::assertSame([], $result['items']);
        self::assertSame(0, $result['more']);
        self::assertFalse($result['students']);
        self::assertSame($facts, $this->facts($s));
    }

    public function testAFailingSourceIsReportedAsUncheckedWhileTheOthersStayCurrent(): void
    {
        $s = new SisFixture();
        $campus = new CampusFixture($s);
        $student = $s->student();
        $s->service->register($student->id, $s->section()->id, true);
        $broken = $this->createStub(RegistrationRepository::class);
        $broken->method('blockingRestriction')->willThrowException(
            new \Domain\Shared\EventSourcing\CorruptHistoryException()
        );
        $facts = $this->facts($s);

        $result = $this->service($campus, holds: $broken)->forOwner();

        self::assertSame($facts, $this->facts($s));
        self::assertSame(
            [['balance_due', NextSteps::ACTION, 'accounts'], ['unavailable', NextSteps::INFO, 'holds']],
            array_map(
                static fn(array $item): array => [$item['code'], $item['priority'], $item['area']],
                $result['items'],
            ),
        );
        self::assertSame([], $result['items'][1]['params']);
    }

    public function testOwnershipRefusalsAreNeverSoftenedIntoUncheckedAreas(): void
    {
        $s = new SisFixture();
        $campus = new CampusFixture($s);
        $student = $s->student();
        $outsider = $s->student($s->user());
        $denied = $this->createStub(RegistrationRepository::class);
        $denied->method('blockingRestriction')->willThrowException(new AccessDeniedException());
        foreach (
            [fn() => $this->service($campus)->forOwner($outsider->personId),
            fn() => $this->service($campus, holds: $denied)->forOwner($student->personId)] as $read
        ) {
            try {
                $read();
                self::fail('A next-steps read crossed its owner boundary.');
            } catch (AccessDeniedException) {
                self::assertTrue(true);
            }
        }
        $s->access->actor = $s->user();
        $this->expectException(\Domain\Shared\Exception\RecordNotFoundException::class);
        $this->service($campus)->forOwner();
    }

    public function testQueryHandlerReturnsTheOwnersArrangedSteps(): void
    {
        $s = new SisFixture();
        $campus = new CampusFixture($s);
        $student = $s->student();
        $s->service->register($student->id, $s->section()->id, true);

        $result = new NextStepsQueryHandler($this->service($campus))->handle(new NextStepsQuery($student->personId));

        self::assertSame(['person_id', 'timezone', 'students', 'items', 'more'], array_keys($result));
        self::assertSame('balance_due', $result['items'][0]['code']);
    }

    public function testArrangementCapsTheListAndCountsTheRest(): void
    {
        $items = [
            NextSteps::item('accounts', 'balance_due', NextSteps::ACTION, ['amount_minor' => 1, 'currency' => 'USD']),
        ];
        for ($i = 1; $i <= 12; $i++) {
            $items[] = NextSteps::item('waitlists', 'waitlist_place', NextSteps::INFO, [
                'course' => 'FIC-' . $i, 'section' => '01', 'rank' => $i,
            ]);
        }
        $agreement = ['title' => 'B', 'term' => ''];
        $items[] = NextSteps::item('agreements', 'agreement_decide', NextSteps::DEADLINE, $agreement, [
            'on' => '2026-09-02',
        ]);
        $seat = ['course' => 'A', 'section' => '01'];
        $items[] = NextSteps::item('waitlists', 'waitlist_offer', NextSteps::DEADLINE, $seat, [
            'at' => '2026-09-02T08:00:00Z',
        ]);

        $arranged = NextSteps::arrange($items);

        self::assertCount(NextSteps::SHOWN, $arranged['items']);
        self::assertSame(5, $arranged['more']);
        self::assertSame(
            ['waitlist_offer', 'agreement_decide', 'balance_due', 'waitlist_place'],
            array_slice(array_column($arranged['items'], 'code'), 0, 4),
        );
        foreach ([['reason' => 'x'], ['Note' => 'x'], ['detail' => ['nested']]] as $params) {
            try {
                NextSteps::item('holds', 'hold_blocks_registration', NextSteps::ACTION, $params);
                self::fail('A next step accepted a detail it must not carry.');
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testAHoldNamesItsRecordedOfficeWithoutItsCodeOrNote(): void
    {
        $s = new SisFixture();
        $campus = new CampusFixture($s);
        $owner = $s->access->actor;
        $student = $s->student();
        $s->restrictions()->create(new Restriction(
            EntityId::generate(),
            $student->personId,
            'OFFICEHOLD',
            99,
            new DateRange(new DateTimeImmutable('2026-01-01')),
            true,
        ), 'Fictional private hold note.', $s->office);
        $s->access->actor = $owner;
        $s->access->staff = false;
        $facts = $this->facts($s);

        $result = $this->service($campus)->forOwner($student->personId);

        self::assertSame($facts, $this->facts($s));
        $holds = array_values(array_filter(
            $result['items'],
            static fn(array $item): bool => $item['area'] === 'holds',
        ));
        self::assertCount(1, $holds);
        self::assertSame('hold_blocks_registration_office', $holds[0]['code']);
        self::assertSame(['office' => 'Fictional Registrar'], $holds[0]['params']);
        $json = json_encode($result, JSON_THROW_ON_ERROR);
        foreach (['OFFICEHOLD', 'Fictional private hold note.', $s->office->value] as $text) {
            self::assertStringNotContainsString($text, $json);
        }
    }

    private function service(
        CampusFixture $campus,
        ?AdmissionCaseworkService $casework = null,
        ?RegistrationRepository $holds = null,
    ): NextStepsService {
        $s = $campus->sis;
        $names = new \Domain\Portal\Service\TermNames(
            new \Infrastructure\Persistence\Repository\SqlAcademicCalendarRepository($s->sql),
        );
        return new NextStepsService(
            $campus->repository,
            $s->access,
            $s->clock,
            new ApplicationNextSteps($campus->repository, $casework ?? self::casework($s), $names),
            new HoldNextSteps(
                $holds ?? $s->registration,
                $s->restrictionLedger(),
                new \Infrastructure\Persistence\Repository\SqlOfficeRepository($s->sql),
            ),
            new WaitlistNextSteps($s->waitlists()),
            new RegistrationNextSteps($campus->repository, $s->admissions, $s->windowPolicies(), $names),
            new BalanceNextSteps($campus->service),
            new AgreementNextSteps($s->agreements()),
        );
    }

    private static function casework(SisFixture $s): AdmissionCaseworkService
    {
        return new AdmissionCaseworkService(
            new \Infrastructure\Persistence\Repository\SqlAdmissionCaseworkRepository($s->sql, $s->dropCipher),
            $s->admissions,
            new \Infrastructure\Persistence\Repository\SqlPersonAccountRepository(
                $s->sql,
                $s->admissions,
                new \Infrastructure\Identity\RandomInstitutionalIdGenerator(),
            ),
            $s->access,
            new \Infrastructure\Persistence\SqlActorDirectory($s->sql),
            $s->transactions,
            $s->audit,
            $s->clock,
            new \Infrastructure\Persistence\Repository\SqlAccessRepository($s->sql),
            new \Infrastructure\Persistence\Repository\SqlAdmissionUpdatesRepository($s->sql),
            $s->admissionPolicy(),
            $s->decisionLedger(),
            $s->feeClearance(),
            $s->withdrawalRepository(),
            $s->applicationRevisions(),
            new \Infrastructure\Persistence\Repository\SqlAdmissionChangeRequestRepository($s->sql, $s->dropCipher),
        );
    }

    private function checklist(string $key, string $label, string $due, bool $visible = true): array
    {
        return ['key' => $key, 'label' => $label, 'instructions' => 'Fictional instructions.',
            'needed' => true, 'visible' => $visible, 'status' => 'pending', 'due_on' => $due];
    }

    /** A full one-seat section offers its seat to the student after another student drops. */
    private function offeredSeat(SisFixture $s, EntityId $student): array
    {
        $section = $s->section(capacity: 1);
        $filler = $s->student($s->user());
        $s->service->register($filler->id, $section->id, true);
        $waitlists = $s->waitlists();
        $policy = new WaitlistPolicy(true, 50, WaitlistPolicy::TIMED_OFFER, 48);
        $version = $waitlists->policy($section->id)['version'];
        $r = $waitlists->reviewPolicy($section->id, $policy->describe(), $version, 'Fictional approval.');
        $waitlists->confirmPolicy(
            $section->id,
            new EntityId($r['operation_id']),
            $r['policy'],
            $r['version'],
            $r['reason'],
            $r['review_token'],
        );
        $other = $s->student($s->user());
        foreach ([$student, $other->id] as $learner) {
            $r = $s->waitlists()->review($learner, $section->id, 'requested', true, null);
            $s->waitlists()->confirm(
                $learner,
                $section->id,
                new EntityId($r['operation_id']),
                $r['action'],
                true,
                $r['revision'],
                $r['review_token'],
                $r['reason'],
            );
        }
        $drop = $s->drops->review($filler->id, $section->id);
        $s->drops->commit(
            $filler->id,
            $section->id,
            new EntityId($drop['enrollment_id']),
            $drop['version'],
            new EntityId($drop['operation_id']),
            $drop['revision'],
            $drop['effective_on'],
        );
        self::assertSame(1, $s->waitlistOffers()->sweep(10)['offered']);
        return [$section, $other];
    }

    private function hold(SisFixture $s, EntityId $person): void
    {
        new \Infrastructure\Persistence\Repository\SqlRestrictionRepository($s->sql)->add(new Restriction(
            EntityId::generate(),
            $person,
            'NEXTHOLD',
            100,
            new DateRange(new DateTimeImmutable('2026-01-01')),
            true,
        ));
    }

    /** Everything a read could disturb: the event journal, the audit trail and owner-facing projections. */
    private function facts(SisFixture $s): array
    {
        $facts = [EventStoreFixture::historyDigest($s->sql)];
        foreach (['sis_audit', 'sis_student_accounts', 'sis_admission_cases', 'sis_applications'] as $table) {
            $facts[$table] = $s->sql->rows($table);
        }
        return $facts;
    }

    private static function assertNoReasonKeys(array $value): void
    {
        foreach ($value as $key => $child) {
            self::assertNotSame('reason', $key);
            if (is_array($child)) {
                self::assertNoReasonKeys($child);
            }
        }
    }
}
