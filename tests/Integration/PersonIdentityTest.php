<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/SisFixture.php';

use Domain\Admissions\Service\AdmissionsService;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\Service\StudentAccountService;
use Domain\Person\Exception\InstitutionalIdUnavailableException;
use Domain\Person\Service\InstitutionalIdGenerator;
use Domain\Person\Service\ProfileLedger;
use Domain\Person\ValueObject\InstitutionalId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Identity\RandomInstitutionalIdGenerator;
use Infrastructure\Persistence\Repository\SqlReportRepository;
use Infrastructure\Persistence\Repository\SqlTransferRepository;
use PHPUnit\Framework\TestCase;

final class PersonIdentityTest extends TestCase
{
    private function service(
        SisFixture $f,
        ?InstitutionalIdGenerator $generator = null,
        ?AuditTrail $audit = null,
    ): AdmissionsService {
        return new AdmissionsService(
            $f->admissions,
            $f->access,
            $f->transactions,
            $audit ?? $f->audit,
            $generator ?? new RandomInstitutionalIdGenerator(),
            $f->decisionLedger(),
            $f->submissionService(),
            $f->profileLedger(),
            new \Infrastructure\Persistence\Repository\SqlPersonProfileRepository($f->sql),
        );
    }

    public function testBlankIdsAreGeneratedAndManualIdsPreserveLeadingZeros(): void
    {
        $f = new SisFixture();
        $service = $this->service($f);
        $first = $service->createPerson($f->user(), 'Alex', 'Example');
        $second = $service->createPerson($f->user(), 'Jamie', 'Example', '  ');
        $manual = $service->createPerson($f->user(), 'Morgan', 'Example', '  00001234  ');
        self::assertMatchesRegularExpression('/^P-[A-F0-9]{12}$/D', $first->institutionalId->value);
        self::assertNotSame($first->institutionalId->value, $second->institutionalId->value);
        self::assertSame('00001234', $service->person($manual->id)->institutionalId->value);
        self::assertNotSame($manual->id->value, $manual->institutionalId->value);
    }

    public function testInstitutionalIdReceiptRejectsEvidenceRemovedDuringItsAudit(): void
    {
        $f = new SisFixture();
        $service = $this->service($f);
        $person = $f->student()->personId;
        $reason = 'Fictional original identifier.';
        $service->updateInstitutionalId($person, '000123', 0, $reason);
        $intent = ProfileLedger::intent([0, '000123', $reason]);
        $operation = ProfileLedger::operation($person, $f->access->actor, $intent)->value;
        self::assertNotEmpty($f->sql->rows('sis_history_operations', ['id' => $operation]));
        $original = $service->institutionalIdReceipt($person, 1);
        $service->updateInstitutionalId($person, '000456', 1, 'Fictional later identifier.');
        $audit = $this->createMock(AuditTrail::class);
        $audit->expects(self::once())->method('record')->willReturnCallback(
            static function () use ($f, $operation): void {
                $f->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$operation]);
            },
        );
        try {
            $this->service($f, audit: $audit)->institutionalIdReceipt($person, 1);
            self::fail('The original identifier receipt accepted evidence removed during its audit.');
        } catch (CorruptHistoryException) {
            self::assertSame($original, $service->institutionalIdReceipt($person, 1));
            self::assertSame('000456', $service->person($person)->institutionalId->value);
        }
    }

    public function testDuplicateIdRejectsCreationWithoutLeavingAnOrphanPerson(): void
    {
        $f = new SisFixture();
        $service = $this->service($f);
        $service->createPerson($f->user(), 'Alex', 'Example', 'AbC-100');
        $beforeAudit = count($f->sql->rows('sis_audit'));
        try {
            $service->createPerson($f->user(), 'Jamie', 'Example', 'abc-100');
            self::fail('A duplicate institutional ID was accepted.');
        } catch (InstitutionalIdUnavailableException) {
            self::assertCount(1, $f->sql->rows('sis_persons'));
            self::assertCount(1, $f->sql->rows('sis_person_identifiers'));
            self::assertCount($beforeAudit, $f->sql->rows('sis_audit'));
        }
    }

    public function testGeneratedCollisionRetriesInAFreshTransaction(): void
    {
        $f = new SisFixture();
        $this->service($f)->createPerson($f->user(), 'Alex', 'Example', 'P-COLLISION');
        $generator = new class implements InstitutionalIdGenerator {
            public int $calls = 0;

            public function next(): InstitutionalId
            {
                return new InstitutionalId(++$this->calls === 1 ? 'P-COLLISION' : 'P-FRESH');
            }
        };
        $person = $this->service($f, $generator)->createPerson($f->user(), 'Jamie', 'Example');
        self::assertSame(2, $generator->calls);
        self::assertSame('P-FRESH', $person->institutionalId->value);
        self::assertCount(2, $f->sql->rows('sis_persons'));
    }

    public function testIdChangesReflectAcrossStudentStaffFinancialAndAcademicReadsWithoutRewritingKeys(): void
    {
        $f = new SisFixture();
        $service = $this->service($f);
        $student = $f->student();
        $section = $f->section();
        $f->service->register($student->id, $section->id);
        $hr = $f->timesheetService();
        $employee = $hr->addEmployee($student->personId, 'Teaching Assistant');
        $locator = $f->sql->one('sis_student_accounts', ['student_id' => $student->id->value]);
        $finance = $f->finance();
        $events = $f->sql->rows('sis_history_events');
        $enrollment = $f->sql->rows('sis_enrollments');
        $person = $service->updateInstitutionalId(
            $student->personId,
            '00009001',
            0,
            'Fictional ID correction.',
        );
        self::assertSame('00009001', $service->studentProfile($student->id)->person->institutionalId->value);
        self::assertSame('00009001', $hr->employeeProfile($employee)->person->institutionalId->value);
        $account = $finance->accountProfile(new \Domain\Finance\ValueObject\AccountId($locator['id']));
        self::assertSame('00009001', $account->person->institutionalId->value);
        self::assertSame('00009001', new SqlTransferRepository($f->sql, $f->gradeCatalog())->transcript($student->id)[0]['institutional_id']);
        $report = new \Domain\Reporting\StudentReport(EntityId::generate(), $f->access->actor, 'Students');
        self::assertSame('00009001', new SqlReportRepository($f->sql, $f->clock)->run($report, null, 50)[0]['institutional_id']);
        self::assertSame($student->personId->value, $person->id->value);
        self::assertSame($enrollment, $f->sql->rows('sis_enrollments'));
        $after = array_column($f->sql->rows('sis_history_events'), null, 'id');
        foreach ($events as $event) {
            self::assertSame($event, $after[$event['id']]);
        }
        self::assertStringNotContainsString('00009001', json_encode($f->sql->rows('sis_audit'), JSON_THROW_ON_ERROR));
    }

    public function testDuplicateEditAndStaleEditDoNotChangeEitherIdentity(): void
    {
        $f = new SisFixture();
        $service = $this->service($f);
        $first = $service->createPerson($f->user(), 'Alex', 'Example', '00000001');
        $second = $service->createPerson($f->user(), 'Jamie', 'Example', '00000002');
        try {
            $service->updateInstitutionalId(
                $first->id,
                '00000002',
                0,
                'Fictional ID correction.',
            );
            self::fail('A duplicate reassignment was accepted.');
        } catch (InstitutionalIdUnavailableException) {
            self::assertSame('00000001', $service->person($first->id)->institutionalId->value);
            self::assertSame('00000002', $service->person($second->id)->institutionalId->value);
        }
        $service->updateInstitutionalId(
            $first->id,
            '00000003',
            0,
            'Fictional ID correction.',
        );
        $this->expectException(ConcurrentModificationException::class);
        $service->updateInstitutionalId(
            $first->id,
            '00000004',
            0,
            'Fictional ID correction.',
        );
    }

    public function testOwnerCannotChangeTheirOwnIdWithoutAssignmentPermission(): void
    {
        $f = new SisFixture();
        $service = $this->service($f);
        $person = $service->createPerson($f->access->actor, 'Alex', 'Example');
        $f->access->staff = false;
        self::assertSame($person->institutionalId->value, $service->person($person->id)->institutionalId->value);
        $this->expectException(AccessDeniedException::class);
        $service->updateInstitutionalId(
            $person->id,
            '00009001',
            0,
            'Fictional ID correction.',
        );
    }

    public function testCreationPermissionAloneAllowsAutomaticButNotManualAssignment(): void
    {
        $f = new SisFixture();
        $service = $this->service($f);
        $f->access->staff = false;
        $f->access->grants = ['sis:person:manage'];
        $automatic = $service->createPerson($f->user(), 'Alex', 'Example');
        self::assertNotSame('', $automatic->institutionalId->value);
        $this->expectException(AccessDeniedException::class);
        $service->createPerson($f->user(), 'Jamie', 'Example', '00000123');
    }

    public function testSameIdDoesNotAdvanceVersionAndExplicitNullGeneratesAnId(): void
    {
        $f = new SisFixture();
        $service = $this->service($f);
        $person = $service->createPerson($f->user(), 'Alex', 'Example', 'STAFF-1');
        $same = $service->updateInstitutionalId($person->id, ' staff-1 ', 0, 'Fictional ID review.');
        self::assertSame(0, $same->identityVersion);
        $changed = $service->updateInstitutionalId(
            $person->id,
            null,
            0,
            'Fictional ID correction.',
        );
        self::assertSame(1, $changed->identityVersion);
        self::assertMatchesRegularExpression('/^P-[A-F0-9]{12}$/D', $changed->institutionalId->value);
    }

    public function testGeneratedAndManualCorrectionsHaveDistinctPrivateReceipts(): void
    {
        $f = new SisFixture();
        $service = $this->service($f);
        $id = $service->createPerson($f->user(), 'Alex', 'Example', 'STAFF-1')->id;
        $reason = 'Fictional verified ID correction.';
        $generated = $service->updateInstitutionalId($id, null, 0, $reason);
        $history = new \Infrastructure\EventSourcing\SqlHistoricalEventStore(
            $f->sql,
            $f->transactions,
            $f->clock,
            new \Infrastructure\EventSourcing\ProtectedEventCodec(
                EventStoreFixture::config($f->connection->queryBuilder())
            ),
            new \Infrastructure\EventSourcing\HistoricalSchemaRegistry(),
        );
        $events = $history->page(new \Domain\Shared\EventSourcing\StreamReference(
            new \Domain\Person\ValueObject\PersonProfileId($id->value),
            'person_profile',
        ))->events;
        self::assertSame($reason, $events[array_key_last($events)]->context->reason);
        $stored = json_encode($f->sql->rows('sis_history_events'), JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString($reason, $stored);
        self::assertStringNotContainsString($generated->institutionalId->value, $stored);
        $service->updateInstitutionalId($id, '00009002', 1, $reason);
        $original = ['identity_version' => 0, 'institutional_id' => null, 'reason' => $reason];
        $receipt = $service->institutionalIdReceipt($id, 1, $original);
        self::assertSame(['person_id', 'area', 'version', 'recorded_at'], array_keys($receipt));
        self::assertSame('institutional_id', $receipt['area']);
        self::assertSame($receipt, $service->institutionalIdReceipt($id, 1));
        self::assertSame(2, $service->institutionalIdReceipt($id, 2)['version']);
        self::assertNull($service->institutionalIdReceipt($id, 1, ['reason' => 'Other'] + $original));
        $manual = ['institutional_id' => $generated->institutionalId->value] + $original;
        self::assertNull($service->institutionalIdReceipt($id, 1, $manual));
        self::assertSame(
            $generated->institutionalId->value,
            $service->updateInstitutionalId($id, null, 0, $reason)->institutionalId->value
        );
        $person = $service->person($id);
        self::assertSame('00009002', $person->institutionalId->value);
        $ledger = $f->profileLedger();
        self::assertNull($ledger->profileCorrection($person, $f->access->actor, $ledger->verify($person)));
        $f->access->staff = false;
        $f->access->grants = ['sis:person:manage'];
        $this->expectException(AccessDeniedException::class);
        $service->institutionalIdReceipt($id, 1);
    }

    public function testMigrationBackfillsExistingPeopleAndPreservesIdsOnRerun(): void
    {
        $f = new SisFixture();
        $personId = EntityId::generate();
        $f->sql->insert('sis_persons', ['id' => $personId->value, 'owner_user_id' => $f->user()->value, 'given_name' => 'Alex',
            'family_name' => 'Example', 'directory_restricted' => 1]);
        $migration = new CreateSisPersonIdentifiersTable('5');
        $migration->setObjectMap(new ArrayObject([
            'phpmig.adapter' => new \Qubus\Expressive\Migration\Adapter\DbalMigrationAdapter($f->connection, 'test_migrations'),
        ]));
        $migration->up();
        $identity = $f->sql->one('sis_person_identifiers', ['person_id' => $personId->value]);
        self::assertNotSame('', $identity['institutional_id']);
        $this->service($f)->updateInstitutionalId(
            $personId,
            'RETAIN-0001',
            0,
            'Fictional ID correction.',
        );
        $assigned = $f->sql->one('sis_person_identifiers', ['person_id' => $personId->value]);
        $migration->up();
        self::assertSame($assigned, $f->sql->one('sis_person_identifiers', ['person_id' => $personId->value]));
        self::assertSame($personId->value, $f->admissions->person($personId)->id->value);
    }

    public function testHttpCreateEditLookupAndOwnerReadUseTheDedicatedField(): void
    {
        $f = new SisFixture();
        $container = new \Qubus\Injector\Psr11\Container(\Qubus\Injector\Config\InjectorFactory::create([
            \Qubus\Injector\Injector::STANDARD_ALIASES => [
                \Psr\Http\Message\ResponseFactoryInterface::class => \Qubus\Routing\Factories\ResponseFactory::class,
                \Qubus\Routing\Interfaces\MiddlewareResolver::class => \Qubus\Routing\Route\InjectorMiddlewareResolver::class,
            ],
        ]));
        require_once dirname(__DIR__) . '/Support/ServiceBuses.php';
        $buses = new \ServiceBuses(
            $this->service($f),
            $f->submissionService(),
            $f->registrationService(),
        );
        $container->share(
            new \Application\Http\Controller\SisAdmissionsController($buses->commands(), $buses->queries()),
        );
        $router = new \Qubus\Routing\Router(new \Qubus\Routing\Route\RouteCollector(), $container);
        $register = require dirname(__DIR__, 2) . '/routes/web/sis.php';
        $register($router);
        $create = new \Qubus\Http\ServerRequest([], [], '/sis/persons/', 'POST');
        $response = $router->match($create->withParsedBody(['given_name' => 'Alex', 'family_name' => 'Example',
            'operation_id' => EntityId::generate()->value, 'email' => 'fictional@example.invalid', 'institutional_id' => '00001001']));
        self::assertSame(201, $response->getStatusCode());
        $data = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('00001001', $data['institutional_id']);
        $id = $data['id'];
        $edit = new \Qubus\Http\ServerRequest([], [], '/sis/persons/' . $id . '/institutional-id/', 'POST');
        $handler = new \Qubus\Routing\Handlers\CallableRequestHandler($router->match(...));
        $privacy = new \Application\Http\Middleware\SisPrivacyMiddleware();
        $before = $f->sql->rows('sis_history_events');
        $invalidCommands = [
            ['reason' => 'Missing ID.'],
            ['institutional_id' => '', 'reason' => 'Blank ID.'],
            ['institutional_id' => null],
            ['institutional_id' => '0001', 'reason' => ' '],
            ['institutional_id' => '0001', 'reason' => str_repeat('x', 1001)],
        ];
        foreach ($invalidCommands as $invalid) {
            $refused = $privacy->process($edit->withParsedBody(['identity_version' => '0'] + $invalid), $handler);
            self::assertSame(422, $refused->getStatusCode());
            self::assertSame($before, $f->sql->rows('sis_history_events'));
        }
        $response = $router->match($edit->withParsedBody([
            'institutional_id' => 'staff-2001',
            'identity_version' => '0',
            'reason' => 'Fictional ID correction.',
        ]));
        self::assertSame(200, $response->getStatusCode());
        $edited = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('STAFF-2001', $edited['institutional_id']);
        self::assertSame(1, $edited['identity_version']);
        $lookup = new \Qubus\Http\ServerRequest([], [], '/sis/persons/lookup/', 'POST');
        $response = $router->match($lookup->withParsedBody(['institutional_id' => 'staff-2001']));
        self::assertSame($id, json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR)['id']);
        $f->access->actor = $f->admissions->person(new EntityId($id))->ownerUserId;
        $f->access->staff = false;
        $get = new \Qubus\Http\ServerRequest([], [], '/sis/persons/' . $id . '/', 'GET');
        self::assertSame('STAFF-2001', json_decode(
            (string) $router->match($get)->getBody(),
            true,
            flags: JSON_THROW_ON_ERROR
        )['institutional_id']);
        $denied = $privacy->process(
            $edit->withParsedBody([
                'institutional_id' => '00009999',
                'identity_version' => '1',
                'reason' => 'Fictional refused correction.',
            ]),
            $handler,
        );
        self::assertSame(403, $denied->getStatusCode());
        self::assertStringContainsString('no-store', $denied->getHeaderLine('Cache-Control'));
        self::assertSame('STAFF-2001', $f->admissions->person(new EntityId($id))->institutionalId->value);
    }

    public function testTheCorrectionReadReturnsOnlyTheEditorsRecordedOrUnchangedIdentity(): void
    {
        $f = new SisFixture();
        $service = $this->service($f);
        $person = $service->createPerson($f->user(), 'Alex', 'Example', 'STAFF-1');
        $same = $service->institutionalIdCorrection($person->id, ' staff-1 ', 0, 'Fictional ID review.');
        self::assertSame([0, 'STAFF-1'], [$same->identityVersion, $same->institutionalId->value]);
        $events = $f->sql->rows('sis_history_events');
        try {
            $service->institutionalIdCorrection($person->id, 'STAFF-2', 0, 'Fictional ID correction.');
            self::fail('An unrecorded correction was read back.');
        } catch (\Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertSame($events, $f->sql->rows('sis_history_events'));
        }
        $changed = $service->updateInstitutionalId($person->id, null, 0, 'Fictional ID correction.');
        $events = $f->sql->rows('sis_history_events');
        $read = $service->institutionalIdCorrection($person->id, null, 0, 'Fictional ID correction.');
        self::assertSame(
            [$changed->id->value, $changed->institutionalId->value, $changed->identityVersion],
            [$read->id->value, $read->institutionalId->value, $read->identityVersion],
        );
        self::assertSame($events, $f->sql->rows('sis_history_events'));
        $f->access->actor = $f->user();
        $this->expectException(\Domain\Shared\Exception\ConcurrentModificationException::class);
        $service->institutionalIdCorrection($person->id, null, 0, 'Fictional ID correction.');
    }
}
