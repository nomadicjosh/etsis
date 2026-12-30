<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryVerificationFailedException;
use Domain\Shared\EventSourcing\HistoryVerificationStage;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Operations\MaintenanceState;
use Domain\Shared\ValueObject\EntityId;
use Domain\Shared\ValueObject\DateRange;
use Domain\Student\Restriction;
use Domain\Transfer\ValueObject\AwardChange;
use Infrastructure\Persistence\Repository\SqlAcademicInputRepository;
use Infrastructure\Persistence\Repository\SqlStudentRecordRepository;
use Infrastructure\Persistence\Repository\SqlRestrictionRepository;
use Infrastructure\Projection\SqlAcademicProjectionVerifier;
use Infrastructure\Projection\SqlApplicationProjectionVerifier;
use Infrastructure\Projection\SqlApplicationIntakeRecovery;
use Infrastructure\Projection\SqlStudentActivityRecovery;
use Infrastructure\Projection\SqlPursuitRecovery;
use Infrastructure\Projection\SqlPrimaryProgramRecovery;
use Domain\Catalog\Service\PublishedProgramReader;
use Infrastructure\Persistence\Repository\SqlCatalogYearRepository;
use Infrastructure\Persistence\Repository\SqlProgramDefinitionRepository;
use Infrastructure\Projection\SqlRestrictionRecovery;
use EventStoreFixture;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\AcademicRecoveryServices;
use Tests\Support\WorkflowRecoveryFixture;

/** The same bounded real-service/process-loss cases run against fictional SQLite or an opted-in native database. */
final class AcademicAdmissionsRecoveryTest extends TestCase
{
    private WorkflowRecoveryFixture $fixture;

    protected function setUp(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            self::markTestSkipped('The isolated process-loss checks require POSIX signals.');
        }
        require_once dirname(__DIR__) . '/Support/WorkflowRecoveryFixture.php';
        require_once dirname(__DIR__) . '/Support/AcademicRecoveryServices.php';
        $this->fixture = new WorkflowRecoveryFixture();
    }

    protected function tearDown(): void
    {
        if (isset($this->fixture)) {
            $this->fixture->close();
        }
    }

    private function interrupted(string $action, #[\SensitiveParameter] array $command, string $auditAction): void
    {
        $r = $this->fixture;
        $before = $r->facts();
        $worker = $r->start($action, $command, $auditAction);
        $r->send($worker, 'go');
        $r->await($worker, 'staged');
        self::assertSame($before, $r->facts(), 'Another connection saw an uncommitted decision.');
        $r->kill($worker);
        self::assertSame($before, $r->facts(), 'Process loss left a partial decision, projection or receipt.');
    }

    private function lostReply(string $action, #[\SensitiveParameter] array $command): void
    {
        $r = $this->fixture;
        $worker = $r->start($action, $command, loseReply: true);
        $r->send($worker, 'go');
        $r->await($worker, 'committed');
        $r->kill($worker);
    }

    private function application(): array
    {
        require_once dirname(__DIR__) . '/Support/AcademicCalendarFixture.php';
        $s = $this->fixture->sis;
        $calendar = new \AcademicCalendarFixture($s);
        $calendar->type();
        $year = $calendar->year(2027);
        $term = new EntityId($s->sql->rows('sis_term_calendar', ['academic_year_id' => $year['id']], 1)[0]['id']);
        $target = EntityId::generate();
        $s->sql->insert('sis_programs', ['id' => $target->value, 'code' => 'ARTS-UG', 'title' => 'Fictional Arts']);
        $owner = $s->user();
        $s->sql->update('users', ['email' => 'fictional-applicant@example.invalid'], ['user_id' => $owner->value]);
        $person = $s->admissionsService()->createPerson($owner, 'Fictional', 'Applicant');
        $id = EntityId::generate();
        $s->submissionService()->apply($id, $person->id, $s->program, $term);
        return [$id, $target, $person, $term];
    }

    public static function admissionsStages(): array
    {
        return ['program correction' => ['correct_program'], 'acceptance' => ['admit'],
            'matriculation' => ['matriculate']];
    }

    #[DataProvider('admissionsStages')]
    public function testAdmissionsDecisionsSurviveProcessLossAndOriginalRetries(string $stage): void
    {
        $r = $this->fixture;
        $s = $r->sis;
        [$application, $target, $person, $term] = $this->application();
        $programs = new AcademicRecoveryServices($s)->programs();
        $intake = $s->sql->rows('sis_application_intake');
        $decision = $s->decisionService();
        $stale = $decision->review($application, true, 'Fictional original-program review.');
        $programReview = $programs->review($application, $target, 'Fictional target correction.');
        $programCommand = ['application' => $application->value, 'token' => $programReview['review_token']];
        if ($stage === 'correct_program') {
            $this->interrupted($stage, $programCommand, 'admissions.program_corrected');
            $this->lostReply($stage, $programCommand);
        }
        $corrected = $programs->commit($application, $programCommand['token']);
        self::assertSame($target->value, $s->admissions->application($application)->programId->value);
        self::assertSame($intake, $s->sql->rows('sis_application_intake'));
        self::assertSame(
            $application->value,
            $s->submissionService()->apply($application, $person->id, $s->program, $term)->id->value
        );
        try {
            $decision->commit($application, $stale['review_token']);
            self::fail('A review of the original target survived its correction.');
        } catch (ConcurrentModificationException) {
            self::assertSame('submitted', $s->admissions->application($application)->status->value);
        }
        $acceptance = $decision->review($application, true, 'Fictional corrected-program acceptance.');
        $accept = ['application' => $application->value, 'token' => $acceptance['review_token']];
        if ($stage === 'admit') {
            $this->interrupted($stage, $accept, 'admissions.accepted');
            $this->lostReply($stage, $accept);
        }
        $accepted = $decision->commit($application, $accept['token']);
        $matriculation = $s->matriculationService();
        $matriculate = ['application' => $application->value,
            'token' => $matriculation->review($application, 'Fictional matriculation review.')['review_token']];
        if ($stage === 'matriculate') {
            $this->interrupted($stage, $matriculate, 'student.matriculated');
            $this->lostReply($stage, $matriculate);
        }
        $enrolled = $matriculation->commit($application, $matriculate['token']);
        $student = $s->admissions->student(new EntityId($enrolled['student_id']));
        self::assertSame($person->id->value, $student->personId->value);
        self::assertSame($target->value, $student->programId->value);
        self::assertCount(1, $s->sql->rows('sis_persons'));
        self::assertCount(1, $s->sql->rows('sis_students'));
        self::assertCount(1, $s->sql->rows('sis_student_programs'));
        self::assertSame('verified', new SqlApplicationProjectionVerifier(
            $s->sql,
            $s->admissions,
            $s->decisionLedger()
        )->verify($application)->status);
        $before = $r->facts();
        $s->clock->time = $s->clock->time->modify('+1 hour');
        self::assertSame($corrected, $programs->commit($application, $programCommand['token']));
        self::assertSame($accepted, $decision->commit($application, $accept['token']));
        self::assertSame($enrolled, $matriculation->commit($application, $matriculate['token']));
        self::assertSame($before, $r->facts(), 'Original retries rewound a later decision or duplicated a person.');
    }

    public function testApplicationRoutingRecoveryPreservesMatriculationAndOriginalReceipts(): void
    {
        $r = $this->fixture;
        $s = $r->sis;
        [$id, $target, $person, $term] = $this->application();
        $legacy = $s->legacyApplication($person->id, $s->program, $term);
        $programs = new AcademicRecoveryServices($s)->programs();
        $correction = $programs->review($id, $target, 'Fictional reviewed target correction');
        $corrected = $programs->commit($id, $correction['review_token']);
        $decision = $s->decisionService();
        $acceptance = $decision->review($id, true, 'Fictional acceptance');
        $accepted = $decision->commit($id, $acceptance['review_token']);
        $matriculation = $s->matriculationService();
        $review = $matriculation->review($id, 'Fictional original matriculation');
        $enrolled = $matriculation->commit($id, $review['review_token']);
        $where = ['id' => $id->value];
        $table = 'sis_applications';
        $before = $r->facts();
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $repair = new \Infrastructure\Projection\SqlApplicationRoutingRecovery(
            $s->sql,
            EventStoreFixture::history($s->connection->queryBuilder()),
            $s->admissions,
            $s->decisionLedger(),
            $mode,
            $s->transactions,
            new \Infrastructure\Persistence\SqlApplicationRevisionCheckpoint($s->sql, $s->dropCipher),
            new \Infrastructure\Persistence\Repository\SqlApplicationRevisionRepository($s->sql, $s->dropCipher),
        );
        self::assertSame('ready', $repair->run($id, false, 500));
        self::assertSame('maintenance_required', $repair->run($id, true, 500));
        $window = MaintenanceState::down(300, $s->clock->now());
        self::assertSame('unrecorded', $repair->run($legacy->id, true, 500));
        $s->sql->update($table, [
            'program_id' => $s->program->value, 'status' => 'accepted', 'version' => 0,
        ], $where);
        $damaged = $r->facts();
        $r->withReadOnlyConnection(static function () use ($repair, $id): void {
            self::assertSame('needs_reconciliation', $repair->run($id, false, 500));
        });
        self::assertSame($damaged, $r->facts());

        $matHead = $s->sql->one('sis_history_streams', ['aggregate_id' => $id->value, 'stream_type' => 'matriculation']);
        $receipt = $s->sql->one('sis_history_operations', ['stream_id' => $matHead['id']]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$receipt['id']]);
        try {
            $repair->run($id, true, 500);
            self::fail('Application routing accepted a missing matriculation operation receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame('accepted', $s->sql->one($table, $where)['status']);
        }
        $s->sql->insert('sis_history_operations', $receipt);

        $pursuit = ['id' => $enrolled['assignment_id']];
        $s->sql->update('sis_student_programs', ['program_id' => $s->program->value], $pursuit);
        try {
            $repair->run($id, true, 500);
            self::fail('Application routing accepted a conflicting original pursuit.');
        } catch (CorruptHistoryException) {
            self::assertSame('accepted', $s->sql->one($table, $where)['status']);
        }
        $s->sql->update('sis_student_programs', ['program_id' => $target->value], $pursuit);

        $pdo = $s->connection->pdo;
        $postgres = $s->sql->driver() === 'pgsql';
        if ($postgres) {
            $pdo->exec("CREATE FUNCTION reject_fixture_application_route() RETURNS trigger LANGUAGE plpgsql AS
                'BEGIN RAISE EXCEPTION ''fictional application refusal''; END'");
            $pdo->exec('CREATE TRIGGER reject_fixture_application_route BEFORE UPDATE OF status ON sis_applications
                FOR EACH ROW EXECUTE FUNCTION reject_fixture_application_route()');
        } elseif ($s->sql->driver() === 'mysql') {
            $pdo->exec("CREATE TRIGGER reject_fixture_application_route BEFORE UPDATE ON sis_applications
                FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fictional application refusal'");
        } else {
            $pdo->exec("CREATE TRIGGER reject_fixture_application_route BEFORE UPDATE OF status ON sis_applications
                BEGIN SELECT RAISE(ABORT, 'fictional application refusal'); END");
        }
        try {
            $repair->run($id, true, 500);
            self::fail('Application routing committed after an injected write failure.');
        } catch (PDOException) {
            self::assertSame($damaged, $r->facts());
        } finally {
            if ($postgres) {
                $pdo->exec('DROP TRIGGER reject_fixture_application_route ON sis_applications');
                $pdo->exec('DROP FUNCTION reject_fixture_application_route()');
            } else {
                $pdo->exec('DROP TRIGGER reject_fixture_application_route');
            }
        }

        self::assertSame('applied', $repair->run($id, true, 500));
        self::assertSame('ready', $repair->run($id, true, 500));
        self::assertSame($before, $r->facts());
        foreach (['sis_admission_updates', 'sis_application_intake', 'sis_applications'] as $dependent) {
            $column = $dependent === 'sis_admission_updates' ? 'application_id' : 'id';
            $s->sql->execute('DELETE FROM ' . $s->sql->quote($dependent)
                . ' WHERE ' . $s->sql->quote($column) . ' = ?', [$id->value]);
        }
        $console = clone \Codefy\Framework\Helpers\app();
        $console->delegate(\Infrastructure\Projection\SqlApplicationRoutingRecovery::class, fn() => $repair);
        $tester = new \Symfony\Component\Console\Tester\CommandTester(
            new \Application\Console\Commands\ReconcileApplicationRoutingCommand($console),
        );
        $originalArguments = ['--original-pursuit' => $pursuit['id'], '--json' => true];
        $openingReceipt = $s->sql->one('sis_history_operations', $pursuit);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$pursuit['id']]);
        self::assertSame(1, $tester->execute($originalArguments + ['--apply' => true]));
        self::assertSame('not_verified', json_decode($tester->getDisplay(), true)['status']);
        self::assertSame([], $s->sql->rows($table, $where));
        $s->sql->insert('sis_history_operations', $openingReceipt);
        self::assertSame(3, $tester->execute($originalArguments));
        self::assertSame(['status' => 'needs_reconciliation'], json_decode($tester->getDisplay(), true));
        self::assertSame([], $s->sql->rows($table, $where));
        self::assertSame(0, $tester->execute($originalArguments + ['--apply' => true]));
        self::assertSame(['status' => 'applied'], json_decode($tester->getDisplay(), true));
        self::assertSame(0, $tester->execute($originalArguments));
        self::assertSame(['status' => 'ready'], json_decode($tester->getDisplay(), true));
        self::assertSame('matriculated', $s->sql->one($table, $where)['status']);
        unset($before['sis_admission_updates']);
        self::assertSame($corrected, $programs->commit($id, $correction['review_token']));
        self::assertSame($accepted, $decision->commit($id, $acceptance['review_token']));
        self::assertSame($enrolled, $matriculation->commit($id, $review['review_token']));
        self::assertSame($before, array_diff_key($r->facts(), ['sis_admission_updates' => true]));

        $identities = new \Infrastructure\Projection\SqlMatriculationIdentityRecovery(
            $s->sql,
            EventStoreFixture::history($s->connection->queryBuilder()),
            $s->admissions,
            $s->decisionLedger(),
            new \Infrastructure\Persistence\Repository\SqlAccessRepository($s->sql),
            $mode,
            $s->transactions,
            $s->dropCipher,
        );
        $studentId = new EntityId($enrolled['student_id']);
        $student = ['id' => $studentId->value];
        $studentRow = $s->sql->one('sis_students', $student);
        $pursuitRow = $s->sql->one('sis_student_programs', $pursuit);
        $catalogKey = ['assignment_id' => $pursuit['id']];
        $originalCatalog = $s->sql->one('sis_student_catalogs', $catalogKey);
        $s->sql->execute('DELETE FROM sis_student_catalog_changes WHERE assignment_id = ?', [$pursuit['id']]);
        $s->sql->execute('DELETE FROM sis_student_catalogs WHERE assignment_id = ?', [$pursuit['id']]);
        $s->sql->execute('DELETE FROM sis_student_programs WHERE id = ?', [$pursuit['id']]);
        self::assertSame('needs_reconciliation', $identities->run($id, false, 500));
        self::assertSame('applied', $identities->run($id, true, 500));
        self::assertSame($studentRow, $s->sql->one('sis_students', $student));
        $s->sql->execute('DELETE FROM sis_student_catalog_changes WHERE assignment_id = ?', [$pursuit['id']]);
        $s->sql->execute('DELETE FROM sis_student_catalogs WHERE assignment_id = ?', [$pursuit['id']]);
        $s->sql->execute('DELETE FROM sis_student_programs WHERE id = ?', [$pursuit['id']]);
        $s->sql->execute('DELETE FROM sis_students WHERE id = ?', [$student['id']]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$receipt['id']]);
        try {
            $identities->run($id, true, 500);
            self::fail('Student identity recovery accepted a missing original receipt.');
        } catch (HistoryVerificationFailedException) {
            self::assertSame([], $s->sql->rows('sis_students', $student));
        }
        $s->sql->insert('sis_history_operations', $receipt);
        self::assertSame('applied', $identities->run($id, true, 500));
        self::assertSame('ready', $identities->run($id, true, 500));
        self::assertSame($studentRow, $s->sql->one('sis_students', $student));
        self::assertSame($pursuitRow, $s->sql->one('sis_student_programs', $pursuit));
        self::assertSame($originalCatalog['catalog_id'], $s->sql->one('sis_student_catalogs', $catalogKey)['catalog_id']);
        self::assertSame($enrolled, $matriculation->commit($id, $review['review_token']));
        self::assertSame($before, array_diff_key($r->facts(), ['sis_admission_updates' => true]));

        foreach (['sis_student_catalog_changes', 'sis_student_catalogs'] as $dependent) {
            $s->sql->execute('DELETE FROM ' . $s->sql->quote($dependent) . ' WHERE assignment_id = ?', [$pursuit['id']]);
        }
        $s->sql->execute('DELETE FROM sis_student_programs WHERE id = ?', [$pursuit['id']]);
        $s->sql->execute('DELETE FROM sis_students WHERE id = ?', [$student['id']]);
        $s->sql->execute('DELETE FROM sis_application_intake WHERE id = ?', [$id->value]);
        $s->sql->execute('DELETE FROM sis_applications WHERE id = ?', [$id->value]);
        $studentActivity = $s->sql->one('sis_student_activity', $student);
        $openingActivity = $s->sql->one('sis_history_operations', ['id' => $studentActivity['last_decision_id']]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$openingActivity['id']]);
        try {
            $repair->runCoupled($id, true, 500, $identities);
            self::fail('Coupled recovery committed an application with a missing lifecycle receipt.');
        } catch (HistoryVerificationFailedException) {
            self::assertSame([], $s->sql->rows('sis_applications', $where));
            self::assertSame([], $s->sql->rows('sis_application_intake', $where));
            self::assertSame([], $s->sql->rows('sis_students', $student));
        }
        $s->sql->insert('sis_history_operations', $openingActivity);
        $console->delegate(\Infrastructure\Projection\SqlMatriculationIdentityRecovery::class, fn() => $identities);
        $coupled = $originalArguments + ['--coupled' => true];
        self::assertSame(3, $tester->execute($coupled));
        self::assertSame([], $s->sql->rows('sis_applications', $where));
        self::assertSame(0, $tester->execute($coupled + ['--apply' => true]));
        self::assertSame(['status' => 'applied'], json_decode($tester->getDisplay(), true));
        self::assertSame($studentRow, $s->sql->one('sis_students', $student));
        self::assertSame($pursuitRow, $s->sql->one('sis_student_programs', $pursuit));
        self::assertSame($enrolled, $matriculation->commit($id, $review['review_token']));
        self::assertSame(0, $tester->execute($coupled));
        self::assertSame(['status' => 'ready'], json_decode($tester->getDisplay(), true));

        $secondaryProgram = EntityId::generate();
        $s->sql->insert('sis_programs', [
            'id' => $secondaryProgram->value, 'code' => 'TEMP-PRIMARY', 'title' => 'Fictional alternative',
        ]);
        $secondary = $s->assignProgram($studentId, $secondaryProgram, $s->term);
        $primary = $s->primaryProgramService();
        $select = static function (EntityId $selection) use ($s, $primary, $studentId): array {
            $current = $s->admissions->student($studentId);
            $revision = hash('sha256', json_encode([
                $studentId->value, $current->personId->value, $current->programId->value,
                $current->entryTermId->value, $current->active,
            ], JSON_THROW_ON_ERROR));
            $review = $primary->review($studentId, $selection, $revision, 'Fictional primary designation.');
            return $primary->commit($studentId, $selection, $review['review_token']);
        };
        $select($secondary);
        $select(new EntityId($pursuit['id']));
        $primaryMarker = $s->sql->one('sis_primary_program_streams', $student);
        $s->sql->execute('DELETE FROM sis_student_catalog_changes WHERE assignment_id = ?', [$secondary->value]);
        $s->sql->execute('DELETE FROM sis_student_catalogs WHERE assignment_id = ?', [$secondary->value]);
        $s->sql->execute('DELETE FROM sis_student_programs WHERE id = ?', [$secondary->value]);

        $activity = $s->activityService();
        $activityRevision = hash('sha256', json_encode([
            $studentId->value, $person->id->value, $target->value, $term->value, true,
        ], JSON_THROW_ON_ERROR));
        $inactive = $activity->review(
            $studentId, false, $s->clock->now()->format('Y-m-d'), 'Fictional later activity decision.', $activityRevision,
        );
        $activity->commit($studentId, $inactive['review_token']);
        $s->sql->execute('DELETE FROM sis_student_catalog_changes WHERE assignment_id = ?', [$pursuit['id']]);
        $s->sql->execute('DELETE FROM sis_student_catalogs WHERE assignment_id = ?', [$pursuit['id']]);
        $s->sql->execute('DELETE FROM sis_student_programs WHERE id = ?', [$pursuit['id']]);
        $s->sql->execute('DELETE FROM sis_students WHERE id = ?', [$student['id']]);
        $s->sql->execute('DELETE FROM sis_primary_program_streams WHERE id = ?', [$student['id']]);
        $primaryReceipt = $s->sql->one('sis_history_operations', ['id' => $primaryMarker['last_decision_id']]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$primaryReceipt['id']]);
        try {
            $identities->run($id, true, 500);
            self::fail('Matriculation recovery accepted a missing primary designation receipt.');
        } catch (HistoryVerificationFailedException) {
            self::assertSame([], $s->sql->rows('sis_students', $student));
        }
        $s->sql->insert('sis_history_operations', $primaryReceipt);
        $marker = $s->sql->one('sis_student_activity', $student);
        $s->sql->execute('DELETE FROM sis_student_activity WHERE id = ?', [$student['id']]);
        $activityReceipt = $s->sql->one('sis_history_operations', ['id' => $marker['last_decision_id']]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$activityReceipt['id']]);
        try {
            $identities->run($id, true, 500);
            self::fail('Matriculation recovery accepted a missing later activity receipt.');
        } catch (HistoryVerificationFailedException) {
            self::assertSame([], $s->sql->rows('sis_students', $student));
        }
        $s->sql->insert('sis_history_operations', $activityReceipt);
        self::assertSame('applied', $identities->run($id, true, 500));
        self::assertSame('0', (string) $s->sql->one('sis_students', $student)['active']);
        self::assertSame($primaryMarker, $s->sql->one('sis_primary_program_streams', $student));
        self::assertSame($marker, $s->sql->one('sis_student_activity', $student));
        self::assertSame($enrolled, $matriculation->commit($id, $review['review_token']));

        $originalPursuit = new EntityId($pursuit['id']);
        require_once dirname(__DIR__) . '/Support/ProgramPublicationFixture.php';
        $publisher = new \ProgramPublicationFixture($s);
        $year = new EntityId($s->sql->one('sis_term_calendar', ['id' => $term->value])['academic_year_id']);
        $publicationReview = $publisher->service->review($target, $year, 'Fictional replacement cohort.');
        $catalogId = new EntityId($publisher->service->publish($target, $publicationReview['review_token'])['operation_id']);
        $catalogs = $s->studentCatalogs();
        $cohort = $catalogs->review(
            $studentId, $originalPursuit, $catalogId, $catalogs->view($studentId, $originalPursuit)['version'],
            'Fictional cohort change.',
        );
        $catalogs->commit(
            $studentId, $originalPursuit, $catalogId, new EntityId($cohort['operation_id']), $cohort['version'],
            'Fictional cohort change.', $cohort['review_token'],
        );
        $revisedBinding = $s->sql->one('sis_student_catalogs', $catalogKey);
        $assignmentService = $s->programAssignmentService();
        $current = $s->admissions->student($studentId);
        $change = $assignmentService->reviewChange($studentId, $secondaryProgram, $s->term, hash('sha256', json_encode([
            $studentId->value, $current->personId->value, $current->programId->value,
            $current->entryTermId->value, $current->active,
        ], JSON_THROW_ON_ERROR)), 'Fictional replacement of the original pursuit.');
        $closed = $assignmentService->changeProgram($studentId, $change['review_token']);
        $receivingKey = ['id' => $closed['assignment_id']];
        $receiving = $s->sql->one('sis_student_programs', $receivingKey);
        $closedRow = $s->sql->one('sis_student_programs', $pursuit);
        $closedMarker = $s->sql->one('sis_program_status_streams', $pursuit);
        $laterStudent = $s->sql->one('sis_students', $student);
        $s->sql->execute('DELETE FROM sis_student_catalog_changes WHERE assignment_id = ?', [$pursuit['id']]);
        $s->sql->execute('DELETE FROM sis_student_catalogs WHERE assignment_id = ?', [$pursuit['id']]);
        $s->sql->execute('DELETE FROM sis_program_status_streams WHERE id = ?', [$pursuit['id']]);
        $s->sql->execute('DELETE FROM sis_student_programs WHERE id = ?', [$pursuit['id']]);
        $closureReceipt = $s->sql->one('sis_history_operations', ['id' => $closedMarker['last_decision_id']]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$closureReceipt['id']]);
        try {
            $identities->run($id, true, 500);
            self::fail('Matriculation recovery accepted a missing pursuit closure receipt.');
        } catch (HistoryVerificationFailedException) {
            self::assertSame([], $s->sql->rows('sis_student_programs', $pursuit));
        }
        $s->sql->insert('sis_history_operations', $closureReceipt);
        $receivingReceipt = $s->sql->one('sis_history_operations', $receivingKey);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$receivingKey['id']]);
        try {
            $identities->run($id, true, 500);
            self::fail('Pursuit recovery accepted a missing receiving assignment receipt.');
        } catch (HistoryVerificationFailedException) {
            self::assertSame([], $s->sql->rows('sis_student_programs', $pursuit));
        }
        $s->sql->insert('sis_history_operations', $receivingReceipt);
        $publicationReceipt = $s->sql->one('sis_history_operations', ['id' => $catalogId->value]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$catalogId->value]);
        try {
            $identities->run($id, true, 500);
            self::fail('Pursuit recovery accepted a missing cohort publication receipt.');
        } catch (HistoryVerificationFailedException) {
            self::assertSame([], $s->sql->rows('sis_student_programs', $pursuit));
        }
        $s->sql->insert('sis_history_operations', $publicationReceipt);
        self::assertSame('applied', $identities->run($id, true, 500));
        $restoredBinding = $s->sql->one('sis_student_catalogs', $catalogKey);
        self::assertSame($catalogId->value, $restoredBinding['catalog_id']);
        self::assertSame($revisedBinding['version'], $restoredBinding['version']);
        self::assertSame($closedRow, $s->sql->one('sis_student_programs', $pursuit));
        self::assertSame($closedMarker, $s->sql->one('sis_program_status_streams', $pursuit));
        self::assertSame($laterStudent, $s->sql->one('sis_students', $student));
        self::assertSame($receiving, $s->sql->one('sis_student_programs', $receivingKey));
        self::assertSame($closed, $assignmentService->changeProgram($studentId, $change['review_token']));

        $receivingMarker = $s->sql->one('sis_program_status_streams', $receivingKey);
        $s->sql->execute('DELETE FROM sis_student_catalog_changes WHERE assignment_id = ?', [$receivingKey['id']]);
        $s->sql->execute('DELETE FROM sis_student_catalogs WHERE assignment_id = ?', [$receivingKey['id']]);
        $s->sql->execute('DELETE FROM sis_program_status_streams WHERE id = ?', [$receivingKey['id']]);
        $s->sql->execute('DELETE FROM sis_student_programs WHERE id = ?', [$receivingKey['id']]);
        self::assertSame('needs_reconciliation', $identities->run($id, false, 500));
        self::assertSame([], $s->sql->rows('sis_student_programs', $receivingKey));
        self::assertSame('applied', $identities->run($id, true, 500));
        self::assertSame('ready', $identities->run($id, true, 500));
        self::assertSame($closedRow, $s->sql->one('sis_student_programs', $pursuit));
        self::assertSame($receiving, $s->sql->one('sis_student_programs', $receivingKey));
        self::assertSame($receivingMarker, $s->sql->one('sis_program_status_streams', $receivingKey));
        self::assertSame($laterStudent, $s->sql->one('sis_students', $student));
        self::assertSame($closed, $assignmentService->changeProgram($studentId, $change['review_token']));


        $laterProgram = EntityId::generate();
        $s->sql->insert('sis_programs', [
            'id' => $laterProgram->value, 'code' => 'LATER-PRIMARY', 'title' => 'Fictional later program',
        ]);
        $receivingId = new EntityId($receivingKey['id']);
        $receivingReview = $publisher->service->review($secondaryProgram, $year, 'Fictional receiving cohort.');
        $receivingCatalog = new EntityId($publisher->service->publish(
            $secondaryProgram, $receivingReview['review_token'],
        )['operation_id']);
        $receivingCohort = $catalogs->review(
            $studentId, $receivingId, $receivingCatalog, $catalogs->view($studentId, $receivingId)['version'],
            'Fictional receiving cohort change.',
        );
        $catalogs->commit(
            $studentId, $receivingId, $receivingCatalog, new EntityId($receivingCohort['operation_id']),
            $receivingCohort['version'], 'Fictional receiving cohort change.', $receivingCohort['review_token'],
        );
        $receivingBinding = $s->sql->one('sis_student_catalogs', ['assignment_id' => $receivingId->value]);
        $current = $s->admissions->student($studentId);
        $laterChange = $assignmentService->reviewChange($studentId, $laterProgram, $s->term, hash('sha256', json_encode([
            $studentId->value, $current->personId->value, $current->programId->value,
            $current->entryTermId->value, $current->active,
        ], JSON_THROW_ON_ERROR)), 'Fictional second program replacement.');
        $acceptedClosure = $assignmentService->changeProgram($studentId, $laterChange['review_token']);
        $latestKey = ['id' => $acceptedClosure['assignment_id']];
        $latestRow = $s->sql->one('sis_student_programs', $latestKey);
        $closedReceiving = $s->sql->one('sis_student_programs', $receivingKey);
        $laterMarker = $s->sql->one('sis_program_status_streams', $receivingKey);
        $finalStudent = $s->sql->one('sis_students', $student);
        $s->sql->execute('DELETE FROM sis_student_catalog_changes WHERE assignment_id = ?', [$receivingId->value]);
        $s->sql->execute('DELETE FROM sis_student_catalogs WHERE assignment_id = ?', [$receivingId->value]);
        $s->sql->execute('DELETE FROM sis_program_status_streams WHERE id = ?', [$receivingId->value]);
        $s->sql->execute('DELETE FROM sis_student_programs WHERE id = ?', [$receivingId->value]);
        $s->sql->execute('DELETE FROM sis_student_catalog_changes WHERE assignment_id = ?', [$latestKey['id']]);
        $s->sql->execute('DELETE FROM sis_student_catalogs WHERE assignment_id = ?', [$latestKey['id']]);
        $s->sql->execute('DELETE FROM sis_student_programs WHERE id = ?', [$latestKey['id']]);
        $laterReceipt = $s->sql->one('sis_history_operations', ['id' => $laterMarker['last_decision_id']]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$laterReceipt['id']]);
        try {
            $identities->run($id, true, 500);
            self::fail('Receiving-pursuit recovery accepted a missing later closure receipt.');
        } catch (HistoryVerificationFailedException) {
            self::assertSame([], $s->sql->rows('sis_student_programs', $receivingKey));
        }
        $s->sql->insert('sis_history_operations', $laterReceipt);
        self::assertSame('applied', $identities->run($id, true, 500));
        self::assertSame($closedReceiving, $s->sql->one('sis_student_programs', $receivingKey));
        $restoredReceivingBinding = $s->sql->one('sis_student_catalogs', ['assignment_id' => $receivingId->value]);
        self::assertSame($receivingCatalog->value, $restoredReceivingBinding['catalog_id']);
        self::assertSame($receivingBinding['version'], $restoredReceivingBinding['version']);
        self::assertSame($laterMarker, $s->sql->one('sis_program_status_streams', $receivingKey));
        self::assertSame($finalStudent, $s->sql->one('sis_students', $student));
        self::assertSame($latestRow, $s->sql->one('sis_student_programs', $latestKey));
        self::assertSame($acceptedClosure, $assignmentService->changeProgram($studentId, $laterChange['review_token']));

        $latestPrimary = $s->sql->one('sis_primary_program_streams', $student);
        foreach ([$pursuit, $receivingKey, $latestKey] as $missing) {
            $s->sql->execute('DELETE FROM sis_student_catalog_changes WHERE assignment_id = ?', [$missing['id']]);
            $s->sql->execute('DELETE FROM sis_student_catalogs WHERE assignment_id = ?', [$missing['id']]);
            $s->sql->execute('DELETE FROM sis_student_programs WHERE id = ?', [$missing['id']]);
        }
        $s->sql->execute('DELETE FROM sis_primary_program_streams WHERE id = ?', [$student['id']]);
        $s->sql->execute('DELETE FROM sis_students WHERE id = ?', [$student['id']]);
        $primaryReceipt = $s->sql->one('sis_history_operations', ['id' => $latestPrimary['last_decision_id']]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$primaryReceipt['id']]);
        try {
            $identities->run($id, true, 500);
            self::fail('Student recovery accepted a missing replacement designation receipt.');
        } catch (HistoryVerificationFailedException) {
            self::assertSame([], $s->sql->rows('sis_students', $student));
            self::assertSame([], $s->sql->rows('sis_student_programs', $latestKey));
        }
        $s->sql->insert('sis_history_operations', $primaryReceipt);
        self::assertSame('needs_reconciliation', $identities->run($id, false, 500));
        self::assertSame('applied', $identities->run($id, true, 500));
        self::assertSame($finalStudent, $s->sql->one('sis_students', $student));
        self::assertSame($latestPrimary, $s->sql->one('sis_primary_program_streams', $student));
        self::assertSame($latestRow, $s->sql->one('sis_student_programs', $latestKey));
        self::assertSame($closedReceiving, $s->sql->one('sis_student_programs', $receivingKey));
        self::assertSame($closedRow, $s->sql->one('sis_student_programs', $pursuit));
        self::assertSame($acceptedClosure, $assignmentService->changeProgram($studentId, $laterChange['review_token']));

        $independentProgram = EntityId::generate();
        $s->sql->insert('sis_programs', [
            'id' => $independentProgram->value, 'code' => 'INDEPENDENT', 'title' => 'Fictional separate program',
        ]);
        $independent = $s->assignProgram($studentId, $independentProgram, $s->term);
        $select($independent);
        $independentKey = ['id' => $independent->value];
        $independentRow = $s->sql->one('sis_student_programs', $independentKey);
        $independentPrimary = $s->sql->one('sis_primary_program_streams', $student);
        $independentStudent = $s->sql->one('sis_students', $student);
        foreach ([$pursuit, $receivingKey, $latestKey, $independentKey] as $missing) {
            $s->sql->execute('DELETE FROM sis_student_catalog_changes WHERE assignment_id = ?', [$missing['id']]);
            $s->sql->execute('DELETE FROM sis_student_catalogs WHERE assignment_id = ?', [$missing['id']]);
            $s->sql->execute('DELETE FROM sis_student_programs WHERE id = ?', [$missing['id']]);
        }
        $s->sql->execute('DELETE FROM sis_primary_program_streams WHERE id = ?', [$student['id']]);
        $s->sql->execute('DELETE FROM sis_students WHERE id = ?', [$student['id']]);
        $assignmentReceipt = $s->sql->one('sis_history_operations', $independentKey);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$independent->value]);
        try {
            $identities->run($id, true, 500);
            self::fail('Recovery accepted a separate primary pursuit with a missing assignment receipt.');
        } catch (HistoryVerificationFailedException) {
            self::assertSame([], $s->sql->rows('sis_students', $student));
        }
        $s->sql->insert('sis_history_operations', $assignmentReceipt);
        self::assertSame('applied', $identities->run($id, true, 500));
        self::assertSame($independentStudent, $s->sql->one('sis_students', $student));
        self::assertSame($independentPrimary, $s->sql->one('sis_primary_program_streams', $student));
        self::assertSame($independentRow, $s->sql->one('sis_student_programs', $independentKey));
        self::assertSame($independent->value, $s->primaryProgramLedger()->current(
            $s->admissions->student($studentId),
        )['assignment_id']);

        $electiveProgram = EntityId::generate();
        $s->sql->insert('sis_programs', [
            'id' => $electiveProgram->value, 'code' => 'NONPRIMARY', 'title' => 'Fictional nonprimary program',
        ]);
        $nonprimary = $s->assignProgram($studentId, $electiveProgram, $s->term);
        $nonprimaryKey = ['id' => $nonprimary->value];
        $electivePublication = $publisher->service->review($electiveProgram, $year, 'Fictional elective cohort.');
        $electiveCatalog = new EntityId($publisher->service->publish(
            $electiveProgram,
            $electivePublication['review_token'],
        )['operation_id']);
        $electiveCohort = $catalogs->review(
            $studentId,
            $nonprimary,
            $electiveCatalog,
            $catalogs->view($studentId, $nonprimary)['version'],
            'Fictional elective cohort selection.',
        );
        $catalogs->commit(
            $studentId,
            $nonprimary,
            $electiveCatalog,
            new EntityId($electiveCohort['operation_id']),
            $electiveCohort['version'],
            'Fictional elective cohort selection.',
            $electiveCohort['review_token'],
        );
        $status = $s->programStatusService();
        $reviewClosure = $status->review($studentId, $nonprimary, false, hash('sha256', json_encode([
            $nonprimary->value, $studentId->value, $electiveProgram->value, $s->term->value, 'active',
        ], JSON_THROW_ON_ERROR)), 'Fictional nonprimary closure.');
        $accepted = $status->commit($studentId, $nonprimary, $reviewClosure['review_token']);
        $expectedPursuit = $s->sql->one('sis_student_programs', $nonprimaryKey);
        $expectedMarker = $s->sql->one('sis_program_status_streams', $nonprimaryKey);
        $s->sql->execute('DELETE FROM sis_student_catalog_changes WHERE assignment_id = ?', [$nonprimary->value]);
        $s->sql->execute('DELETE FROM sis_student_catalogs WHERE assignment_id = ?', [$nonprimary->value]);
        $s->sql->execute('DELETE FROM sis_program_status_streams WHERE id = ?', [$nonprimary->value]);
        $s->sql->execute('DELETE FROM sis_student_programs WHERE id = ?', [$nonprimary->value]);
        self::assertSame('ready', $identities->run($id, false, 500));
        self::assertSame('needs_reconciliation', $identities->run($id, false, 500, $nonprimary));
        self::assertSame([], $s->sql->rows('sis_student_programs', $nonprimaryKey));
        self::assertSame('applied', $identities->run($id, true, 500, $nonprimary));
        self::assertSame('ready', $identities->run($id, true, 500, $nonprimary));
        self::assertSame($expectedPursuit, $s->sql->one('sis_student_programs', $nonprimaryKey));
        self::assertSame($expectedMarker, $s->sql->one('sis_program_status_streams', $nonprimaryKey));
        self::assertSame($independentPrimary, $s->sql->one('sis_primary_program_streams', $student));
        self::assertSame($accepted, $status->commit($studentId, $nonprimary, $reviewClosure['review_token']));


        $additionalProgram = EntityId::generate();
        $s->sql->insert('sis_programs', [
            'id' => $additionalProgram->value, 'code' => 'ADDITIONAL', 'title' => 'Fictional additional program',
        ]);
        $additional = $s->assignProgram($studentId, $additionalProgram, $s->term);
        $additionalKey = ['id' => $additional->value];
        $additionalRow = $s->sql->one('sis_student_programs', $additionalKey);
        foreach ([$nonprimary, $additional] as $missing) {
            $s->sql->execute('DELETE FROM sis_student_catalog_changes WHERE assignment_id = ?', [$missing->value]);
            $s->sql->execute('DELETE FROM sis_student_catalogs WHERE assignment_id = ?', [$missing->value]);
            $s->sql->execute('DELETE FROM sis_student_programs WHERE id = ?', [$missing->value]);
        }
        $otherReceipt = $s->sql->one('sis_history_operations', $additionalKey);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$additional->value]);
        try {
            $identities->run($id, true, 500, $nonprimary, $additional);
            self::fail('Batch pursuit recovery accepted a missing receipt.');
        } catch (HistoryVerificationFailedException) {
            self::assertSame([], $s->sql->rows('sis_student_programs', $nonprimaryKey));
            self::assertSame([], $s->sql->rows('sis_student_programs', $additionalKey));
        }
        $s->sql->insert('sis_history_operations', $otherReceipt);
        self::assertSame('needs_reconciliation', $identities->run($id, false, 500, $nonprimary, $additional));
        self::assertSame('applied', $identities->run($id, true, 500, $nonprimary, $additional));
        self::assertSame('ready', $identities->run($id, true, 500, $nonprimary, $additional));
        self::assertSame($expectedPursuit, $s->sql->one('sis_student_programs', $nonprimaryKey));
        self::assertSame($additionalRow, $s->sql->one('sis_student_programs', $additionalKey));
        self::assertSame($independentPrimary, $s->sql->one('sis_primary_program_streams', $student));

        $receivingCatalogKey = ['assignment_id' => $receivingId->value];
        $electiveCatalogKey = ['assignment_id' => $nonprimary->value];
        $originalBeforeDamage = $s->sql->one('sis_student_catalogs', $catalogKey);
        $receivingBeforeDamage = $s->sql->one('sis_student_catalogs', $receivingCatalogKey);
        $electiveBeforeDamage = $s->sql->one('sis_student_catalogs', $electiveCatalogKey);
        $s->sql->execute('DELETE FROM sis_student_catalogs WHERE assignment_id = ?', [$pursuit['id']]);
        $s->sql->execute('DELETE FROM sis_student_catalogs WHERE assignment_id = ?', [$nonprimary->value]);
        $s->sql->update('sis_student_catalogs', [
            'catalog_id' => $catalogId->value,
            'version' => 0,
        ], $receivingCatalogKey);
        $damagedBinding = $s->sql->one('sis_student_catalogs', $receivingCatalogKey);
        $originalChangeKey = ['id' => $cohort['operation_id']];
        $receivingChangeKey = ['id' => $receivingCohort['operation_id']];
        $electiveChangeKey = ['id' => $electiveCohort['operation_id']];
        $expectedChanges = [];
        foreach ([$originalChangeKey, $receivingChangeKey, $electiveChangeKey] as $key) {
            $expectedChanges[] = $s->sql->one('sis_student_catalog_changes', $key);
        }
        $s->sql->execute('DELETE FROM sis_student_catalog_changes WHERE id = ?', [$originalChangeKey['id']]);
        $s->sql->execute('DELETE FROM sis_student_catalog_changes WHERE id = ?', [$electiveChangeKey['id']]);
        $s->sql->update('sis_student_catalog_changes', ['encrypted_note' => 'damaged'], $receivingChangeKey);
        $damagedChange = $s->sql->one('sis_student_catalog_changes', $receivingChangeKey);
        $publicationReceipt = $s->sql->one('sis_history_operations', ['id' => $electiveCatalog->value]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$electiveCatalog->value]);
        try {
            $identities->run($id, true, 500, $nonprimary);
            self::fail('Coupled cohort recovery accepted a missing publication receipt.');
        } catch (HistoryVerificationFailedException) {
            self::assertSame([], $s->sql->rows('sis_student_catalogs', $catalogKey));
            self::assertSame([], $s->sql->rows('sis_student_catalogs', $electiveCatalogKey));
            self::assertSame($damagedBinding, $s->sql->one('sis_student_catalogs', $receivingCatalogKey));
            self::assertSame([], $s->sql->rows('sis_student_catalog_changes', $originalChangeKey));
            self::assertSame($damagedChange, $s->sql->one('sis_student_catalog_changes', $receivingChangeKey));
        }
        $s->sql->insert('sis_history_operations', $publicationReceipt);

        $s->sql->update('sis_student_programs', [
            'status' => 'active',
            'entry_term_id' => $term->value,
        ], $receivingKey);
        $s->sql->update('sis_student_programs', [
            'status' => 'active',
            'entry_term_id' => $term->value,
        ], $nonprimaryKey);
        $s->sql->update('sis_program_status_streams', ['stream_version' => 1], $receivingKey);
        $s->sql->execute('DELETE FROM sis_program_status_streams WHERE id = ?', [$nonprimary->value]);
        $damagedReceiving = $s->sql->one('sis_student_programs', $receivingKey);
        $damagedIndependent = $s->sql->one('sis_student_programs', $nonprimaryKey);
        $damagedReceivingMarker = $s->sql->one('sis_program_status_streams', $receivingKey);
        $closureReceipt = $s->sql->one('sis_history_operations', ['id' => $expectedMarker['last_decision_id']]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$closureReceipt['id']]);
        try {
            $identities->run($id, true, 500, $nonprimary);
            self::fail('Related pursuit recovery accepted a missing independent closure receipt.');
        } catch (HistoryVerificationFailedException) {
            self::assertSame($damagedReceiving, $s->sql->one('sis_student_programs', $receivingKey));
            self::assertSame($damagedIndependent, $s->sql->one('sis_student_programs', $nonprimaryKey));
            self::assertSame($damagedReceivingMarker, $s->sql->one('sis_program_status_streams', $receivingKey));
            self::assertSame([], $s->sql->rows('sis_program_status_streams', $nonprimaryKey));
        }
        $s->sql->insert('sis_history_operations', $closureReceipt);
        self::assertNotSame($closedReceiving['entry_term_id'], $damagedReceiving['entry_term_id']);
        self::assertNotSame($expectedPursuit['entry_term_id'], $damagedIndependent['entry_term_id']);
        $competingRelated = EntityId::generate();
        $s->sql->insert('sis_student_programs', ['id' => $competingRelated->value] + $expectedPursuit);
        try {
            $identities->run($id, true, 500, $nonprimary);
            self::fail('Related pursuit recovery accepted a competing pursuit at the recorded term.');
        } catch (CorruptHistoryException) {
            self::assertSame($damagedReceiving, $s->sql->one('sis_student_programs', $receivingKey));
            self::assertSame($damagedIndependent, $s->sql->one('sis_student_programs', $nonprimaryKey));
        }
        $s->sql->execute('DELETE FROM sis_student_programs WHERE id = ?', [$competingRelated->value]);
        self::assertSame('needs_reconciliation', $identities->run($id, false, 500, $nonprimary));
        self::assertSame($damagedReceiving, $s->sql->one('sis_student_programs', $receivingKey));
        self::assertSame($damagedIndependent, $s->sql->one('sis_student_programs', $nonprimaryKey));
        self::assertSame('applied', $identities->run($id, true, 500, $nonprimary));
        self::assertSame('ready', $identities->run($id, true, 500, $nonprimary));
        self::assertSame($closedReceiving, $s->sql->one('sis_student_programs', $receivingKey));
        self::assertSame($expectedPursuit, $s->sql->one('sis_student_programs', $nonprimaryKey));
        self::assertSame($laterMarker, $s->sql->one('sis_program_status_streams', $receivingKey));
        self::assertSame($expectedMarker, $s->sql->one('sis_program_status_streams', $nonprimaryKey));
        self::assertSame($independentStudent, $s->sql->one('sis_students', $student));
        self::assertSame($accepted, $status->commit($studentId, $nonprimary, $reviewClosure['review_token']));

        self::assertSame($receivingBeforeDamage, $s->sql->one('sis_student_catalogs', $receivingCatalogKey));
        foreach ([[$catalogKey, $originalBeforeDamage], [$electiveCatalogKey, $electiveBeforeDamage]] as [$key, $old]) {
            $restored = $s->sql->one('sis_student_catalogs', $key);
            self::assertSame($old['catalog_id'], $restored['catalog_id']);
            self::assertSame($old['version'], $restored['version']);
        }

        foreach ($expectedChanges as $expected) {
            $actual = $s->sql->one('sis_student_catalog_changes', ['id' => $expected['id']]);
            $expected['encrypted_note'] = $s->dropCipher->open($expected['encrypted_note']);
            $actual['encrypted_note'] = $s->dropCipher->open($actual['encrypted_note']);
            self::assertSame($expected, $actual);
        }
        $retriedCohort = $catalogs->commit(
            $studentId,
            $nonprimary,
            $electiveCatalog,
            new EntityId($electiveCohort['operation_id']),
            $electiveCohort['version'],
            'Fictional elective cohort selection.',
            $electiveCohort['review_token'],
        );
        self::assertSame($electiveCatalog->value, $retriedCohort['catalog']['catalog_id']);

        $activityMarker = $s->sql->one('sis_student_activity', $student);
        $originalMarker = $s->sql->one('sis_program_status_streams', $pursuit);
        $s->sql->execute('DELETE FROM sis_student_activity WHERE id = ?', [$student['id']]);
        $s->sql->execute('DELETE FROM sis_primary_program_streams WHERE id = ?', [$student['id']]);
        $s->sql->update('sis_program_status_streams', ['stream_version' => 1], $pursuit);
        $damagedMarker = $s->sql->one('sis_program_status_streams', $pursuit);
        self::assertNotSame($independentStudent['entry_term_id'], $s->term->value);
        $s->sql->update('sis_students', [
            'active' => 1 - (int) $independentStudent['active'],
            'primary_program_id' => $target->value,
            'entry_term_id' => $s->term->value,
        ], $student);
        $s->sql->update('sis_student_programs', [
            'status' => 'active',
            'entry_term_id' => $s->term->value,
        ], $pursuit);
        $damagedStudent = $s->sql->one('sis_students', $student);
        $damagedPursuit = $s->sql->one('sis_student_programs', $pursuit);
        $markerReceipt = $s->sql->one('sis_history_operations', ['id' => $activityMarker['last_decision_id']]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$markerReceipt['id']]);
        try {
            $identities->run($id, true, 500);
            self::fail('Lifecycle recovery accepted a missing activity receipt.');
        } catch (HistoryVerificationFailedException) {
            self::assertSame([], $s->sql->rows('sis_student_activity', $student));
            self::assertSame([], $s->sql->rows('sis_primary_program_streams', $student));
            self::assertSame($damagedMarker, $s->sql->one('sis_program_status_streams', $pursuit));
            self::assertSame($damagedStudent, $s->sql->one('sis_students', $student));
            self::assertSame($damagedPursuit, $s->sql->one('sis_student_programs', $pursuit));
        }
        $s->sql->insert('sis_history_operations', $markerReceipt);
        $competingPursuit = EntityId::generate();
        $s->sql->insert('sis_student_programs', ['id' => $competingPursuit->value] + $closedRow);
        try {
            $identities->run($id, true, 500);
            self::fail('Entry term recovery accepted a competing pursuit at the recorded term.');
        } catch (CorruptHistoryException) {
            self::assertSame($damagedStudent, $s->sql->one('sis_students', $student));
            self::assertSame($damagedPursuit, $s->sql->one('sis_student_programs', $pursuit));
        }
        $s->sql->execute('DELETE FROM sis_student_programs WHERE id = ?', [$competingPursuit->value]);
        self::assertSame('needs_reconciliation', $identities->run($id, false, 500));
        self::assertSame($damagedStudent, $s->sql->one('sis_students', $student));
        self::assertSame($damagedPursuit, $s->sql->one('sis_student_programs', $pursuit));
        self::assertSame('applied', $identities->run($id, true, 500));
        self::assertSame('ready', $identities->run($id, true, 500));
        self::assertSame($activityMarker, $s->sql->one('sis_student_activity', $student));
        self::assertSame($independentPrimary, $s->sql->one('sis_primary_program_streams', $student));
        self::assertSame($originalMarker, $s->sql->one('sis_program_status_streams', $pursuit));
        self::assertSame($independentStudent, $s->sql->one('sis_students', $student));
        self::assertSame($closedRow, $s->sql->one('sis_student_programs', $pursuit));
        self::assertSame($independentRow, $s->sql->one('sis_student_programs', $independentKey));
        self::assertSame($enrolled, $matriculation->commit($id, $review['review_token']));

        foreach ([$nonprimary, $additional] as $missing) {
            foreach (['sis_student_catalog_changes', 'sis_student_catalogs'] as $dependent) {
                $s->sql->execute(
                    'DELETE FROM ' . $s->sql->quote($dependent) . ' WHERE assignment_id = ?',
                    [$missing->value],
                );
            }
            $s->sql->execute('DELETE FROM sis_student_programs WHERE id = ?', [$missing->value]);
        }
        $s->sql->execute('DELETE FROM sis_application_intake WHERE id = ?', [$id->value]);
        $s->sql->execute('DELETE FROM sis_applications WHERE id = ?', [$id->value]);
        $args = $coupled + ['--independent-pursuit' => $nonprimary->value . ',' . $additional->value];
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$additional->value]);
        self::assertSame(1, $tester->execute($args + ['--apply' => true]));
        self::assertSame('not_verified', json_decode($tester->getDisplay(), true)['status']);
        self::assertSame([], $s->sql->rows('sis_applications', $where));
        self::assertSame([], $s->sql->rows('sis_student_programs', $nonprimaryKey));
        $s->sql->insert('sis_history_operations', $otherReceipt);
        self::assertSame(3, $tester->execute($args));
        self::assertSame([], $s->sql->rows('sis_applications', $where));
        self::assertSame(0, $tester->execute($args + ['--apply' => true]));
        self::assertSame(['status' => 'applied'], json_decode($tester->getDisplay(), true));
        self::assertSame($expectedPursuit, $s->sql->one('sis_student_programs', $nonprimaryKey));
        self::assertSame($additionalRow, $s->sql->one('sis_student_programs', $additionalKey));
        self::assertSame($independentPrimary, $s->sql->one('sis_primary_program_streams', $student));
        self::assertSame($accepted, $status->commit($studentId, $nonprimary, $reviewClosure['review_token']));
        self::assertSame(0, $tester->execute($args));
        self::assertSame(['status' => 'ready'], json_decode($tester->getDisplay(), true));
    }

    public function testIntakeViewRepairPreservesOriginalSubmissionAcrossLaterAdmissionsDecisions(): void
    {
        $r = $this->fixture;
        $s = $r->sis;
        [$application, $target, $person, $term] = $this->application();
        $legacy = $s->legacyApplication($person->id, $s->program, $term);
        $programs = new AcademicRecoveryServices($s)->programs();
        $programReview = $programs->review($application, $target, 'Fictional target correction before repair.');
        $corrected = $programs->commit($application, $programReview['review_token']);
        $key = ['id' => $application->value];
        $original = $s->sql->one('sis_application_intake', $key);
        $before = $r->facts();

        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $repair = new SqlApplicationIntakeRecovery(
            $s->sql,
            EventStoreFixture::history($s->connection->queryBuilder()),
            $s->admissions,
            $s->decisionLedger(),
            $mode,
            $s->transactions,
        );
        self::assertSame('maintenance_required', $repair->run($application, true, 500));
        self::assertSame('ready', $repair->run($application, false, 500));
        $s->sql->update('sis_application_intake', ['channel' => 'Fictional'], $key);
        $damaged = $r->facts();
        $pdo = $s->connection->pdo;
        $postgres = $s->sql->driver() === 'pgsql';
        $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
            'pgsql' => 'SET default_transaction_read_only = on',
            'mysql' => 'SET SESSION TRANSACTION READ ONLY',
            default => 'PRAGMA query_only = ON',
        });
        try {
            self::assertSame('needs_reconciliation', $repair->run($application, false, 500));
        } finally {
            $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
                'pgsql' => 'SET default_transaction_read_only = off',
                'mysql' => 'SET SESSION TRANSACTION READ WRITE',
                default => 'PRAGMA query_only = OFF',
            });
        }
        self::assertSame($damaged, $r->facts());

        $window = MaintenanceState::down(300, $s->clock->now());
        self::assertSame('unrecorded', $repair->run($legacy->id, true, 500));
        self::assertSame($damaged, $r->facts());
        $s->sql->update('sis_application_intake', ['source_event_id' => EntityId::generate()->value], $key);
        $s->sql->insert('sis_application_intake', array_replace($original, ['id' => $legacy->id->value]));
        $conflict = $r->facts();
        try {
            $repair->run($application, true, 500);
            self::fail('Intake repair took a source reference claimed by another application.');
        } catch (CorruptHistoryException) {
            self::assertSame($conflict, $r->facts());
        }
        $s->sql->execute('DELETE FROM sis_application_intake WHERE id = ?', [$legacy->id->value]);
        $s->sql->update('sis_application_intake', ['source_event_id' => $original['source_event_id']], $key);

        $source = $s->sql->one('sis_history_events', ['id' => $original['source_event_id']]);
        $anchor = $s->sql->one('sis_history_streams', ['id' => $source['stream_id']]);
        $s->sql->update('sis_history_streams', ['sealed_anchor' => 'Fictional damaged source'], [
            'id' => $anchor['id'],
        ]);
        $broken = $r->facts();
        try {
            $repair->run($application, true, 500);
            self::fail('Intake repair accepted a damaged decision stream.');
        } catch (CorruptHistoryException) {
            self::assertSame($broken, $r->facts());
        }
        $s->sql->update('sis_history_streams', ['sealed_anchor' => $anchor['sealed_anchor']], ['id' => $anchor['id']]);

        $first = EventStoreFixture::history($s->connection->queryBuilder())->page(
            new \Domain\Shared\EventSourcing\StreamReference(
                new \Domain\Admissions\ValueObject\AdmissionDecisionId($application->value),
                'admission_decision',
            ),
            limit: 1,
        )->events[0];
        $saved = $s->sql->one('sis_history_operations', ['id' => $first->operation->value]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$saved['id']]);
        $missing = $r->facts();
        try {
            $repair->run($application, true, 500);
            self::fail('Intake repair accepted a missing original submission receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame($missing, $r->facts());
        }
        $s->sql->insert('sis_history_operations', $saved);

        if ($postgres) {
            $pdo->exec("CREATE FUNCTION reject_fixture_intake() RETURNS trigger LANGUAGE plpgsql AS
                'BEGIN RAISE EXCEPTION ''fictional intake refusal''; END'");
            $pdo->exec('CREATE TRIGGER reject_fixture_intake AFTER UPDATE ON sis_application_intake
                FOR EACH ROW EXECUTE FUNCTION reject_fixture_intake()');
        } elseif ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $pdo->exec("CREATE TRIGGER reject_fixture_intake AFTER UPDATE ON sis_application_intake
                FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fictional intake refusal'");
        } else {
            $pdo->exec("CREATE TRIGGER reject_fixture_intake AFTER UPDATE ON sis_application_intake
                BEGIN SELECT RAISE(ABORT, 'fictional intake refusal'); END");
        }
        try {
            try {
                $repair->run($application, true, 500);
                self::fail('Intake repair committed after a failed replacement.');
            } catch (PDOException) {
                self::assertSame($damaged, $r->facts());
            }
        } finally {
            if ($postgres) {
                $pdo->exec('DROP TRIGGER reject_fixture_intake ON sis_application_intake');
                $pdo->exec('DROP FUNCTION reject_fixture_intake()');
            } else {
                $pdo->exec('DROP TRIGGER reject_fixture_intake');
            }
        }
        self::assertSame('applied', $repair->run($application, true, 500));
        self::assertSame($before, $r->facts());
        self::assertSame('ready', $repair->run($application, true, 500));

        $decisions = $s->decisionService();
        $acceptance = $decisions->review($application, true, 'Fictional later acceptance.');
        $accepted = $decisions->commit($application, $acceptance['review_token']);
        $matriculation = $s->matriculationService();
        $enrollment = $matriculation->review($application, 'Fictional later matriculation.');
        $matriculated = $matriculation->commit($application, $enrollment['review_token']);
        $later = $r->facts();
        $s->sql->execute('DELETE FROM sis_application_intake WHERE id = ?', [$application->value]);
        self::assertSame('applied', $repair->run($application, true, 500));
        self::assertSame($original, $s->sql->one('sis_application_intake', $key));
        self::assertSame($later, $r->facts());
        self::assertSame($corrected, $programs->commit($application, $programReview['review_token']));
        self::assertSame($accepted, $decisions->commit($application, $acceptance['review_token']));
        self::assertSame($matriculated, $matriculation->commit($application, $enrollment['review_token']));
        self::assertSame(
            $application->value,
            $s->submissionService()->apply($application, $person->id, $s->program, $term)->id->value,
        );
        self::assertSame($later, $r->facts());
    }

    public function testStudentActivityRepairPreservesLaterStatusAndOriginalDecision(): void
    {
        $r = $this->fixture;
        $s = $r->sis;
        $student = $s->student()->id;
        $untracked = $s->student()->id;
        $activity = $s->activityService();
        $review = static function (bool $active) use ($s, $student, $activity): array {
            $current = $s->admissions->student($student);
            $revision = hash('sha256', json_encode([
                $student->value, $current->personId->value, $current->programId->value,
                $current->entryTermId->value, $current->active,
            ], JSON_THROW_ON_ERROR));
            return $activity->review(
                $student,
                $active,
                $s->clock->now()->format('Y-m-d'),
                'Fictional recorded activity decision.',
                $revision,
            );
        };
        $first = $review(false);
        $firstReceipt = $activity->commit($student, $first['review_token']);
        $s->clock->time = $s->clock->now()->modify('+1 day');
        $later = $review(true);
        $laterReceipt = $activity->commit($student, $later['review_token']);
        $before = $r->facts();

        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $repair = new SqlStudentActivityRecovery(
            $s->sql,
            EventStoreFixture::history($s->connection->queryBuilder()),
            new SqlStudentRecordRepository($s->sql),
            $mode,
            $s->transactions,
        );
        self::assertSame('maintenance_required', $repair->run($student, true, 500));
        self::assertSame('ready', $repair->run($student, false, 500));
        $s->sql->update('sis_students', ['active' => 0], ['id' => $student->value]);
        $s->sql->execute('DELETE FROM sis_student_activity WHERE id = ?', [$student->value]);
        $damaged = $r->facts();
        $pdo = $s->connection->pdo;
        $postgres = $s->sql->driver() === 'pgsql';
        $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
            'pgsql' => 'SET default_transaction_read_only = on',
            'mysql' => 'SET SESSION TRANSACTION READ ONLY',
            default => 'PRAGMA query_only = ON',
        });
        try {
            self::assertSame('needs_reconciliation', $repair->run($student, false, 500));
        } finally {
            $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
                'pgsql' => 'SET default_transaction_read_only = off',
                'mysql' => 'SET SESSION TRANSACTION READ WRITE',
                default => 'PRAGMA query_only = OFF',
            });
        }
        self::assertSame($damaged, $r->facts());

        $window = MaintenanceState::down(300, $s->clock->now());
        self::assertSame('unrecorded', $repair->run($untracked, true, 500));
        $anchor = $s->sql->one('sis_history_streams', [
            'stream_type' => 'student_activity', 'aggregate_id' => $student->value,
        ]);
        $receipt = $s->sql->rows('sis_history_operations', ['stream_id' => $anchor['id']], 1)[0];
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$receipt['id']]);
        $missing = $r->facts();
        try {
            $repair->run($student, true, 500);
            self::fail('Activity repair accepted a missing original receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame($missing, $r->facts());
        }
        $s->sql->insert('sis_history_operations', $receipt);

        if ($postgres) {
            $pdo->exec("CREATE FUNCTION reject_fixture_activity() RETURNS trigger LANGUAGE plpgsql AS
                'BEGIN RAISE EXCEPTION ''fictional activity refusal''; END'");
            $pdo->exec('CREATE TRIGGER reject_fixture_activity BEFORE UPDATE OF active ON sis_students
                FOR EACH ROW EXECUTE FUNCTION reject_fixture_activity()');
        } elseif ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $pdo->exec("CREATE TRIGGER reject_fixture_activity BEFORE UPDATE ON sis_students
                FOR EACH ROW BEGIN IF NOT (NEW.active <=> OLD.active) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fictional activity refusal';
                END IF; END");
        } else {
            $pdo->exec("CREATE TRIGGER reject_fixture_activity BEFORE UPDATE OF active ON sis_students
                BEGIN SELECT RAISE(ABORT, 'fictional activity refusal'); END");
        }
        try {
            try {
                $repair->run($student, true, 500);
                self::fail('Activity repair committed after a failed flag update.');
            } catch (PDOException) {
                self::assertSame($damaged, $r->facts());
            }
        } finally {
            if ($postgres) {
                $pdo->exec('DROP TRIGGER reject_fixture_activity ON sis_students');
                $pdo->exec('DROP FUNCTION reject_fixture_activity()');
            } else {
                $pdo->exec('DROP TRIGGER reject_fixture_activity');
            }
        }
        self::assertSame('applied', $repair->run($student, true, 500));
        self::assertSame($before, $r->facts());
        self::assertSame('ready', $repair->run($student, true, 500));
        self::assertSame($firstReceipt, $activity->commit($student, $first['review_token']));
        self::assertSame($laterReceipt, $activity->commit($student, $later['review_token']));
        self::assertTrue($s->admissions->student($student)->active);
        self::assertSame($before, $r->facts());

        $s->clock->time = $s->clock->now()->modify('+1 day');
        $activity->commit($student, $review(false)['review_token']);
        self::assertFalse($s->admissions->student($student)->active);
        self::assertSame('ready', $repair->run($student, false, 500));
    }

    public function testRestrictionViewRepairRetainsOfficeAndNotesWithoutReissuingDecisions(): void
    {
        $r = $this->fixture;
        $s = $r->sis;
        $person = $s->student()->personId;
        $holds = $s->restrictions();
        $first = new Restriction(EntityId::generate(), $person, 'FIN', 100, new DateRange($s->clock->now()), true);
        $second = new Restriction(EntityId::generate(), $person, 'REG', 110, new DateRange($s->clock->now()), true);
        $holds->create($first, 'Fictional financial hold reason.', $s->office);
        $holds->create($second, 'Fictional registrar hold reason.', $s->office);
        $tables = ['sis_restrictions', 'sis_restriction_notes', 'sis_restriction_offices'];
        $snapshot = static fn(): array => [$r->facts(), array_map($s->sql->rows(...), $tables)];
        $original = $snapshot();

        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $repair = new SqlRestrictionRecovery(
            $s->sql,
            EventStoreFixture::history($s->connection->queryBuilder()),
            new SqlRestrictionRepository($s->sql),
            $mode,
            $s->transactions,
        );
        self::assertSame('ready', $repair->run($person, false, 500));
        self::assertSame('maintenance_required', $repair->run($person, true, 500));
        $s->sql->update('sis_restrictions', ['severity' => 0], ['id' => $first->id->value]);
        $s->sql->update('sis_restrictions', ['blocks_staff' => 0], ['id' => $second->id->value]);
        $damaged = $snapshot();
        $pdo = $s->connection->pdo;
        $postgres = $s->sql->driver() === 'pgsql';
        $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
            'pgsql' => 'SET default_transaction_read_only = on',
            'mysql' => 'SET SESSION TRANSACTION READ ONLY',
            default => 'PRAGMA query_only = ON',
        });
        try {
            self::assertSame('needs_reconciliation', $repair->run($person, false, 500));
        } finally {
            $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
                'pgsql' => 'SET default_transaction_read_only = off',
                'mysql' => 'SET SESSION TRANSACTION READ WRITE',
                default => 'PRAGMA query_only = OFF',
            });
        }
        self::assertSame($damaged, $snapshot());

        $window = MaintenanceState::down(300, $s->clock->now());
        $office = $s->sql->one('sis_restriction_offices', ['id' => $second->id->value]);
        $s->sql->execute('DELETE FROM sis_restriction_offices WHERE id = ?', [$second->id->value]);
        $unrouted = $snapshot();
        try {
            $repair->run($person, true, 500);
            self::fail('Restriction recovery invented missing office working data.');
        } catch (CorruptHistoryException) {
            self::assertSame($unrouted, $snapshot());
        }
        $s->sql->insert('sis_restriction_offices', $office);

        if ($postgres) {
            $pdo->exec("CREATE FUNCTION reject_fixture_restriction() RETURNS trigger LANGUAGE plpgsql AS
                'BEGIN RAISE EXCEPTION ''fictional restriction refusal''; END'");
            $pdo->exec("CREATE TRIGGER reject_fixture_restriction BEFORE UPDATE ON sis_restrictions
                FOR EACH ROW WHEN (NEW.code = 'REG') EXECUTE FUNCTION reject_fixture_restriction()");
        } elseif ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $pdo->exec("CREATE TRIGGER reject_fixture_restriction BEFORE UPDATE ON sis_restrictions
                FOR EACH ROW BEGIN IF (NEW.code = 'REG') THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fictional restriction refusal';
                END IF; END");
        } else {
            $pdo->exec("CREATE TRIGGER reject_fixture_restriction BEFORE UPDATE ON sis_restrictions
                WHEN NEW.code = 'REG' BEGIN SELECT RAISE(ABORT, 'fictional restriction refusal'); END");
        }
        try {
            try {
                $repair->run($person, true, 500);
                self::fail('Restriction recovery left a partial repair after a later hold failed.');
            } catch (PDOException) {
                self::assertSame($damaged, $snapshot());
            }
        } finally {
            if ($postgres) {
                $pdo->exec('DROP TRIGGER reject_fixture_restriction ON sis_restrictions');
                $pdo->exec('DROP FUNCTION reject_fixture_restriction()');
            } else {
                $pdo->exec('DROP TRIGGER reject_fixture_restriction');
            }
        }
        self::assertSame('applied', $repair->run($person, true, 500));
        self::assertSame($original, $snapshot());
        self::assertSame('ready', $repair->run($person, true, 500));
        $holds->create($first, 'Fictional financial hold reason.', $s->office);
        self::assertSame($original, $snapshot());
        $holds->end(
            $first->id,
            $s->clock->now(),
            $holds->view($first->id)['revision'],
            EntityId::generate(),
            'Fictional later release.',
        );
        self::assertSame($s->clock->now()->format('Y-m-d'), $holds->view($first->id)['ends_on']);
        self::assertSame('ready', $repair->run($person, false, 500));
    }

    public function testPursuitRecoveryPreservesRecordedCohortAndLaterClosure(): void
    {
        require_once dirname(__DIR__) . '/Support/ProgramPublicationFixture.php';
        $f = $this->fixture;
        $s = $f->sis;
        $student = $s->student()->id;
        $program = EntityId::generate();
        $s->sql->insert('sis_programs', [
            'id' => $program->value, 'code' => 'SECOND', 'title' => 'Fictional secondary',
        ]);
        $publisher = new \ProgramPublicationFixture($s);
        $firstYear = $publisher->calendar->year(2024);
        $first = $publisher->service->review($program, new EntityId($firstYear['id']), 'Fictional first catalog.');
        $publisher->service->publish($program, $first['review_token']);
        $term = new EntityId($firstYear['terms'][0]['id']);
        $pursuit = $s->assignProgram($student, $program, $term);
        $nextYear = $publisher->calendar->year(2025);
        $next = $publisher->service->review($program, new EntityId($nextYear['id']), 'Fictional later catalog.');
        $nextId = new EntityId($publisher->service->publish($program, $next['review_token'])['operation_id']);

        $catalogs = $s->studentCatalogs();
        $review = $catalogs->review(
            $student,
            $pursuit,
            $nextId,
            $catalogs->view($student, $pursuit)['version'],
            'Fictional accepted cohort change.',
        );
        $commitCohort = static fn(): array => $catalogs->commit(
            $student,
            $pursuit,
            $nextId,
            new EntityId($review['operation_id']),
            $review['version'],
            'Fictional accepted cohort change.',
            $review['review_token'],
        );
        $cohortReceipt = $commitCohort();
        $changeKey = ['id' => $review['operation_id']];
        $originalAction = $s->sql->one('sis_student_catalog_changes', $changeKey);
        $expectedBinding = $s->sql->one('sis_student_catalogs', ['assignment_id' => $pursuit->value]);
        $records = new SqlStudentRecordRepository($s->sql);
        $history = EventStoreFixture::history($s->connection->queryBuilder());
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $repair = new SqlPursuitRecovery(
            $s->sql,
            $history,
            $records,
            new SqlCatalogYearRepository($s->sql),
            new PublishedProgramReader($history, new SqlProgramDefinitionRepository($s->sql)),
            $s->programStatusLedger(),
            $mode,
            $s->transactions,
            $s->dropCipher,
        );
        self::assertSame('maintenance_required', $repair->run($pursuit, true, 500));
        self::assertSame('ready', $repair->run($pursuit, false, 500));
        $s->sql->execute('DELETE FROM sis_student_catalogs WHERE assignment_id = ?', [$pursuit->value]);
        $s->sql->execute('DELETE FROM sis_student_catalog_changes WHERE id = ?', [$changeKey['id']]);
        $pdo = $s->connection->pdo;
        $postgres = $s->sql->driver() === 'pgsql';
        $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
            'pgsql' => 'SET default_transaction_read_only = on',
            'mysql' => 'SET SESSION TRANSACTION READ ONLY',
            default => 'PRAGMA query_only = ON',
        });
        try {
            self::assertSame('needs_reconciliation', $repair->run($pursuit, false, 500));
        } finally {
            $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
                'pgsql' => 'SET default_transaction_read_only = off',
                'mysql' => 'SET SESSION TRANSACTION READ WRITE',
                default => 'PRAGMA query_only = OFF',
            });
        }
        self::assertSame([], $s->sql->rows('sis_student_catalogs', ['assignment_id' => $pursuit->value]));
        self::assertSame([], $s->sql->rows('sis_student_catalog_changes', $changeKey));
        $window = MaintenanceState::down(300, $s->clock->now());
        self::assertSame('applied', $repair->run($pursuit, true, 500));
        $restored = $s->sql->one('sis_student_catalogs', ['assignment_id' => $pursuit->value]);
        self::assertNotSame($expectedBinding['id'], $restored['id']);
        self::assertSame(
            array_diff_key($expectedBinding, ['id' => true]),
            array_diff_key($restored, ['id' => true]),
        );
        self::assertSame($cohortReceipt, $commitCohort());

        $statuses = $s->programStatusService();
        $beforeClosure = $records->assignment($pursuit);
        $revision = hash('sha256', json_encode([
            $pursuit->value, $student->value, $program->value, $term->value, $beforeClosure->status,
        ], JSON_THROW_ON_ERROR));
        $closure = $statuses->review($student, $pursuit, false, $revision, 'Fictional later closure.');
        $closureReceipt = $statuses->commit($student, $pursuit, $closure['review_token']);
        $snapshot = static function () use ($f, $s): array {
            $actions = array_column($s->sql->rows('sis_student_catalog_changes'), null, 'id');
            ksort($actions);
            return [$f->facts(), $s->sql->rows('sis_program_status_streams'), $s->sql->rows('sis_student_catalogs'),
                $actions];
        };
        $accepted = $snapshot();
        $pursuitKey = ['id' => $pursuit->value];
        $originalPursuit = $s->sql->one('sis_student_programs', $pursuitKey);
        self::assertNotSame($term->value, $s->term->value);
        $s->sql->update('sis_student_programs', ['status' => 'active', 'entry_term_id' => $s->term->value], $pursuitKey);
        $s->sql->execute('DELETE FROM sis_program_status_streams WHERE id = ?', [$pursuit->value]);
        $s->sql->update('sis_student_catalogs', ['version' => 0], ['id' => $restored['id']]);
        $s->sql->update('sis_student_catalog_changes', ['encrypted_note' => 'damaged'], $changeKey);
        $damaged = $snapshot();
        $damagedPursuit = $s->sql->one('sis_student_programs', $pursuitKey);

        $competitor = EntityId::generate();
        $s->sql->insert('sis_student_programs', ['id' => $competitor->value] + $originalPursuit);
        try {
            $repair->run($pursuit, true, 500);
            self::fail('Standalone pursuit recovery accepted an occupied entry term.');
        } catch (CorruptHistoryException) {
            self::assertSame($damagedPursuit, $s->sql->one('sis_student_programs', $pursuitKey));
        }
        $s->sql->execute('DELETE FROM sis_student_programs WHERE id = ?', [$competitor->value]);
        self::assertSame('needs_reconciliation', $repair->run($pursuit, false, 500));
        self::assertSame($damagedPursuit, $s->sql->one('sis_student_programs', $pursuitKey));

        $releaseKey = ['id' => $nextId->value];
        $release = $s->sql->one('sis_program_catalogs', $releaseKey);
        $s->sql->update('sis_program_catalogs', ['program_title' => 'Fictional damaged title'], $releaseKey);
        try {
            $repair->run($pursuit, true, 500);
            self::fail('Pursuit repair trusted damaged publication data.');
        } catch (CorruptHistoryException) {
            self::assertSame($damaged, $snapshot());
        }
        $s->sql->update('sis_program_catalogs', ['program_title' => $release['program_title']], $releaseKey);

        $publicationReceipt = $s->sql->one('sis_history_operations', $releaseKey);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$nextId->value]);
        $withoutReceipt = $snapshot();
        try {
            $repair->run($pursuit, true, 500);
            self::fail('Pursuit repair accepted a missing publication receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame($withoutReceipt, $snapshot());
        }
        $s->sql->insert('sis_history_operations', $publicationReceipt);

        if ($postgres) {
            $pdo->exec("CREATE FUNCTION reject_fixture_pursuit() RETURNS trigger LANGUAGE plpgsql AS
                'BEGIN RAISE EXCEPTION ''fictional pursuit refusal''; END'");
            $pdo->exec('CREATE TRIGGER reject_fixture_pursuit BEFORE UPDATE OF status ON sis_student_programs
                FOR EACH ROW EXECUTE FUNCTION reject_fixture_pursuit()');
        } elseif ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $pdo->exec("CREATE TRIGGER reject_fixture_pursuit BEFORE UPDATE ON sis_student_programs
                FOR EACH ROW BEGIN IF NOT (NEW.status <=> OLD.status) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fictional pursuit refusal';
                END IF; END");
        } else {
            $pdo->exec("CREATE TRIGGER reject_fixture_pursuit BEFORE UPDATE OF status ON sis_student_programs
                BEGIN SELECT RAISE(ABORT, 'fictional pursuit refusal'); END");
        }
        try {
            try {
                $repair->run($pursuit, true, 500);
                self::fail('Pursuit repair committed after the status write failed.');
            } catch (PDOException) {
                self::assertSame($damaged, $snapshot());
            }
        } finally {
            if ($postgres) {
                $pdo->exec('DROP TRIGGER reject_fixture_pursuit ON sis_student_programs');
                $pdo->exec('DROP FUNCTION reject_fixture_pursuit()');
            } else {
                $pdo->exec('DROP TRIGGER reject_fixture_pursuit');
            }
        }
        self::assertSame('applied', $repair->run($pursuit, true, 500));
        $repairedAction = $s->sql->one('sis_student_catalog_changes', $changeKey);
        self::assertSame(
            $s->dropCipher->open($originalAction['encrypted_note']),
            $s->dropCipher->open($repairedAction['encrypted_note']),
        );
        $accepted[3][$changeKey['id']]['encrypted_note'] = $repairedAction['encrypted_note'];
        self::assertSame($accepted, $snapshot());
        self::assertSame('ready', $repair->run($pursuit, true, 500));
        self::assertSame($originalPursuit, $s->sql->one('sis_student_programs', $pursuitKey));
        self::assertSame('closed', $records->assignment($pursuit)->status);
        self::assertSame($closureReceipt, $statuses->commit($student, $pursuit, $closure['review_token']));
        self::assertSame($cohortReceipt, $commitCohort());
        self::assertSame($accepted, $snapshot());

        foreach (['sis_student_catalog_changes', 'sis_student_catalogs'] as $table) {
            $s->sql->execute('DELETE FROM ' . $s->sql->quote($table) . ' WHERE assignment_id = ?', [$pursuit->value]);
        }
        $s->sql->execute('DELETE FROM sis_program_status_streams WHERE id = ?', [$pursuit->value]);
        $s->sql->execute('DELETE FROM sis_student_programs WHERE id = ?', [$pursuit->value]);
        $openingReceipt = $s->sql->one('sis_history_operations', $pursuitKey);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$pursuit->value]);
        try {
            $repair->run($pursuit, true, 500);
            self::fail('Missing pursuit recovery accepted an absent opening receipt.');
        } catch (HistoryVerificationFailedException) {
            self::assertSame([], $s->sql->rows('sis_student_programs', $pursuitKey));
            self::assertSame([], $s->sql->rows('sis_student_catalog_changes', $changeKey));
        }
        $s->sql->insert('sis_history_operations', $openingReceipt);
        self::assertSame('needs_reconciliation', $repair->run($pursuit, false, 500));
        self::assertSame([], $s->sql->rows('sis_student_programs', $pursuitKey));
        self::assertSame('applied', $repair->run($pursuit, true, 500));
        self::assertSame($originalPursuit, $s->sql->one('sis_student_programs', $pursuitKey));
        self::assertSame('ready', $repair->run($pursuit, true, 500));
        self::assertSame($cohortReceipt, $commitCohort());
        self::assertSame($closureReceipt, $statuses->commit($student, $pursuit, $closure['review_token']));

        $legacyStudent = $s->student()->id;
        $legacyPursuit = EntityId::generate();
        $s->sql->insert('sis_student_programs', [
            'id' => $legacyPursuit->value,
            'student_id' => $legacyStudent->value,
            'program_id' => $program->value,
            'entry_term_id' => $term->value,
            'status' => 'active',
        ]);
        $legacyReview = $catalogs->review(
            $legacyStudent,
            $legacyPursuit,
            $nextId,
            -1,
            'Fictional first recorded cohort for a legacy pursuit.',
        );
        $confirmLegacy = static fn(): array => $catalogs->commit(
            $legacyStudent,
            $legacyPursuit,
            $nextId,
            new EntityId($legacyReview['operation_id']),
            -1,
            'Fictional first recorded cohort for a legacy pursuit.',
            $legacyReview['review_token'],
        );
        $legacyAccepted = $confirmLegacy();
        $s->sql->execute(
            'DELETE FROM sis_student_catalog_changes WHERE id = ?',
            [$legacyReview['operation_id']],
        );
        self::assertSame('needs_reconciliation', $repair->run($legacyPursuit, false, 500));
        self::assertSame('applied', $repair->run($legacyPursuit, true, 500));
        self::assertSame($legacyAccepted, $confirmLegacy());
        self::assertSame('ready', $repair->run($legacyPursuit, true, 500));
    }

    public function testRequirementSelectionRecoveryRestoresTheSelectedPublicationInsteadOfTheLatest(): void
    {
        require_once dirname(__DIR__) . '/Support/StudentSpecializationRequirementsFixture.php';
        $s = $this->fixture->sis;
        $catalog = new \ReusableGroupFixture($s);
        $f = new \StudentSpecializationRequirementsFixture($catalog);
        $service = $f->requirements();
        $catalog->saveDegree();
        $originalVersion = new EntityId($catalog->publishDegree()['operation_id']);
        $start = new \Domain\DegreeAudit\ValueObject\PursuitStart('2026-01-31');
        $review = $service->review(
            $f->student, $f->assignment, $catalog->degree, $originalVersion, $start, 'Fictional original selection',
        );
        $accepted = $service->assign($f->student, $f->assignment, $review['review_token']);
        $definition = $catalog->definition;
        $definition['name'] = 'Fictional later rules';
        $catalog->degrees->save($catalog->degree, 1, new \Domain\DegreeAudit\ValueObject\AuditRequirementsV3($definition));
        $later = new EntityId($catalog->publishDegree()['operation_id']);

        $key = ['id' => $f->assignment->value];
        $table = 'sis_student_requirements';
        $original = $s->sql->one($table, $key);
        $history = $catalog->history;
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $repo = new \Infrastructure\Persistence\Repository\SqlStudentRequirementsRepository($s->sql);
        $reader = new \Domain\DegreeAudit\Service\PublishedRequirementsReader($history);
        $repair = new \Infrastructure\Projection\SqlRequirementSelectionRecovery(
            $s->sql, $history, $repo, $reader, $mode, $s->transactions,
        );
        self::assertSame('maintenance_required', $repair->run($f->assignment, true, 500));
        self::assertSame('ready', $repair->run($f->assignment, false, 500));
        $window = MaintenanceState::down(300, $s->clock->now());
        $s->sql->update($table, ['requirements_version_id' => $later->value], $key);
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
            'pgsql' => 'SET default_transaction_read_only = on',
            'mysql' => 'SET SESSION TRANSACTION READ ONLY',
            default => 'PRAGMA query_only = ON',
        });
        try {
            self::assertSame('needs_reconciliation', $repair->run($f->assignment, false, 500));
            self::assertSame($later->value, $s->sql->one($table, $key)['requirements_version_id']);
        } finally {
            $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
                'pgsql' => 'SET default_transaction_read_only = off',
                'mysql' => 'SET SESSION TRANSACTION READ WRITE',
                default => 'PRAGMA query_only = OFF',
            });
        }
        self::assertSame('applied', $repair->run($f->assignment, true, 500));
        self::assertSame($original, $s->sql->one($table, $key));

        $s->sql->execute('DELETE FROM sis_student_requirements WHERE id = ?', [$f->assignment->value]);
        $receipt = $s->sql->one('sis_history_operations', ['id' => $originalVersion->value]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$originalVersion->value]);
        try {
            $repair->run($f->assignment, true, 500);
            self::fail('Repair accepted an unverified publication receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame([], $s->sql->rows($table, $key));
        }
        $s->sql->insert('sis_history_operations', $receipt);
        $before = $this->fixture->facts();
        $changing = $this->createStub(MaintenanceMode::class);
        $calls = 0;
        $changing->method('status')->willReturnCallback(
            static function () use (&$calls, $window): MaintenanceState {
                return ++$calls === 1 ? $window : MaintenanceState::up();
            },
        );
        $interrupted = new \Infrastructure\Projection\SqlRequirementSelectionRecovery(
            $s->sql, $history, $repo, $reader, $changing, $s->transactions,
        );
        try {
            $interrupted->run($f->assignment, true, 500);
            self::fail('A changed recovery window did not roll back the insert.');
        } catch (ConcurrentModificationException) {
            self::assertSame([], $s->sql->rows($table, $key));
        }

        self::assertSame('applied', $repair->run($f->assignment, true, 500));
        self::assertSame($original, $s->sql->one($table, $key));
        self::assertSame('ready', $repair->run($f->assignment, false, 500));
        self::assertSame($accepted, $service->assign($f->student, $f->assignment, $review['review_token']));
        self::assertSame($before, $this->fixture->facts());
        $actual = $service->view($f->student, $f->assignment);
        self::assertSame($originalVersion->value, $actual['selection']['requirements_version_id']);
        $review = $service->review(
            $f->student, $f->assignment, $catalog->degree, $later, $start, 'Fictional subsequent selection',
        );
        $service->assign($f->student, $f->assignment, $review['review_token']);
        self::assertSame($later->value, $service->view($f->student, $f->assignment)['selection']['requirements_version_id']);
        self::assertSame('ready', $repair->run($f->assignment, false, 500));
    }

    public function testGraduationCaseRecoveryRestoresCredentialViewsWithoutIssuingAnotherAward(): void
    {
        require_once dirname(__DIR__) . '/Support/GraduationFixture.php';
        $s = $this->fixture->sis;
        $this->prepareTransferSourceView($s);
        $f = new \Tests\Support\GraduationFixture(sis: $s);
        $pursuit = $f->curriculum->assignment;
        $f->confirm($f->review());
        $award = $f->review('confer');
        $awardResult = $f->confirm($award);
        $f->confirm($f->review('correct', ['title' => 'Corrected fictional title', 'honors' => 'With distinction']));
        $original = $f->current();
        $where = ['id' => $pursuit->value];
        $case = $s->sql->one('sis_graduation_cases', $where);
        $reports = $s->graduationReporting();
        $report = $reports->verified($reports->current($pursuit));
        $facts = static function () use ($f): array {
            $snapshot = $f->facts();
            unset($snapshot['sis_graduation_cases'], $snapshot['sis_graduation_report_index']);
            return array_map(static function (array $rows): array {
                $hashes = array_map(static fn (array $row): string => hash(
                    'sha256',
                    json_encode($row, JSON_THROW_ON_ERROR),
                ), $rows);
                sort($hashes, SORT_STRING);
                return $hashes;
            }, $snapshot);
        };
        $history = $facts();

        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $repair = new \Infrastructure\Projection\SqlGraduationCaseRecovery(
            $s->sql,
            $f->curriculum->r->history,
            new SqlStudentRecordRepository($s->sql),
            $s->programStatusLedger(),
            $reports,
            $mode,
            $s->transactions,
        );
        self::assertSame('ready', $repair->run($pursuit, false, 500));
        self::assertSame('maintenance_required', $repair->run($pursuit, true, 500));
        $s->sql->execute('DELETE FROM sis_graduation_cases WHERE id = ?', [$pursuit->value]);
        $s->sql->update('sis_graduation_report_index', ['sealed_state' => 'invalid'], $where);
        $damaged = $reports->current($pursuit);
        $pdo = $s->connection->pdo;
        $pgsql = $s->sql->driver() === 'pgsql';
        $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
            'pgsql' => 'SET default_transaction_read_only = on',
            'mysql' => 'SET SESSION TRANSACTION READ ONLY',
            default => 'PRAGMA query_only = ON',
        });
        try {
            self::assertSame('needs_reconciliation', $repair->run($pursuit, false, 500));
            self::assertSame($damaged, $reports->current($pursuit));
        } finally {
            $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
                'pgsql' => 'SET default_transaction_read_only = off',
                'mysql' => 'SET SESSION TRANSACTION READ WRITE',
                default => 'PRAGMA query_only = OFF',
            });
        }

        $window = MaintenanceState::down(300, $s->clock->now());
        $closure = \Domain\Gradebook\ValueObject\PublishedGradeId::forVersion(
            new EntityId($award['operation_id']), 'graduation.close',
        );
        $receipt = $s->sql->one('sis_history_operations', ['id' => $closure->value]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$closure->value]);
        try {
            $repair->run($pursuit, true, 500);
            self::fail('Repair accepted a missing closure receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame([], $s->sql->rows('sis_graduation_cases', $where));
        }
        $s->sql->insert('sis_history_operations', $receipt);
        if ($pgsql) {
            $pdo->exec("CREATE FUNCTION reject_fixture_graduation() RETURNS trigger LANGUAGE plpgsql AS
                'BEGIN RAISE EXCEPTION ''fictional report refusal''; END'");
            $pdo->exec('CREATE TRIGGER reject_fixture_graduation BEFORE UPDATE ON sis_graduation_report_index
                FOR EACH ROW EXECUTE FUNCTION reject_fixture_graduation()');
        } elseif ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $pdo->exec("CREATE TRIGGER reject_fixture_graduation BEFORE UPDATE ON sis_graduation_report_index
                FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fictional report refusal'");
        } else {
            $pdo->exec("CREATE TRIGGER reject_fixture_graduation BEFORE UPDATE ON sis_graduation_report_index
                BEGIN SELECT RAISE(ABORT, 'fictional report refusal'); END");
        }
        try {
            $repair->run($pursuit, true, 500);
            self::fail('Repair committed a case without its reporting view.');
        } catch (PDOException) {
            self::assertSame([], $s->sql->rows('sis_graduation_cases', $where));
            self::assertSame($damaged, $reports->current($pursuit));
        } finally {
            if ($pgsql) {
                $pdo->exec('DROP TRIGGER reject_fixture_graduation ON sis_graduation_report_index');
                $pdo->exec('DROP FUNCTION reject_fixture_graduation()');
            } else {
                $pdo->exec('DROP TRIGGER reject_fixture_graduation');
            }
        }

        self::assertSame('applied', $repair->run($pursuit, true, 500));
        self::assertSame($case, $s->sql->one('sis_graduation_cases', $where));
        self::assertSame($report, $reports->verified($reports->current($pursuit)));
        self::assertSame($original, $f->current());
        self::assertSame($awardResult, $f->confirm($award));
        self::assertSame($history, $facts());
        $f->confirm($f->review('revoke'));
        $revoked = $facts();
        $s->sql->execute('DELETE FROM sis_graduation_report_index WHERE id = ?', [$pursuit->value]);
        self::assertSame('applied', $repair->run($pursuit, true, 500));
        self::assertSame('ready', $repair->run($pursuit, false, 500));
        self::assertSame('revoked', $reports->verified($reports->current($pursuit))['status']);
        self::assertNull($f->current()['credential']);
        self::assertSame($revoked, $facts());

        $identities = new \Infrastructure\Projection\SqlMatriculationIdentityRecovery(
            $s->sql, $f->curriculum->r->history, $s->admissions, $s->decisionLedger(),
            new \Infrastructure\Persistence\Repository\SqlAccessRepository($s->sql), $mode, $s->transactions, $s->dropCipher,
        );
        $assignment = $s->sql->one('sis_student_programs', $where);
        $marker = $s->sql->one('sis_program_status_streams', $where);
        $credential = $reports->verified($reports->current($pursuit));
        $historyStore = $f->curriculum->r->history;
        $pursuitRepair = new SqlPursuitRecovery(
            $s->sql,
            $historyStore,
            new SqlStudentRecordRepository($s->sql),
            new SqlCatalogYearRepository($s->sql),
            new PublishedProgramReader($historyStore, new SqlProgramDefinitionRepository($s->sql)),
            $s->programStatusLedger(),
            $mode,
            $s->transactions,
            $s->dropCipher,
        );
        $s->sql->update('sis_student_programs', ['status' => 'active'], $where);
        $awardKey = ['id' => $award['operation_id']];
        $savedAwardReceipt = $s->sql->one('sis_history_operations', $awardKey);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$awardKey['id']]);
        try {
            $pursuitRepair->run($pursuit, true, 500);
            self::fail('Standalone graduated pursuit recovery accepted a missing conferral receipt.');
        } catch (HistoryVerificationFailedException) {
            self::assertSame('active', $s->sql->one('sis_student_programs', $where)['status']);
        }
        $s->sql->insert('sis_history_operations', $savedAwardReceipt);
        self::assertSame('needs_reconciliation', $pursuitRepair->run($pursuit, false, 500));
        self::assertSame('active', $s->sql->one('sis_student_programs', $where)['status']);
        self::assertSame('applied', $pursuitRepair->run($pursuit, true, 500));
        self::assertSame($assignment, $s->sql->one('sis_student_programs', $where));
        self::assertSame('ready', $pursuitRepair->run($pursuit, true, 500));
        self::assertSame($credential, $reports->verified($reports->current($pursuit)));
        self::assertSame($revoked, $facts());
        foreach (['sis_student_catalog_changes', 'sis_student_catalogs', 'sis_student_specialization_requirements', 'sis_student_curriculum_components'] as $table) {
            $s->sql->execute('DELETE FROM ' . $s->sql->quote($table) . ' WHERE assignment_id = ?', [$pursuit->value]);
        }
        foreach (['sis_student_requirements', 'sis_student_specializations', 'sis_graduation_cases'] as $table) {
            $s->sql->execute('DELETE FROM ' . $s->sql->quote($table) . ' WHERE id = ?', [$pursuit->value]);
        }
        $s->sql->execute('DELETE FROM sis_program_status_streams WHERE id = ?', [$pursuit->value]);
        $s->sql->execute('DELETE FROM sis_student_programs WHERE id = ?', [$pursuit->value]);
        $awardReceipt = $s->sql->one('sis_history_operations', ['id' => $award['operation_id']]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$award['operation_id']]);
        try {
            $identities->runForOriginalPursuit($pursuit, true, 500);
            self::fail('Pursuit recovery accepted a missing conferral receipt.');
        } catch (HistoryVerificationFailedException) {
            self::assertSame([], $s->sql->rows('sis_student_programs', $where));
        }
        $s->sql->insert('sis_history_operations', $awardReceipt);
        $console = clone \Codefy\Framework\Helpers\app();
        $console->delegate(\Infrastructure\Projection\SqlMatriculationIdentityRecovery::class, fn() => $identities);
        $tester = new \Symfony\Component\Console\Tester\CommandTester(
            new \Application\Console\Commands\ReconcileApplicationRoutingCommand($console),
        );
        $arguments = [
            '--original-pursuit' => $pursuit->value, '--matriculation-identities' => true, '--json' => true,
        ];
        self::assertSame(3, $tester->execute($arguments));
        self::assertSame(['status' => 'needs_reconciliation'], json_decode($tester->getDisplay(), true));
        self::assertSame([], $s->sql->rows('sis_student_programs', $where));
        self::assertSame(0, $tester->execute($arguments + ['--apply' => true]));
        self::assertSame(['status' => 'applied'], json_decode($tester->getDisplay(), true));
        self::assertSame($assignment, $s->sql->one('sis_student_programs', $where));
        self::assertSame($marker, $s->sql->one('sis_program_status_streams', $where));
        self::assertSame('ready', $identities->runForOriginalPursuit($pursuit, true, 500));
        self::assertSame('applied', $repair->run($pursuit, true, 500));
        self::assertSame($credential, $reports->verified($reports->current($pursuit)));

    }

    public function testDegreeProgressRecordRecoveryPreservesTheOriginalAuditObservation(): void
    {
        require_once dirname(__DIR__) . '/Support/RecordedProgressVerificationFixture.php';
        $s = $this->fixture->sis;
        $this->prepareTransferSourceView($s);
        $f = new \Tests\Support\RecordedProgressVerificationFixture($s);
        $student = $f->curriculum->student;
        $pursuit = $f->curriculum->assignment;
        $id = $f->record;
        $criteria = ['id' => $id->value];
        $table = 'sis_degree_progress_records';
        $row = $s->sql->one($table, $criteria);
        $original = $f->records->show($student, $pursuit, $id, 'staff');
        $accepted = $f->records->confirm(...$f->confirmation);

        $s->clock->time = $s->clock->now()->modify('+1 day');
        $review = $f->records->review($student, $pursuit, 'Fictional subsequent retained observation.');
        $next = new EntityId($review['operation_id']);
        $f->records->confirm($student, $pursuit, $next, $review['revision'], $review['reason'], $review['review_token']);
        $later = $s->sql->one($table, ['id' => $next->value]);

        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $history = $f->curriculum->r->history;
        $repair = new \Infrastructure\Projection\SqlRetainedStudentDecisionRecovery(
            $s->sql,
            $history,
            new \Domain\Student\Service\LoadDeterminationLedger(
                new \Infrastructure\Persistence\Repository\SqlLoadDeterminationRepository($s->sql),
                $history,
            ),
            new \Domain\DegreeAudit\Service\RecordedProgressReader(
                new \Infrastructure\Persistence\Repository\SqlDegreeProgressRecordRepository($s->sql),
                $history,
            ),
            $mode,
            $s->transactions,
        );
        self::assertSame('maintenance_required', $repair->progress($id, true));
        self::assertSame('ready', $repair->progress($id, false));
        $window = MaintenanceState::down(300, $s->clock->now());

        $other = $s->student()->id;
        self::assertNotSame($student->value, $other->value);
        $s->sql->update($table, ['student_id' => $other->value], $criteria);
        try {
            $repair->progress($id, true);
            self::fail('Recovery accepted a conflicting student route.');
        } catch (CorruptHistoryException) {
            self::assertSame($other->value, $s->sql->one($table, $criteria)['student_id']);
        }
        $s->sql->update($table, ['student_id' => $student->value, 'source_hash' => str_repeat('0', 64)], $criteria);
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
            'pgsql' => 'SET default_transaction_read_only = on',
            'mysql' => 'SET SESSION TRANSACTION READ ONLY',
            default => 'PRAGMA query_only = ON',
        });
        try {
            self::assertSame('needs_reconciliation', $repair->progress($id, false));
            self::assertSame(str_repeat('0', 64), $s->sql->one($table, $criteria)['source_hash']);
        } finally {
            $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
                'pgsql' => 'SET default_transaction_read_only = off',
                'mysql' => 'SET SESSION TRANSACTION READ WRITE',
                default => 'PRAGMA query_only = OFF',
            });
        }
        self::assertSame('applied', $repair->progress($id, true));
        self::assertSame($row, $s->sql->one($table, $criteria));

        $s->sql->execute('DELETE FROM sis_degree_progress_records WHERE id = ?', [$id->value]);
        $receipt = $s->sql->one('sis_history_operations', $criteria);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$id->value]);
        try {
            $repair->progress($id, true);
            self::fail('Recovery accepted a missing progress receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame([], $s->sql->rows($table, $criteria));
        }
        $s->sql->insert('sis_history_operations', $receipt);

        // A post-write verification failure must roll back the inserted row.
        $calls = 0;
        $changing = $this->createStub(MaintenanceMode::class);
        $changing->method('status')->willReturnCallback(
            static function () use (&$calls, $window): MaintenanceState {
                return ++$calls === 1 ? $window : MaintenanceState::up();
            },
        );
        $interrupted = new \Infrastructure\Projection\SqlRetainedStudentDecisionRecovery(
            $s->sql,
            $history,
            new \Domain\Student\Service\LoadDeterminationLedger(
                new \Infrastructure\Persistence\Repository\SqlLoadDeterminationRepository($s->sql),
                $history,
            ),
            new \Domain\DegreeAudit\Service\RecordedProgressReader(
                new \Infrastructure\Persistence\Repository\SqlDegreeProgressRecordRepository($s->sql),
                $history,
            ),
            $changing,
            $s->transactions,
        );
        $before = $this->fixture->facts();
        try {
            $interrupted->progress($id, true);
            self::fail('Recovery committed after the maintenance window changed.');
        } catch (ConcurrentModificationException) {
            self::assertSame([], $s->sql->rows($table, $criteria));
            self::assertSame($before, $this->fixture->facts());
        }

        self::assertSame('applied', $repair->progress($id, true));
        self::assertSame($row, $s->sql->one($table, $criteria));
        self::assertSame($later, $s->sql->one($table, ['id' => $next->value]));
        self::assertSame($accepted, $f->records->confirm(...$f->confirmation));
        self::assertSame($before, $this->fixture->facts());
        self::assertSame($original, $f->records->show($student, $pursuit, $id, 'staff'));
        self::assertSame('ready', $repair->progress($id, false));
    }

    public function testEnrollmentLoadPolicyRecoveryRestoresInheritanceAndPreservesDeterminations(): void
    {
        require_once dirname(__DIR__) . '/Support/StudentDecisionFixture.php';
        $s = $this->fixture->sis;
        $f = new \Tests\Support\StudentDecisionFixture($s);
        $service = $s->loadPolicies();
        $publish = static function (?EntityId $program, ?array $bands) use ($service): array {
            $review = $service->review(
                $program,
                $bands,
                $service->view($program)['revision'],
                'Fictional reviewed recovery policy',
            );
            return [$program, new EntityId($review['operation_id']), $review['definition'],
                $review['revision'], $review['reason'], $review['review_token']];
        };
        $bands = ['bands' => [
            ['code' => 'LOW', 'label' => 'Fictional review band', 'min_credits_milli' => 0],
        ]];
        $program = $s->program;
        $first = $publish($program, $bands);
        $firstReceipt = $service->publish(...$first);
        $inherit = $publish($program, null);
        $inheritReceipt = $service->publish(...$inherit);
        $originalPublication = $service->publicationReceipt($program, $first[1]);
        self::assertSame($bands, $originalPublication['definition']);
        self::assertSame($inheritReceipt['version'], $originalPublication['current']['position']);
        self::assertNull($originalPublication['current']['definition']);
        $actual = $service->view($program);
        self::assertSame('global', $actual['effective']['source']);

        $table = 'sis_enrollment_load_policies';
        $institutionId = \Domain\Student\ValueObject\EnrollmentLoadPolicyId::GLOBAL;
        $institution = $s->sql->one($table, ['id' => $institutionId]);
        $expected = $s->sql->one($table, ['id' => $program->value]);
        $determinations = $s->sql->rows('sis_load_determinations');
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $repair = new \Infrastructure\Projection\SqlEnrollmentLoadPolicyRecovery(
            $s->sql,
            EventStoreFixture::history($s->connection->queryBuilder()),
            new \Infrastructure\Persistence\Repository\SqlEnrollmentLoadPolicyRepository($s->sql),
            $mode,
            $s->transactions,
        );
        self::assertSame('maintenance_required', $repair->run($program, true, 500));
        self::assertSame('ready', $repair->run(null, false, 500));
        $s->sql->update($table, ['definition' => 'invalid'], ['id' => $institutionId]);
        self::assertSame('needs_reconciliation', $repair->run(null, false, 500));
        $window = MaintenanceState::down(300, $s->clock->now());
        self::assertSame('applied', $repair->run(null, true, 500));
        self::assertSame($institution, $s->sql->one($table, ['id' => $institutionId]));
        $s->sql->execute('DELETE FROM sis_enrollment_load_policies WHERE id = ?', [$program->value]);
        $this->fixture->withReadOnlyConnection(static function () use ($repair, $program, $s, $table): void {
            self::assertSame('needs_reconciliation', $repair->run($program, false, 500));
            self::assertSame([], $s->sql->rows($table, ['id' => $program->value]));
        });
        $window = MaintenanceState::down(300, $s->clock->now());
        $receipt = $s->sql->one('sis_history_operations', ['id' => $first[1]->value]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$receipt['id']]);
        try {
            $repair->run($program, true, 500);
            self::fail('Recovery accepted a missing older publication receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame([], $s->sql->rows($table, ['id' => $program->value]));
        }
        $s->sql->insert('sis_history_operations', $receipt);
        $before = $this->fixture->facts();
        $s->sql->execute('DELETE FROM sis_enrollment_load_policies WHERE id = ?', [$institutionId]);
        try {
            $repair->run($program, true, 500);
            self::fail('Program recovery accepted an absent institutional anchor.');
        } catch (CorruptHistoryException) {
            self::assertSame([], $s->sql->rows($table));
        }

        $checks = 0;
        $changing = $this->createStub(MaintenanceMode::class);
        $changing->method('status')->willReturnCallback(
            static function () use (&$checks, $window): MaintenanceState {
                return ++$checks === 1 ? $window : MaintenanceState::up();
            },
        );
        $interrupted = new \Infrastructure\Projection\SqlEnrollmentLoadPolicyRecovery(
            $s->sql,
            EventStoreFixture::history($s->connection->queryBuilder()),
            new \Infrastructure\Persistence\Repository\SqlEnrollmentLoadPolicyRepository($s->sql),
            $changing,
            $s->transactions,
        );
        try {
            $interrupted->run(null, true, 500);
            self::fail('Institutional recovery committed after the maintenance window changed.');
        } catch (ConcurrentModificationException) {
            self::assertSame([], $s->sql->rows($table));
        }
        self::assertSame('applied', $repair->run(null, true, 500));
        self::assertSame($institution, $s->sql->one($table, ['id' => $institutionId]));
        self::assertSame('applied', $repair->run($program, true, 500));
        self::assertSame($expected, $s->sql->one($table, ['id' => $program->value]));
        self::assertSame('ready', $repair->run($program, false, 500));
        self::assertSame($actual, $service->view($program));
        self::assertSame($firstReceipt, $service->publish(...$first));
        self::assertSame($inheritReceipt, $service->publish(...$inherit));
        self::assertSame($before, $this->fixture->facts());
        self::assertSame($originalPublication, $service->publicationReceipt($program, $first[1]));
        $service->publish(...$publish($program, $bands));
        self::assertSame('program', $service->view($program)['effective']['source']);
        self::assertSame($determinations, $s->sql->rows('sis_load_determinations'));
    }

    public function testLoadDeterminationRecoveryRestoresRetainedFactsWithoutRecalculating(): void
    {
        require_once dirname(__DIR__) . '/Support/StudentDecisionFixture.php';
        $s = $this->fixture->sis;
        $f = new \Tests\Support\StudentDecisionFixture($s);
        $history = EventStoreFixture::history($s->connection->queryBuilder());
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $repair = new \Infrastructure\Projection\SqlRetainedStudentDecisionRecovery(
            $s->sql,
            $history,
            new \Domain\Student\Service\LoadDeterminationLedger(
                new \Infrastructure\Persistence\Repository\SqlLoadDeterminationRepository($s->sql),
                $history,
            ),
            new \Domain\DegreeAudit\Service\RecordedProgressReader(
                new \Infrastructure\Persistence\Repository\SqlDegreeProgressRecordRepository($s->sql),
                $history,
            ),
            $mode,
            $s->transactions,
        );
        $id = $f->determination;
        $service = $f->loads();
        $current = $service->receipt($f->student, $f->pursuit, $s->term, $id);
        $where = ['id' => $id->value];
        $row = $s->sql->one('sis_load_determinations', $where);
        $s->sql->update('sis_terms', ['code' => 'RENAMED'], ['id' => $s->term->value]);
        $review = $service->review($f->student, $f->pursuit, $s->term, 'Fictional later decision');
        $later = new EntityId($review['operation_id']);
        $confirm = static fn (): array => $service->confirm(
            $f->student,
            $f->pursuit,
            $s->term,
            $later,
            $review['revision'],
            $review['reason'],
            $review['review_token'],
        );
        $accepted = $confirm();
        $laterRow = $s->sql->one('sis_load_determinations', ['id' => $later->value]);
        self::assertSame('ready', $repair->load($id, false));
        self::assertSame('maintenance_required', $repair->load($id, true));
        $window = MaintenanceState::down(300, $s->clock->now());
        $s->sql->update('sis_load_determinations', ['classification_title' => 'Damaged'], $where);
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
            'pgsql' => 'SET default_transaction_read_only = on',
            'mysql' => 'SET SESSION TRANSACTION READ ONLY',
            default => 'PRAGMA query_only = ON',
        });
        $damaged = $this->fixture->facts();
        try {
            self::assertSame('needs_reconciliation', $repair->load($id, false));
        } finally {
            $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
                'pgsql' => 'SET default_transaction_read_only = off',
                'mysql' => 'SET SESSION TRANSACTION READ WRITE',
                default => 'PRAGMA query_only = OFF',
            });
        }
        self::assertSame($damaged, $this->fixture->facts());
        self::assertSame('applied', $repair->load($id, true));
        self::assertSame($row, $s->sql->one('sis_load_determinations', $where));

        $s->sql->execute('DELETE FROM sis_load_determinations WHERE id = ?', [$id->value]);
        $receipt = $s->sql->one('sis_history_operations', $where);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$id->value]);
        try {
            $repair->load($id, true);
            self::fail('Recovery accepted an absent load determination receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame([], $s->sql->rows('sis_load_determinations', $where));
        }
        $s->sql->insert('sis_history_operations', $receipt);
        $before = $this->fixture->facts();
        if ($pg) {
            $pdo->exec("CREATE FUNCTION reject_fixture_load() RETURNS trigger LANGUAGE plpgsql AS
                'BEGIN RAISE EXCEPTION ''fictional load refusal''; END'");
            $pdo->exec('CREATE TRIGGER reject_fixture_load BEFORE INSERT ON sis_load_determinations
                FOR EACH ROW EXECUTE FUNCTION reject_fixture_load()');
        } elseif ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $pdo->exec("CREATE TRIGGER reject_fixture_load BEFORE INSERT ON sis_load_determinations
                FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fictional load refusal'");
        } else {
            $pdo->exec("CREATE TRIGGER reject_fixture_load BEFORE INSERT ON sis_load_determinations
                BEGIN SELECT RAISE(ABORT, 'fictional load refusal'); END");
        }
        try {
            $repair->load($id, true);
            self::fail('Expected an injected load projection write failure.');
        } catch (PDOException) {
            self::assertSame([], $s->sql->rows('sis_load_determinations', $where));
            self::assertSame($before, $this->fixture->facts());
        } finally {
            if ($pg) {
                $pdo->exec('DROP TRIGGER reject_fixture_load ON sis_load_determinations');
                $pdo->exec('DROP FUNCTION reject_fixture_load()');
            } else {
                $pdo->exec('DROP TRIGGER reject_fixture_load');
            }
        }
        self::assertSame('applied', $repair->load($id, true));
        self::assertSame($row, $s->sql->one('sis_load_determinations', $where));
        self::assertSame('ready', $repair->load($id, true));
        self::assertSame($accepted, $confirm());
        self::assertSame($before, $this->fixture->facts());
        self::assertSame($laterRow, $s->sql->one('sis_load_determinations', ['id' => $later->value]));
        self::assertSame($current, $service->receipt($f->student, $f->pursuit, $s->term, $id));
    }

    public function testHiatusRecoveryPreservesTheAcceptedReturnAndSeparateDecisions(): void
    {
        require_once dirname(__DIR__) . '/Support/HiatusFixture.php';
        $f = $this->fixture;
        $s = $f->sis;
        $h = new \HiatusFixture($s);
        $student = $s->student()->id;
        $s->sql->update('sis_students', ['active' => 0], ['id' => $student->value]);
        $case = new \Domain\Student\StudentHiatus(
            EntityId::generate(),
            $student,
            \Domain\Student\Enum\HiatusCode::Leave,
            new DateRange(new \DateTimeImmutable('2026-08-01'), null),
        );
        $h->history->create($case, 'Fictional original leave reason');
        $returns = $h->returns();
        $review = $returns->review($student, $case->id, new \DateTimeImmutable('2026-08-10'));
        $plan = new \Domain\Student\ValueObject\HiatusReturnPlan(
            new EntityId($review['operation_id']),
            new \DateTimeImmutable($review['return_on']),
            $review['revision'],
            true,
            $review['review_token'],
        );
        $note = 'Fictional reviewed return';
        $accepted = $returns->commit($student, $case->id, $plan, $note);
        $before = $f->facts();
        $tables = [
            'sis_students', 'sis_student_hiatuses', 'sis_student_hiatus_actions', 'sis_financial_reviews',
        ];
        $snapshot = static function () use ($s, $tables): array {
            $result = [];
            foreach ($tables as $table) {
                $rows = array_column($s->sql->rows($table), null, 'id');
                ksort($rows);
                $result[$table] = $rows;
            }
            return $result;
        };
        $original = $snapshot();
        $window = MaintenanceState::up();
        $mode = $this->createStub(MaintenanceMode::class);
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $repair = new \Infrastructure\Projection\SqlHiatusRecovery(
            $s->sql,
            EventStoreFixture::history($s->connection->queryBuilder()),
            $h->repository,
            $h->ledger(),
            $h->cipher,
            $mode,
            $s->transactions,
        );
        self::assertSame('maintenance_required', $repair->run($case->id, true, 500));
        self::assertSame('ready', $repair->run($case->id, false, 500));
        $s->sql->update('sis_student_hiatuses', ['ends_on' => null, 'history_position' => null], [
            'id' => $case->id->value,
        ]);
        $s->sql->execute('DELETE FROM sis_student_hiatus_actions WHERE id = ?', [$plan->operation->value]);
        $createId = array_key_first($snapshot()['sis_student_hiatus_actions']);
        $s->sql->update('sis_student_hiatus_actions', ['encrypted_content' => 'invalid'], ['id' => $createId]);
        $damaged = $snapshot();

        $pdo = $s->connection->pdo;
        $postgres = $s->sql->driver() === 'pgsql';
        $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
            'pgsql' => 'SET default_transaction_read_only = on',
            'mysql' => 'SET SESSION TRANSACTION READ ONLY',
            default => 'PRAGMA query_only = ON',
        });
        try {
            self::assertSame('needs_reconciliation', $repair->run($case->id, false, 500));
        } finally {
            $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
                'pgsql' => 'SET default_transaction_read_only = off',
                'mysql' => 'SET SESSION TRANSACTION READ WRITE',
                default => 'PRAGMA query_only = OFF',
            });
        }
        self::assertSame($damaged, $snapshot());
        $window = MaintenanceState::down(300, $s->clock->now());

        $head = $s->sql->one('sis_history_streams', [
            'stream_type' => 'hiatus_case', 'aggregate_id' => $case->id->value,
        ]);
        $receipt = $s->sql->rows('sis_history_operations', ['stream_id' => $head['id']], 1)[0];
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$receipt['id']]);
        try {
            $repair->run($case->id, true, 500);
            self::fail('Leave recovery accepted an absent history receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame($damaged, $snapshot());
        }
        $s->sql->insert('sis_history_operations', $receipt);

        if ($postgres) {
            $pdo->exec("CREATE FUNCTION reject_fixture_hiatus() RETURNS trigger LANGUAGE plpgsql AS
                'BEGIN RAISE EXCEPTION ''fictional leave refusal''; END'");
            $pdo->exec('CREATE TRIGGER reject_fixture_hiatus BEFORE INSERT ON sis_student_hiatus_actions
                FOR EACH ROW EXECUTE FUNCTION reject_fixture_hiatus()');
        } elseif ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $pdo->exec("CREATE TRIGGER reject_fixture_hiatus BEFORE INSERT ON sis_student_hiatus_actions
                FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fictional leave refusal'");
        } else {
            $pdo->exec("CREATE TRIGGER reject_fixture_hiatus BEFORE INSERT ON sis_student_hiatus_actions
                BEGIN SELECT RAISE(ABORT, 'fictional leave refusal'); END");
        }
        try {
            $repair->run($case->id, true, 500);
            self::fail('Leave recovery committed after an action write failed.');
        } catch (PDOException) {
            self::assertSame($damaged, $snapshot());
        } finally {
            if ($postgres) {
                $pdo->exec('DROP TRIGGER reject_fixture_hiatus ON sis_student_hiatus_actions');
                $pdo->exec('DROP FUNCTION reject_fixture_hiatus()');
            } else {
                $pdo->exec('DROP TRIGGER reject_fixture_hiatus');
            }
        }

        self::assertSame('applied', $repair->run($case->id, true, 500));
        $restored = $snapshot();
        foreach ($original['sis_student_hiatus_actions'] as $id => $row) {
            $actual = $restored['sis_student_hiatus_actions'][$id]['encrypted_content'];
            self::assertTrue(\Domain\Student\Service\HiatusLedger::same(
                json_decode($h->cipher->open($row['encrypted_content']), true, flags: JSON_THROW_ON_ERROR),
                json_decode($h->cipher->open($actual), true, flags: JSON_THROW_ON_ERROR),
            ));
            $restored['sis_student_hiatus_actions'][$id]['encrypted_content'] = $row['encrypted_content'];
        }
        self::assertSame($original, $restored);
        self::assertSame('ready', $repair->run($case->id, true, 500));
        self::assertTrue(\Domain\Student\Service\HiatusLedger::same(
            $accepted,
            $returns->commit($student, $case->id, $plan, $note),
        ));
        self::assertSame($before, $f->facts());
        self::assertSame($note, $h->history->history($student, $case->id)['items'][0]['note']);
        $caseNow = $h->repository->find($case->id);
        $h->history->void($student, $case->id, EntityId::generate(), $caseNow->revision(), 'Fictional correction');
        self::assertTrue($h->repository->find($case->id)->voided);
        self::assertTrue($s->admissions->student($student)->active);
        self::assertSame('ready', $repair->run($case->id, false, 500));
    }

    public function testHiatusRecoveryLeavesUnrecordedLegacyEvidenceUntouched(): void
    {
        require_once dirname(__DIR__) . '/Support/HiatusFixture.php';
        $s = $this->fixture->sis;
        $h = new \HiatusFixture($s);
        $student = $s->student()->id;
        $legacy = new \Domain\Student\StudentHiatus(
            EntityId::generate(),
            $student,
            \Domain\Student\Enum\HiatusCode::Leave,
            new DateRange(new \DateTimeImmutable('2026-08-01')),
        );
        $h->repository->add($legacy);
        $h->repository->addAction(
            $legacy->id,
            $legacy->id,
            $s->access->actor,
            'created',
            $h->cipher->seal('Fictional retained legacy artifact'),
            '2026-08-01T08:00:00+00:00',
        );
        $prior = $h->repository->action($legacy->id);
        $operation = EntityId::generate();
        $mode = $this->createStub(MaintenanceMode::class);
        $mode->method('status')->willReturn(MaintenanceState::down(300, $s->clock->now()));
        $repair = new \Infrastructure\Projection\SqlHiatusRecovery(
            $s->sql,
            EventStoreFixture::history($s->connection->queryBuilder()),
            $h->repository,
            $h->ledger(),
            $h->cipher,
            $mode,
            $s->transactions,
        );
        self::assertSame('unrecorded', $repair->run($legacy->id, true, 500));
        $h->history->end(
            $student,
            $legacy->id,
            $operation,
            new \DateTimeImmutable('2026-08-20'),
            $legacy->revision(),
            'Fictional recorded amendment',
        );
        $s->sql->execute('DELETE FROM sis_student_hiatus_actions WHERE id = ?', [$operation->value]);
        self::assertSame('applied', $repair->run($legacy->id, true, 500));
        self::assertSame($prior, $h->repository->action($legacy->id));
        self::assertSame('2026-08-20', $h->repository->find($legacy->id)->dates->end->format('Y-m-d'));
        self::assertSame('ready', $repair->run($legacy->id, false, 500));
    }

    public function testPrimaryDesignationRepairKeepsTheLaterSelectedPursuit(): void
    {
        $f = $this->fixture;
        $s = $f->sis;
        $student = $s->student()->id;
        $records = new SqlStudentRecordRepository($s->sql);
        $primary = $s->primaryProgramService();
        $newPursuit = static function (string $code) use ($s, $student): EntityId {
            $program = EntityId::generate();
            $s->sql->insert('sis_programs', [
                'id' => $program->value, 'code' => $code, 'title' => 'Fictional additional program',
            ]);
            return $s->assignProgram($student, $program, $s->term);
        };
        $firstPursuit = $newPursuit('FIRST');
        $lastPursuit = $newPursuit('SECOND');
        $review = static function (EntityId $selection) use ($s, $student, $primary): array {
            $current = $s->admissions->student($student);
            $revision = hash('sha256', json_encode([
                $student->value, $current->personId->value, $current->programId->value,
                $current->entryTermId->value, $current->active,
            ], JSON_THROW_ON_ERROR));
            return $primary->review($student, $selection, $revision, 'Fictional recorded designation.');
        };
        $first = $review($firstPursuit);
        $firstReceipt = $primary->commit($student, $firstPursuit, $first['review_token']);
        $last = $review($lastPursuit);
        $lastReceipt = $primary->commit($student, $lastPursuit, $last['review_token']);
        $earlier = $records->assignment($firstPursuit);
        $status = $s->programStatusService();
        $closure = $status->review($student, $firstPursuit, false, hash('sha256', json_encode([
            $earlier->id->value, $student->value, $earlier->programId->value, $earlier->entryTermId->value, 'active',
        ], JSON_THROW_ON_ERROR)), 'Fictional later closure of the superseded pursuit.');
        $status->commit($student, $firstPursuit, $closure['review_token']);
        $accepted = $f->facts();

        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $history = EventStoreFixture::history($s->connection->queryBuilder());
        $repair = new SqlPrimaryProgramRecovery(
            $s->sql,
            $history,
            $s->admissions,
            $records,
            $s->primaryProgramLedger(),
            $s->programStatusLedger(),
            $mode,
            $s->transactions,
        );
        self::assertSame('maintenance_required', $repair->run($student, true, 500));
        self::assertSame('ready', $repair->run($student, false, 500));
        $s->sql->update('sis_students', ['primary_program_id' => $earlier->programId->value], [
            'id' => $student->value,
        ]);
        $s->sql->execute('DELETE FROM sis_primary_program_streams WHERE id = ?', [$student->value]);
        $damaged = $f->facts();

        $pdo = $s->connection->pdo;
        $postgres = $s->sql->driver() === 'pgsql';
        $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
            'pgsql' => 'SET default_transaction_read_only = on',
            'mysql' => 'SET SESSION TRANSACTION READ ONLY',
            default => 'PRAGMA query_only = ON',
        });
        try {
            self::assertSame('needs_reconciliation', $repair->run($student, false, 500));
        } finally {
            $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
                'pgsql' => 'SET default_transaction_read_only = off',
                'mysql' => 'SET SESSION TRANSACTION READ WRITE',
                default => 'PRAGMA query_only = OFF',
            });
        }
        self::assertSame($damaged, $f->facts());

        $window = MaintenanceState::down(300, $s->clock->now());
        $s->sql->update('sis_student_programs', ['status' => 'closed'], ['id' => $lastPursuit->value]);
        $closedTarget = $f->facts();
        self::assertSame('unsupported_target', $repair->run($student, true, 500));
        self::assertSame($closedTarget, $f->facts());
        $s->sql->update('sis_student_programs', ['status' => 'active'], ['id' => $lastPursuit->value]);

        $target = $s->sql->one('sis_history_streams', [
            'stream_type' => 'student_program_status', 'aggregate_id' => $lastPursuit->value,
        ]);
        $saved = $s->sql->rows('sis_history_operations', ['stream_id' => $target['id']], 1)[0];
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$saved['id']]);
        $missing = $f->facts();
        try {
            $repair->run($student, true, 500);
            self::fail('Primary designation repair accepted a missing target pursuit receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame($missing, $f->facts());
        }
        $s->sql->insert('sis_history_operations', $saved);

        if ($postgres) {
            $pdo->exec("CREATE FUNCTION reject_fixture_primary() RETURNS trigger LANGUAGE plpgsql AS
                'BEGIN RAISE EXCEPTION ''fictional primary refusal''; END'");
            $pdo->exec('CREATE TRIGGER reject_fixture_primary BEFORE UPDATE OF primary_program_id ON sis_students
                FOR EACH ROW EXECUTE FUNCTION reject_fixture_primary()');
        } elseif ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $pdo->exec("CREATE TRIGGER reject_fixture_primary BEFORE UPDATE ON sis_students
                FOR EACH ROW BEGIN IF NOT (NEW.primary_program_id <=> OLD.primary_program_id) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fictional primary refusal';
                END IF; END");
        } else {
            $pdo->exec("CREATE TRIGGER reject_fixture_primary BEFORE UPDATE OF primary_program_id ON sis_students
                BEGIN SELECT RAISE(ABORT, 'fictional primary refusal'); END");
        }
        try {
            try {
                $repair->run($student, true, 500);
                self::fail('Primary designation recovery committed after the pointer write failed.');
            } catch (PDOException) {
                self::assertSame($damaged, $f->facts());
            }
        } finally {
            if ($postgres) {
                $pdo->exec('DROP TRIGGER reject_fixture_primary ON sis_students');
                $pdo->exec('DROP FUNCTION reject_fixture_primary()');
            } else {
                $pdo->exec('DROP TRIGGER reject_fixture_primary');
            }
        }

        self::assertSame('applied', $repair->run($student, true, 500));
        self::assertSame($accepted, $f->facts());
        self::assertSame('ready', $repair->run($student, true, 500));
        self::assertSame($firstReceipt, $primary->commit($student, $firstPursuit, $first['review_token']));
        self::assertSame($lastReceipt, $primary->commit($student, $lastPursuit, $last['review_token']));
        self::assertSame($accepted, $f->facts());
        self::assertSame('closed', $records->assignment($firstPursuit)->status);
        $later = $newPursuit('THIRD');
        $reviewed = $review($later);
        $primary->commit($student, $later, $reviewed['review_token']);
        self::assertSame('ready', $repair->run($student, false, 500));
    }

    private function graded(int $fee = 1250, bool $post = true): array
    {
        $s = $this->fixture->sis;
        $s->gradeScale([
            ['code' => 'A', 'min_score_milli' => 90000, 'max_score_milli' => 100000,
                'points_milli' => 4000, 'passes' => true, 'counts_gpa' => true],
            ['code' => 'B', 'min_score_milli' => 80000, 'max_score_milli' => 89999,
                'points_milli' => 3000, 'passes' => true, 'counts_gpa' => true],
        ]);
        $s->sql->update(
            'users',
            ['email' => 'fictional-faculty@example.invalid'],
            ['user_id' => $s->access->actor->value]
        );
        $s->admissionsService()->createPerson($s->access->actor, 'Fictional', 'Faculty');
        $student = $s->student($s->user());
        $section = $s->section(10, $fee, faculty: $s->access->actor);
        $publication = $this->fixture->publishOffering($section);
        $enrollment = $s->service->register($student->id, $section->id, true);
        $ledger = $s->academicCredits();
        $grades = array_column($ledger->choices($student->id, $section->id, $enrollment->id)['items'], 'id', 'code');
        if ($post) {
            $review = $ledger->review($student->id, $section->id, $enrollment->id, new EntityId($grades['B']), 0);
            $ledger->commit($student->id, $section->id, $review['review_token']);
        }
        return [$student, $section, $enrollment, $grades, $publication];
    }

    public static function correctionKinds(): array
    {
        return ['grade' => [null], 'grade and academic units' => [4500]];
    }

    #[DataProvider('correctionKinds')]
    public function testIndependentGradeCorrectionsRemainAtomicAndAcceptedRepliesStayOriginal(?int $units): void
    {
        $r = $this->fixture;
        $s = $r->sis;
        [$student, $section, $enrollment, $grades, $publication] = $this->graded();
        $ledger = $s->academicCredits();
        $financial = $this->financialFacts();
        $ledger->saveGradeChangePolicy('approval', 0);
        $grade = $ledger->review(
            $student->id,
            $section->id,
            $enrollment->id,
            new EntityId($grades['A']),
            1,
            reason: 'Fictional corrected assessment and credits.',
            attemptedMilli: $units
        );
        $creditBefore = $s->sql->rows('sis_academic_credits');
        $submitted = $ledger->commit($student->id, $section->id, $grade['review_token']);
        $request = new EntityId($submitted['operation_id']);
        self::assertSame($creditBefore, $s->sql->rows('sis_academic_credits'));
        $requester = $s->access->actor;
        $readSubmission = fn(): array => $ledger->finalGradeReceipt(
            $student->id,
            $section->id,
            $enrollment->id,
            $request
        );
        self::assertSame('pending', $readSubmission()['current']['request_status']);
        $s->access->actor = $s->user();
        $approver = $s->access->actor;
        $review = $ledger->reviewGradeChange($request, 'approved', 'Fictional independent registrar approval.');
        $command = ['request' => $request->value, 'token' => $review['review_token']];
        $this->interrupted('resolve_grade', $command, 'academic.grade_change_approved');
        self::assertSame('pending', $ledger->gradeChangeRequest($request)['status']);
        $this->lostReply('resolve_grade', $command);
        $receipt = $ledger->resolveGradeChange($request, $command['token']);
        $credit = $s->sql->rows('sis_academic_credits')[0];
        self::assertSame($grades['A'], $credit['grade_id']);
        self::assertSame($units ?? 3000, (int) $credit['attempted_milli']);
        self::assertSame(($units ?? 3000) * 4, (int) $credit['grade_points_milli']);
        self::assertSame('approved', $ledger->gradeChangeRequest($request)['status']);
        self::assertSame($financial, $this->financialFacts());
        $registered = $s->transactions->run(function () use ($s, $ledger, $student, $enrollment): array {
            $s->registration->lockStudent($student->id);
            return $ledger->registrationLoadFacts(
                $enrollment,
                new \Domain\Shared\EventSourcing\HistoryReadBudget(maximumEvents: 200)
            );
        });
        self::assertSame(3000, $registered['credits_milli']);
        self::assertSame(
            $publication['section'],
            $s->sql->one('sis_enrollment_section_versions', ['id' => $enrollment->id->value])['publication_id']
        );
        $later = $ledger->review(
            $student->id,
            $section->id,
            $enrollment->id,
            new EntityId($grades['B']),
            (int) $credit['version'],
            reason: 'Fictional later assessment.'
        );
        $ledger->commit($student->id, $section->id, $later['review_token']);
        $before = $r->facts();
        $s->clock->time = $s->clock->time->modify('+1 hour');
        self::assertSame($receipt, $ledger->resolveGradeChange($request, $command['token']));
        self::assertSame($before, $r->facts());
        $s->access->actor = $requester;
        $original = $readSubmission();
        self::assertSame('requested', $original['action']);
        self::assertSame('A', $original['grade_code']);
        self::assertSame([
            'version' => $receipt['last_version'] + 1,
            'grade_code' => 'A',
            'attempted_milli' => $units ?? 3000,
            'request_status' => 'approved',
        ], $original['current']);
        $s->access->actor = $approver;
        self::assertSame('verified', new SqlAcademicProjectionVerifier(
            $s->sql,
            new SqlAcademicInputRepository($s->sql),
            $s->inputVerifier()
        )->credit(new EntityId($credit['id']))->status);
    }

    public function testEarnedCeuRecoveryPreservesExplicitZeroRevocationAndEarlyRemoval(): void
    {
        require_once dirname(__DIR__) . '/Support/EarnedCeuFixture.php';
        $s = $this->fixture->sis;
        $f = new \Tests\Support\EarnedCeuFixture(complete: false, sis: $s);
        $section = $f->offering->section->id;
        $scope = ['id' => $f->credit->value];
        $table = 'sis_academic_credit_streams';
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $expire = false;
        $checks = 0;
        $mode->method('status')->willReturnCallback(static function () use (
            &$window,
            &$expire,
            &$checks,
        ): MaintenanceState {
            return $expire && ++$checks > 1 ? MaintenanceState::up() : $window;
        });
        $repair = new \Infrastructure\Projection\SqlEarnedCeuRecovery(
            $s->sql,
            EventStoreFixture::history($s->connection->queryBuilder()),
            $s->academicCredits(),
            $s->enrollmentLedger(),
            $mode,
            $s->transactions,
        );
        self::assertSame('unrecorded', $repair->run($f->credit, false, 500));
        $zero = $f->review(0);
        $zeroReceipt = $f->confirm($zero);
        $zeroRow = $s->sql->one($table, $scope);
        $credit = $s->sql->one('sis_academic_credits', $scope);
        self::assertNull($credit['grade_id']);

        $s->sql->update($table, ['earned_ceus' => '{'], $scope);
        self::assertSame('maintenance_required', $repair->run($f->credit, true, 500));
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
            'pgsql' => 'SET default_transaction_read_only = on',
            'mysql' => 'SET SESSION TRANSACTION READ ONLY',
            default => 'PRAGMA query_only = ON',
        });
        try {
            self::assertSame('needs_reconciliation', $repair->run($f->credit, false, 500));
        } finally {
            $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
                'pgsql' => 'SET default_transaction_read_only = off',
                'mysql' => 'SET SESSION TRANSACTION READ WRITE',
                default => 'PRAGMA query_only = OFF',
            });
        }
        self::assertSame('{', $s->sql->one($table, $scope)['earned_ceus']);

        $window = MaintenanceState::down(300, $s->clock->now());
        $expire = true;
        try {
            $repair->run($f->credit, true, 500);
            self::fail('CEU projection repair committed after maintenance ended.');
        } catch (ConcurrentModificationException) {
            self::assertSame('{', $s->sql->one($table, $scope)['earned_ceus']);
        }
        $expire = false;
        self::assertSame('applied', $repair->run($f->credit, true, 500));
        self::assertSame($zeroRow, $s->sql->one($table, $scope));
        self::assertSame($credit, $s->sql->one('sis_academic_credits', $scope));
        self::assertSame(0, $f->service->view($f->student, $section, $f->enrollment)['earned_ceus']['earned_milli']);

        $f->confirm($f->review(null));
        $s->service->drop($f->student, $section);
        $removed = $s->sql->one($table, $scope);
        $before = $this->fixture->facts();
        $s->sql->update($table, ['earned_ceus' => $zeroRow['earned_ceus']], $scope);
        $receipt = $s->sql->one('sis_history_operations', ['id' => $zeroReceipt['operation_id']]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$receipt['id']]);
        try {
            $repair->run($f->credit, true, 500);
            self::fail('CEU repair accepted a missing earlier receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame($zeroRow['earned_ceus'], $s->sql->one($table, $scope)['earned_ceus']);
        }
        $s->sql->insert('sis_history_operations', $receipt);

        self::assertSame('applied', $repair->run($f->credit, true, 500));
        $s->sql->update($table, ['earned_ceus' => null], $scope);
        self::assertSame([], $f->service->records($f->student, removed: true)['items']);
        self::assertSame('needs_reconciliation', $repair->run($f->credit, false, 500));
        self::assertSame('applied', $repair->run($f->credit, true, 500));
        self::assertSame('ready', $repair->run($f->credit, true, 500));
        self::assertSame($removed, $s->sql->one($table, $scope));
        self::assertSame([], $s->sql->rows('sis_academic_credits', $scope));
        self::assertSame([], $s->sql->rows('sis_enrollments', ['id' => $f->enrollment->value]));
        self::assertSame([$f->credit->value], array_column(
            $f->service->records($f->student, removed: true)['items'],
            'id',
        ));
        self::assertNull($f->service->view($f->student, $section, $f->enrollment, true)['earned_ceus']['earned_milli']);
        self::assertSame($zeroReceipt, $f->confirm($zero));
        self::assertSame($before, $this->fixture->facts());
    }

    public function testInstitutionalCourseRecoveryPreservesTheAcceptedAwardedPublication(): void
    {
        $s = $this->fixture->sis;
        [$student, $section, $enrollment, $grades] = $this->graded();
        $original = $s->sql->one('sis_academic_credits', ['source_id' => $enrollment->id->value]);
        $credit = new EntityId($original['id']);
        $scope = ['id' => $credit->value];
        $table = 'sis_credit_course_versions';
        $openingBinding = $s->sql->one($table, $scope);
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $expire = false;
        $checks = 0;
        $mode->method('status')->willReturnCallback(static function () use (
            &$window,
            &$expire,
            &$checks,
        ): MaintenanceState {
            return $expire && ++$checks > 1 ? MaintenanceState::up() : $window;
        });
        $repair = new \Infrastructure\Projection\SqlInstitutionalCourseRecovery(
            $s->sql,
            EventStoreFixture::history($s->connection->queryBuilder()),
            $s->academicCredits(),
            $s->enrollmentLedger(),
            $mode,
            $s->transactions,
        );
        self::assertSame('ready', $repair->run($credit, false, 500));

        $target = $s->section()->courseId;
        $acceptedVersion = $s->publishCourse($target);
        $courses = $s->academicCourses();
        $review = $courses->review(
            $student->id,
            $section->id,
            $enrollment->id,
            $acceptedVersion,
            (int) $original['version'],
            '2026-08-10',
            'Fictional verified awarded-course correction.',
            $target,
        );
        $accepted = $courses->commit($student->id, $section->id, $review['review_token']);
        $expected = $s->sql->one('sis_academic_credits', $scope);
        $s->sql->update('sis_courses', ['title' => 'Fictional later catalog title'], ['id' => $target->value]);
        $later = $s->publishCourse($target);
        self::assertNotSame($acceptedVersion->value, $later->value);
        $before = $this->fixture->facts();

        $oldCourse = array_intersect_key($original, array_fill_keys(['course_id', 'course_code', 'course_title'], true));
        $s->sql->update('sis_academic_credits', $oldCourse, $scope);
        $s->sql->execute('DELETE FROM sis_credit_course_versions WHERE id = ?', [$credit->value]);
        $damaged = $s->sql->one('sis_academic_credits', $scope);
        self::assertSame('maintenance_required', $repair->run($credit, true, 500));
        $pg = $s->sql->driver() === 'pgsql';
        $pdo = $s->connection->pdo;
        $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
            'pgsql' => 'SET default_transaction_read_only = on',
            'mysql' => 'SET SESSION TRANSACTION READ ONLY',
            default => 'PRAGMA query_only = ON',
        });
        try {
            self::assertSame('needs_reconciliation', $repair->run($credit, false, 500));
        } finally {
            $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
                'pgsql' => 'SET default_transaction_read_only = off',
                'mysql' => 'SET SESSION TRANSACTION READ WRITE',
                default => 'PRAGMA query_only = OFF',
            });
        }
        self::assertSame($damaged, $s->sql->one('sis_academic_credits', $scope));
        self::assertSame([], $s->sql->rows($table, $scope));

        $window = MaintenanceState::down(300, $s->clock->now());
        $receipt = $s->sql->one('sis_history_operations', ['id' => $acceptedVersion->value]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$receipt['id']]);
        try {
            $repair->run($credit, true, 500);
            self::fail('Awarded-course recovery accepted a missing publication receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame($damaged, $s->sql->one('sis_academic_credits', $scope));
        }
        $s->sql->insert('sis_history_operations', $receipt);
        $s->sql->update('sis_academic_credits', ['grade_id' => $grades['A']], $scope);
        try {
            $repair->run($credit, true, 500);
            self::fail('Awarded-course recovery accepted unrelated grade damage.');
        } catch (CorruptHistoryException) {
            self::assertSame($grades['A'], $s->sql->one('sis_academic_credits', $scope)['grade_id']);
        }
        $s->sql->update('sis_academic_credits', ['grade_id' => $grades['B']], $scope);

        $expire = true;
        try {
            $repair->run($credit, true, 500);
            self::fail('Awarded-course recovery committed outside maintenance.');
        } catch (ConcurrentModificationException) {
            self::assertSame($damaged, $s->sql->one('sis_academic_credits', $scope));
            self::assertSame([], $s->sql->rows($table, $scope));
        }
        $expire = false;
        self::assertSame('applied', $repair->run($credit, true, 500));
        $s->sql->update($table, ['course_version_id' => $openingBinding['course_version_id']], $scope);
        self::assertSame('needs_reconciliation', $repair->run($credit, false, 500));
        self::assertSame('applied', $repair->run($credit, true, 500));
        self::assertSame('ready', $repair->run($credit, true, 500));
        self::assertSame($expected, $s->sql->one('sis_academic_credits', $scope));
        self::assertSame($acceptedVersion->value, $s->sql->one($table, $scope)['course_version_id']);
        $record = $s->academicCredits()->auditFacts($credit, $student->id);
        self::assertSame($section->courseId->value, $record['registration_course_id']);
        self::assertSame($openingBinding['course_version_id'], $record['registration_course_version_id']);
        self::assertSame($accepted, $courses->commit($student->id, $section->id, $review['review_token']));
        self::assertSame($before, $this->fixture->facts());
    }

    public function testInstitutionalPostingTermRecoveryRestoresLatestPlacementWithoutMovingRegistration(): void
    {
        $s = $this->fixture->sis;
        [$student, $section, $enrollment, $grades] = $this->graded();
        $credit = new EntityId($s->sql->one('sis_academic_credits', ['source_id' => $enrollment->id->value])['id']);
        $scope = ['id' => $credit->value];
        $originalTerm = $s->sql->one('sis_terms', ['id' => $s->term->value]);
        $dates = $s->academicDates();
        $commit = static fn (array $review): array => $dates->commitDetails(
            $student->id,
            $section->id,
            $review['review_token'],
        );
        $publish = static function (string $code, ?string $completedOn) use (
            $s,
            $originalTerm,
            $dates,
            $student,
            $section,
            $enrollment,
            $scope,
        ): array {
            $term = EntityId::generate();
            $s->sql->insert('sis_terms', array_replace($originalTerm, ['id' => $term->value, 'code' => $code]));
            return $dates->reviewDetails(
                $student->id,
                $section->id,
                $enrollment->id,
                null,
                $completedOn,
                $term,
                (int) $s->sql->one('sis_academic_credits', $scope)['version'],
                'Fictional approved posting placement.',
                '2026-08-10',
            );
        };
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $expire = false;
        $calls = 0;
        $mode->method('status')->willReturnCallback(static function () use (
            &$window,
            &$expire,
            &$calls,
        ): MaintenanceState {
            return $expire && ++$calls > 1 ? MaintenanceState::up() : $window;
        });
        $repair = new \Infrastructure\Projection\SqlInstitutionalPostingTermRecovery(
            $s->sql,
            EventStoreFixture::history($s->connection->queryBuilder()),
            $s->academicCredits(),
            $s->enrollmentLedger(),
            $mode,
            $s->transactions,
        );
        self::assertSame('unrecorded', $repair->run($credit, false, 500));
        $first = $publish('FICTIONAL-FIRST', '2026-08-03');
        $firstReceipt = $commit($first);
        $second = $publish('FICTIONAL-SECOND', '2026-08-04');
        $commit($second);
        $placement = $s->sql->one('sis_credit_posting_terms', $scope);
        $original = $s->sql->one('sis_academic_credits', $scope);
        $s->sql->update('sis_terms', ['code' => 'FICTIONAL-RENAMED'], ['id' => $placement['term_id']]);
        $before = $this->fixture->facts();
        self::assertSame('ready', $repair->run($credit, false, 500));

        $s->sql->update('sis_academic_credits', ['term_id' => $s->term->value], $scope);
        $s->sql->execute('DELETE FROM sis_credit_posting_terms WHERE id = ?', [$credit->value]);
        $damaged = $s->sql->one('sis_academic_credits', $scope);
        self::assertSame('maintenance_required', $repair->run($credit, true, 500));
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
            'pgsql' => 'SET default_transaction_read_only = on',
            'mysql' => 'SET SESSION TRANSACTION READ ONLY',
            default => 'PRAGMA query_only = ON',
        });
        try {
            self::assertSame('needs_reconciliation', $repair->run($credit, false, 500));
        } finally {
            $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
                'pgsql' => 'SET default_transaction_read_only = off',
                'mysql' => 'SET SESSION TRANSACTION READ WRITE',
                default => 'PRAGMA query_only = OFF',
            });
        }
        self::assertSame($damaged, $s->sql->one('sis_academic_credits', $scope));
        self::assertSame([], $s->sql->rows('sis_credit_posting_terms', $scope));

        $window = MaintenanceState::down(300, $s->clock->now());
        $receipt = $s->sql->one('sis_history_operations', ['id' => $first['operation_id']]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$receipt['id']]);
        try {
            $repair->run($credit, true, 500);
            self::fail('Placement recovery accepted a missing earlier correction receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame($damaged, $s->sql->one('sis_academic_credits', $scope));
        }
        $s->sql->insert('sis_history_operations', $receipt);

        $s->sql->update('sis_academic_credits', ['grade_id' => $grades['A']], $scope);
        try {
            $repair->run($credit, true, 500);
            self::fail('Placement recovery accepted damage outside the posting term.');
        } catch (CorruptHistoryException) {
            self::assertSame($grades['A'], $s->sql->one('sis_academic_credits', $scope)['grade_id']);
        }
        $s->sql->update('sis_academic_credits', ['grade_id' => $grades['B']], $scope);

        $expire = true;
        try {
            $repair->run($credit, true, 500);
            self::fail('Placement recovery committed after maintenance ended.');
        } catch (ConcurrentModificationException) {
            self::assertSame($damaged, $s->sql->one('sis_academic_credits', $scope));
            self::assertSame([], $s->sql->rows('sis_credit_posting_terms', $scope));
        }
        $expire = false;
        self::assertSame('applied', $repair->run($credit, true, 500));
        $s->sql->update('sis_credit_posting_terms', ['term_code' => 'WRONG'], $scope);
        self::assertSame('needs_reconciliation', $repair->run($credit, false, 500));
        self::assertSame('applied', $repair->run($credit, true, 500));
        self::assertSame('ready', $repair->run($credit, true, 500));
        self::assertSame($placement, $s->sql->one('sis_credit_posting_terms', $scope));
        self::assertSame($original, $s->sql->one('sis_academic_credits', $scope));
        $audit = $s->academicCredits()->auditFacts($credit, $student->id);
        self::assertSame($s->term->value, $audit['registration_term_id']);
        self::assertSame('FICTIONAL-SECOND', $audit['retained_term_code']);
        self::assertSame('2026-08-04', $audit['completed_on']);
        self::assertSame($firstReceipt, $commit($first));
        self::assertSame($before, $this->fixture->facts());
        $commit($publish('FICTIONAL-THIRD', '2026-08-05'));
        self::assertSame('ready', $repair->run($credit, false, 500));
    }

    public function testUnversionedInstitutionalGradeRecoveryVerifiesTheOriginalRetainedDefinition(): void
    {
        $s = $this->fixture->sis;
        $grade = EntityId::generate();
        $s->legacyGrade(new \Domain\Gradebook\GradeDefinition($grade, 'B', 3000, true, true));
        $s->sql->update(
            'users',
            ['email' => 'fictional-faculty@example.invalid'],
            ['user_id' => $s->access->actor->value],
        );
        $s->admissionsService()->createPerson($s->access->actor, 'Fictional', 'Faculty');
        $student = $s->student($s->user());
        $section = $s->section(fee: 0, faculty: $s->access->actor);
        $this->fixture->publishOffering($section);
        $enrollment = $s->service->register($student->id, $section->id, true);
        $ledger = $s->academicCredits();
        $review = $ledger->review($student->id, $section->id, $enrollment->id, $grade, 0);
        $receipt = $ledger->commit($student->id, $section->id, $review['review_token']);
        $table = 'sis_academic_credits';
        $expected = $s->sql->one($table, ['source_id' => $enrollment->id->value]);
        $credit = new EntityId($expected['id']);
        $scope = ['id' => $credit->value];
        $gradeScope = ['id' => $grade->value];
        self::assertNull($ledger->auditFacts($credit, $student->id)['grade']['scale_version_id']);
        $mode = $this->createStub(MaintenanceMode::class);
        $mode->method('status')->willReturn(MaintenanceState::down(300, $s->clock->now()));
        $repair = new \Infrastructure\Projection\SqlInstitutionalGradeRecovery(
            $s->sql,
            EventStoreFixture::history($s->connection->queryBuilder()),
            $ledger,
            $s->enrollmentLedger(),
            $s->gradeCatalog(),
            $mode,
            $s->transactions,
        );
        $before = $this->fixture->facts();
        $s->sql->update($table, ['grade_id' => null, 'completed_milli' => 0, 'grade_points_milli' => 0], $scope);
        $damaged = $s->sql->one($table, $scope);
        $s->sql->update('sis_grades', ['points_milli' => 3999], $gradeScope);
        try {
            $repair->run($credit, true, 500);
            self::fail('An edited legacy grade definition was accepted as the original.');
        } catch (CorruptHistoryException) {
            self::assertSame($damaged, $s->sql->one($table, $scope));
        }
        $s->sql->update('sis_grades', ['points_milli' => 3000], $gradeScope);
        self::assertSame('needs_reconciliation', $repair->run($credit, false, 500));
        self::assertSame('applied', $repair->run($credit, true, 500));
        self::assertSame($expected, $s->sql->one($table, $scope));

        $s->sql->execute('DELETE FROM sis_academic_credits WHERE id = ?', [$credit->value]);
        $legacy = $s->sql->one('sis_grades', $gradeScope);
        $s->sql->execute('DELETE FROM sis_grades WHERE id = ?', [$grade->value]);
        try {
            $repair->run($credit, true, 500, missingCredit: true);
            self::fail('Recovery invented a missing shared legacy grade definition.');
        } catch (CorruptHistoryException) {
            self::assertSame([], $s->sql->rows($table, $scope));
            self::assertSame([], $s->sql->rows('sis_grades', $gradeScope));
        }
        $s->sql->insert('sis_grades', $legacy);
        self::assertSame('applied', $repair->run($credit, true, 500, missingCredit: true));
        self::assertSame('ready', $repair->run($credit, false, 500, missingCredit: true));
        self::assertSame($expected, $s->sql->one($table, $scope));
        self::assertSame($receipt, $ledger->commit($student->id, $section->id, $review['review_token']));
        self::assertSame($before, $this->fixture->facts());
    }

    public function testMissingWithdrawnCreditRecoveryPreservesTheUnknownGrade(): void
    {
        require_once dirname(__DIR__) . '/Support/EarnedCeuFixture.php';
        $s = $this->fixture->sis;
        $f = new \Tests\Support\EarnedCeuFixture(
            complete: false,
            withdrawn: true,
            knownWithdrawalGrade: false,
            sis: $s,
        );
        $scope = ['id' => $f->credit->value];
        $table = 'sis_academic_credits';
        $expected = $s->sql->one($table, $scope);
        self::assertSame('W', $expected['status']);
        self::assertNull($expected['grade_id']);
        $before = $this->fixture->facts();
        $mode = $this->createStub(MaintenanceMode::class);
        $mode->method('status')->willReturn(MaintenanceState::down(300, $s->clock->now()));
        $ledger = $s->academicCredits();
        $repair = new \Infrastructure\Projection\SqlInstitutionalGradeRecovery(
            $s->sql,
            EventStoreFixture::history($s->connection->queryBuilder()),
            $ledger,
            $s->enrollmentLedger(),
            $s->gradeCatalog(),
            $mode,
            $s->transactions,
        );
        $s->sql->execute('DELETE FROM sis_academic_credits WHERE id = ?', [$f->credit->value]);
        self::assertSame('needs_reconciliation', $repair->run($f->credit, false, 500, missingCredit: true));
        self::assertSame([], $s->sql->rows($table, $scope));
        self::assertSame('applied', $repair->run($f->credit, true, 500, missingCredit: true));
        self::assertSame('ready', $repair->run($f->credit, true, 500, missingCredit: true));
        self::assertSame($expected, $s->sql->one($table, $scope));
        self::assertSame($before, $this->fixture->facts());

        $section = $f->offering->section->id;
        $choices = $ledger->choices($f->student, $section, $f->enrollment);
        self::assertTrue($choices['missing_withdrawal_grade']);
        $grade = new EntityId($choices['items'][0]['id']);
        $review = $ledger->review(
            $f->student,
            $section,
            $f->enrollment,
            $grade,
            (int) $expected['version'],
            reason: 'Fictional evidence for a previously unknown withdrawn grade.',
            gradeEvidence: true,
        );
        $ledger->commit($f->student, $section, $review['review_token']);
        $after = $ledger->auditFacts($f->credit, $f->student);
        self::assertSame($grade->value, $after['grade']['id']);
        self::assertSame('W', $after['credit']['status']);
        self::assertSame(0, $after['credit']['completed_milli']);
    }

    public static function ungradedCreditViews(): array
    {
        return ['active' => [false], 'late withdrawal' => [true]];
    }

    #[DataProvider('ungradedCreditViews')]
    public function testUngradedCreditViewRecoveryRestoresVerifiedGradeFields(bool $withdrawn): void
    {
        require_once dirname(__DIR__) . '/Support/EarnedCeuFixture.php';
        $s = $this->fixture->sis;
        $f = new \Tests\Support\EarnedCeuFixture(
            complete: false,
            withdrawn: $withdrawn,
            knownWithdrawalGrade: false,
            sis: $s,
        );
        $table = 'sis_academic_credits';
        $scope = ['id' => $f->credit->value];
        $expected = $s->sql->one($table, $scope);
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $ledger = $s->academicCredits();
        $repair = new \Infrastructure\Projection\SqlInstitutionalGradeRecovery(
            $s->sql,
            EventStoreFixture::history($s->connection->queryBuilder()),
            $ledger,
            $s->enrollmentLedger(),
            $s->gradeCatalog(),
            $mode,
            $s->transactions,
        );
        $grade = new EntityId($s->sql->rows('sis_grades', ['code' => 'P'], 1)[0]['id']);
        $before = $this->fixture->facts();
        $s->sql->update($table, ['grade_id' => $grade->value, 'completed_milli' => 50, 'grade_points_milli' => 50], $scope);
        $damaged = $s->sql->one($table, $scope);
        self::assertSame('unsupported_scope', $repair->run($f->credit, false, 500));
        self::assertSame('maintenance_required', $repair->run($f->credit, true, 500, ungraded: true));
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
            'pgsql' => 'SET default_transaction_read_only = on',
            'mysql' => 'SET SESSION TRANSACTION READ ONLY',
            default => 'PRAGMA query_only = ON',
        });
        try {
            self::assertSame('needs_reconciliation', $repair->run($f->credit, false, 500, ungraded: true));
        } finally {
            $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
                'pgsql' => 'SET default_transaction_read_only = off',
                'mysql' => 'SET SESSION TRANSACTION READ WRITE',
                default => 'PRAGMA query_only = OFF',
            });
        }
        self::assertSame($damaged, $s->sql->one($table, $scope));

        $window = MaintenanceState::down(300, $s->clock->now());
        $s->sql->update($table, ['attempted_milli' => 2999], $scope);
        try {
            $repair->run($f->credit, true, 500, ungraded: true);
            self::fail('Ungraded recovery accepted unrelated attempted-unit damage.');
        } catch (CorruptHistoryException) {
            self::assertSame('2999', (string) $s->sql->one($table, $scope)['attempted_milli']);
        }
        $s->sql->update($table, ['attempted_milli' => $expected['attempted_milli']], $scope);
        $receipt = $s->sql->one('sis_history_operations', ['id' => $f->credit->value]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$receipt['id']]);
        try {
            $repair->run($f->credit, true, 500, ungraded: true);
            self::fail('Ungraded recovery accepted a missing opening receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame($damaged, $s->sql->one($table, $scope));
        }
        $s->sql->insert('sis_history_operations', $receipt);
        self::assertSame('applied', $repair->run($f->credit, true, 500, ungraded: true));
        self::assertSame('ready', $repair->run($f->credit, true, 500, ungraded: true));
        self::assertSame($expected, $s->sql->one($table, $scope));
        self::assertSame($before, $this->fixture->facts());

        $section = $f->offering->section->id;
        $review = $ledger->review(
            $f->student,
            $section,
            $f->enrollment,
            $grade,
            (int) $expected['version'],
            reason: 'Fictional documented grade evidence.',
            gradeEvidence: $withdrawn,
        );
        $ledger->commit($f->student, $section, $review['review_token']);
        self::assertSame('unsupported_scope', $repair->run($f->credit, true, 500, ungraded: true));
        self::assertSame($grade->value, $s->sql->one($table, $scope)['grade_id']);
    }

    public function testMissingUngradedCreditRecoveryResumesFirstGradePosting(): void
    {
        $s = $this->fixture->sis;
        [$student, $section, $enrollment, $grades] = $this->graded(fee: 0, post: false);
        $ledger = $s->academicCredits();
        $table = 'sis_academic_credits';
        $expected = $s->sql->one($table, ['source_id' => $enrollment->id->value]);
        $credit = new EntityId($expected['id']);
        $scope = ['id' => $credit->value];
        $binding = $s->sql->one('sis_credit_course_versions', $scope);
        $mode = $this->createStub(MaintenanceMode::class);
        $mode->method('status')->willReturn(MaintenanceState::down(300, $s->clock->now()));
        $repair = new \Infrastructure\Projection\SqlInstitutionalGradeRecovery(
            $s->sql,
            EventStoreFixture::history($s->connection->queryBuilder()),
            $ledger,
            $s->enrollmentLedger(),
            $s->gradeCatalog(),
            $mode,
            $s->transactions,
        );
        $before = $this->fixture->facts();
        $s->sql->execute('DELETE FROM sis_academic_credits WHERE id = ?', [$credit->value]);
        self::assertSame('unsupported_scope', $repair->run($credit, false, 500));
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
            'pgsql' => 'SET default_transaction_read_only = on',
            'mysql' => 'SET SESSION TRANSACTION READ ONLY',
            default => 'PRAGMA query_only = ON',
        });
        try {
            self::assertSame('needs_reconciliation', $repair->run($credit, false, 500, missingCredit: true));
        } finally {
            $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
                'pgsql' => 'SET default_transaction_read_only = off',
                'mysql' => 'SET SESSION TRANSACTION READ WRITE',
                default => 'PRAGMA query_only = OFF',
            });
        }
        self::assertSame([], $s->sql->rows($table, $scope));
        $receipt = $s->sql->one('sis_history_operations', ['id' => $credit->value]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$receipt['id']]);
        try {
            $repair->run($credit, true, 500, missingCredit: true);
            self::fail('Missing ungraded-credit recovery accepted an unverified opening.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame([], $s->sql->rows($table, $scope));
        }
        $s->sql->insert('sis_history_operations', $receipt);
        self::assertSame('applied', $repair->run($credit, true, 500, missingCredit: true));
        self::assertSame('ready', $repair->run($credit, true, 500, missingCredit: true));
        self::assertSame($expected, $s->sql->one($table, $scope));
        self::assertSame($binding, $s->sql->one('sis_credit_course_versions', $scope));
        self::assertSame([], $s->sql->rows('sis_academic_updates', ['credit_id' => $credit->value]));
        self::assertSame($before, $this->fixture->facts());

        $review = $ledger->review($student->id, $section->id, $enrollment->id, new EntityId($grades['B']), 0);
        $ledger->commit($student->id, $section->id, $review['review_token']);
        self::assertSame($grades['B'], $ledger->auditFacts($credit, $student->id)['grade']['id']);
    }

    public function testMissingInstitutionalCreditRecoveryRestoresPostedGradeWithoutBillingOrNotices(): void
    {
        $s = $this->fixture->sis;
        [$student, $section, $enrollment, $grades] = $this->graded(fee: 0);
        $ledger = $s->academicCredits();
        $table = 'sis_academic_credits';
        $original = $s->sql->one($table, ['source_id' => $enrollment->id->value]);
        $credit = new EntityId($original['id']);
        $scope = ['id' => $credit->value];
        $dates = $s->academicDates();
        $term = EntityId::generate();
        $s->sql->insert('sis_terms', array_replace(
            $s->sql->one('sis_terms', ['id' => $s->term->value]),
            ['id' => $term->value, 'code' => 'FICTIONAL-POSTING'],
        ));
        $review = $dates->reviewDetails(
            $student->id,
            $section->id,
            $enrollment->id,
            null,
            '2026-08-04',
            $term,
            (int) $original['version'],
            'Fictional completed institutional course placement.',
            '2026-08-10',
        );
        $accepted = $dates->commitDetails($student->id, $section->id, $review['review_token']);
        $expected = $s->sql->one($table, $scope);
        $course = $s->sql->one('sis_credit_course_versions', $scope);
        $posting = $s->sql->one('sis_credit_posting_terms', $scope);
        $before = $this->fixture->facts();

        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $repair = new \Infrastructure\Projection\SqlInstitutionalGradeRecovery(
            $s->sql,
            EventStoreFixture::history($s->connection->queryBuilder()),
            $ledger,
            $s->enrollmentLedger(),
            $s->gradeCatalog(),
            $mode,
            $s->transactions,
        );

        self::assertSame('ready', $repair->run($credit, false, 500, missingCredit: true));
        $s->sql->execute('DELETE FROM sis_academic_credits WHERE id = ?', [$credit->value]);
        foreach ([$table, 'sis_credit_course_versions', 'sis_credit_posting_terms'] as $name) {
            self::assertSame([], $s->sql->rows($name, $scope));
        }
        self::assertSame('unsupported_scope', $repair->run($credit, false, 500));
        self::assertSame('maintenance_required', $repair->run($credit, true, 500, missingCredit: true));
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
            'pgsql' => 'SET default_transaction_read_only = on',
            'mysql' => 'SET SESSION TRANSACTION READ ONLY',
            default => 'PRAGMA query_only = ON',
        });
        try {
            self::assertSame('needs_reconciliation', $repair->run($credit, false, 500, missingCredit: true));
        } finally {
            $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
                'pgsql' => 'SET default_transaction_read_only = off',
                'mysql' => 'SET SESSION TRANSACTION READ WRITE',
                default => 'PRAGMA query_only = OFF',
            });
        }
        self::assertSame([], $s->sql->rows($table, $scope));

        $window = MaintenanceState::down(300, $s->clock->now());
        $other = EntityId::generate();
        $s->sql->insert($table, array_replace($expected, ['id' => $other->value]));
        try {
            $repair->run($credit, true, 500, missingCredit: true);
            self::fail('Missing-credit recovery accepted a competing claim on the same enrollment.');
        } catch (CorruptHistoryException) {
            self::assertSame([], $s->sql->rows($table, $scope));
        }
        $s->sql->execute('DELETE FROM sis_academic_credits WHERE id = ?', [$other->value]);

        $receipt = $s->sql->one('sis_history_operations', ['id' => $course['course_version_id']]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$receipt['id']]);
        try {
            $repair->run($credit, true, 500, missingCredit: true);
            self::fail('Missing-credit recovery accepted a missing course publication receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame([], $s->sql->rows($table, $scope));
        }
        $s->sql->insert('sis_history_operations', $receipt);

        if ($pg) {
            $pdo->exec("CREATE FUNCTION reject_fixture_missing_credit() RETURNS trigger LANGUAGE plpgsql AS
                'BEGIN RAISE EXCEPTION ''fictional posting refusal''; END'");
            $pdo->exec('CREATE TRIGGER reject_fixture_missing_credit BEFORE INSERT ON sis_credit_posting_terms
                FOR EACH ROW EXECUTE FUNCTION reject_fixture_missing_credit()');
        } elseif ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $pdo->exec("CREATE TRIGGER reject_fixture_missing_credit BEFORE INSERT ON sis_credit_posting_terms
                FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fictional posting refusal'");
        } else {
            $pdo->exec("CREATE TRIGGER reject_fixture_missing_credit BEFORE INSERT ON sis_credit_posting_terms
                BEGIN SELECT RAISE(ABORT, 'fictional posting refusal'); END");
        }
        try {
            $repair->run($credit, true, 500, missingCredit: true);
            self::fail('Missing-credit recovery committed without its posting term.');
        } catch (PDOException) {
            foreach ([$table, 'sis_credit_course_versions', 'sis_credit_posting_terms'] as $name) {
                self::assertSame([], $s->sql->rows($name, $scope));
            }
        } finally {
            if ($pg) {
                $pdo->exec('DROP TRIGGER reject_fixture_missing_credit ON sis_credit_posting_terms');
                $pdo->exec('DROP FUNCTION reject_fixture_missing_credit()');
            } else {
                $pdo->exec('DROP TRIGGER reject_fixture_missing_credit');
            }
        }

        self::assertSame('applied', $repair->run($credit, true, 500, missingCredit: true));
        self::assertSame('ready', $repair->run($credit, true, 500, missingCredit: true));
        self::assertSame($expected, $s->sql->one($table, $scope));
        self::assertSame($course, $s->sql->one('sis_credit_course_versions', $scope));
        self::assertSame($posting, $s->sql->one('sis_credit_posting_terms', $scope));
        self::assertSame($grades['B'], $ledger->auditFacts($credit, $student->id)['grade']['id']);
        self::assertSame([], $s->sql->rows('sis_academic_updates', ['credit_id' => $credit->value]));
        self::assertSame($before, $this->fixture->facts());
        self::assertSame($accepted, $dates->commitDetails($student->id, $section->id, $review['review_token']));

        $newStudent = $s->student($s->user())->id;
        $removed = $s->service->register($newStudent, $section->id)->id;
        $removedCredit = new EntityId($s->sql->one($table, ['source_id' => $removed->value])['id']);
        $s->service->drop($newStudent, $section->id);
        self::assertSame('unsupported_scope', $repair->run($removedCredit, true, 500, missingCredit: true));
        self::assertSame([], $s->sql->rows($table, ['id' => $removedCredit->value]));
    }

    public function testInstitutionalGradeUnitRecoveryUsesOnlyAcceptedAttemptedCredits(): void
    {
        $s = $this->fixture->sis;
        [$student, $section, $enrollment, $grades] = $this->graded();
        $ledger = $s->academicCredits();
        $table = 'sis_academic_credits';
        $opening = $s->sql->one($table, ['source_id' => $enrollment->id->value]);
        $credit = new EntityId($opening['id']);
        $scope = ['id' => $credit->value];
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $expire = false;
        $checks = 0;
        $mode->method('status')->willReturnCallback(static function () use (
            &$window,
            &$expire,
            &$checks,
        ): MaintenanceState {
            return $expire && ++$checks > 1 ? MaintenanceState::up() : $window;
        });
        $repair = new \Infrastructure\Projection\SqlInstitutionalGradeRecovery(
            $s->sql,
            EventStoreFixture::history($s->connection->queryBuilder()),
            $ledger,
            $s->enrollmentLedger(),
            $s->gradeCatalog(),
            $mode,
            $s->transactions,
        );
        self::assertSame('unsupported_scope', $repair->run($credit, false, 500, creditUnits: true));
        $ledger->saveGradeChangePolicy('approval', 0);
        $requester = $s->access->actor;
        $approver = $s->user();
        $request = static function (int $units) use (
            $s,
            $requester,
            $ledger,
            $student,
            $section,
            $enrollment,
            $grades,
            $scope,
        ): EntityId {
            $s->access->actor = $requester;
            $review = $ledger->review(
                $student->id,
                $section->id,
                $enrollment->id,
                new EntityId($grades['A']),
                (int) $s->sql->one('sis_academic_credits', $scope)['version'],
                reason: 'Fictional grade and attempted-unit correction.',
                attemptedMilli: $units,
            );
            return new EntityId($ledger->commit($student->id, $section->id, $review['review_token'])['operation_id']);
        };
        $review = static function (EntityId $id, string $outcome) use ($s, $approver, $ledger): array {
            $s->access->actor = $approver;
            return $ledger->reviewGradeChange($id, $outcome, 'Fictional independent decision.');
        };
        $rejected = $request(5000);
        self::assertSame('unsupported_scope', $repair->run($credit, false, 500, creditUnits: true));
        $decision = $review($rejected, 'rejected');
        $ledger->resolveGradeChange($rejected, $decision['review_token']);
        self::assertSame('unsupported_scope', $repair->run($credit, false, 500, creditUnits: true));

        $id = $request(0);
        $decision = $review($id, 'approved');
        $accepted = $ledger->resolveGradeChange($id, $decision['review_token']);
        $expected = $s->sql->one($table, $scope);
        foreach (['attempted_milli', 'completed_milli', 'grade_points_milli'] as $field) {
            self::assertSame('0', (string) $expected[$field]);
        }
        $before = $this->fixture->facts();
        $writable = ['attempted_milli' => true, 'completed_milli' => true, 'grade_points_milli' => true, 'grade_id' => true];
        $s->sql->update($table, array_intersect_key($opening, $writable), $scope);
        $damaged = $s->sql->one($table, $scope);

        try {
            $repair->run($credit, false, 500);
            self::fail('The default grade repair accepted attempted-unit damage.');
        } catch (CorruptHistoryException) {
            self::assertSame($damaged, $s->sql->one($table, $scope));
        }
        self::assertSame('maintenance_required', $repair->run($credit, true, 500, creditUnits: true));
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
            'pgsql' => 'SET default_transaction_read_only = on',
            'mysql' => 'SET SESSION TRANSACTION READ ONLY',
            default => 'PRAGMA query_only = ON',
        });
        try {
            self::assertSame('needs_reconciliation', $repair->run($credit, false, 500, creditUnits: true));
        } finally {
            $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
                'pgsql' => 'SET default_transaction_read_only = off',
                'mysql' => 'SET SESSION TRANSACTION READ WRITE',
                default => 'PRAGMA query_only = OFF',
            });
        }
        self::assertSame($damaged, $s->sql->one($table, $scope));

        $window = MaintenanceState::down(300, $s->clock->now());
        $receipt = $s->sql->one('sis_history_operations', ['id' => $id->value]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$receipt['id']]);
        try {
            $repair->run($credit, true, 500, creditUnits: true);
            self::fail('Credit-unit recovery applied without the original request receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame($damaged, $s->sql->one($table, $scope));
        }
        $s->sql->insert('sis_history_operations', $receipt);

        $expire = true;
        try {
            $repair->run($credit, true, 500, creditUnits: true);
            self::fail('Credit-unit recovery committed after maintenance ended.');
        } catch (ConcurrentModificationException) {
            self::assertSame($damaged, $s->sql->one($table, $scope));
        }
        $expire = false;
        self::assertSame('applied', $repair->run($credit, true, 500, creditUnits: true));
        self::assertSame('ready', $repair->run($credit, false, 500, creditUnits: true));
        self::assertSame($expected, $s->sql->one($table, $scope));
        $record = $ledger->auditFacts($credit, $student->id);
        self::assertSame(0, $record['credit']['attempted_milli']);
        self::assertSame($accepted, $ledger->resolveGradeChange($id, $decision['review_token']));
        self::assertSame($before, $this->fixture->facts());

        $ledger->saveGradeChangePolicy('direct', 1);
        $direct = $ledger->review(
            $student->id,
            $section->id,
            $enrollment->id,
            new EntityId($grades['B']),
            (int) $expected['version'],
            reason: 'Fictional subsequent direct correction.',
            attemptedMilli: 1750,
        );
        $ledger->commit($student->id, $section->id, $direct['review_token']);
        $latest = $s->sql->one($table, $scope);
        $s->sql->update($table, array_intersect_key($expected, $writable), $scope);
        self::assertSame('applied', $repair->run($credit, true, 500, creditUnits: true));
        self::assertSame($latest, $s->sql->one($table, $scope));
    }

    public function testInstitutionalGradeRecoveryRestoresLatestRecordedGradeWithoutReposting(): void
    {
        $s = $this->fixture->sis;
        [$student, $section, $enrollment, $grades] = $this->graded();
        $ledger = $s->academicCredits();
        $ledger->saveGradeChangePolicy('approval', 0);
        $review = $ledger->review(
            $student->id, $section->id, $enrollment->id, new EntityId($grades['A']), 1,
            reason: 'Fictional grade correction with independent approval.',
            attemptedMilli: 1500,
        );
        $request = $ledger->commit($student->id, $section->id, $review['review_token']);
        $s->access->actor = $s->user();
        $review = $ledger->reviewGradeChange(
            new EntityId($request['operation_id']),
            'approved',
            'Fictional independent approval.',
        );
        $accepted = $ledger->resolveGradeChange(new EntityId($request['operation_id']), $review['review_token']);

        $table = 'sis_academic_credits';
        $scope = ['source_id' => $enrollment->id->value];
        $original = $s->sql->one($table, $scope);
        $credit = new EntityId($original['id']);
        $before = $this->fixture->facts();
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $expire = false;
        $checks = 0;
        $mode->method('status')->willReturnCallback(static function () use (
            &$window,
            &$expire,
            &$checks,
        ): MaintenanceState {
            return $expire && ++$checks > 1 ? MaintenanceState::up() : $window;
        });
        $repair = new \Infrastructure\Projection\SqlInstitutionalGradeRecovery(
            $s->sql,
            EventStoreFixture::history($s->connection->queryBuilder()),
            $ledger,
            $s->enrollmentLedger(),
            $s->gradeCatalog(),
            $mode,
            $s->transactions,
        );
        self::assertSame('ready', $repair->run($credit, false, 500));
        self::assertSame('not_found', $repair->run(EntityId::generate(), false, 500));
        $s->sql->update($table, ['grade_id' => $grades['B'], 'completed_milli' => 0, 'grade_points_milli' => 0], $scope);
        $damaged = $s->sql->one($table, $scope);
        self::assertSame('maintenance_required', $repair->run($credit, true, 500));
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
            'pgsql' => 'SET default_transaction_read_only = on',
            'mysql' => 'SET SESSION TRANSACTION READ ONLY',
            default => 'PRAGMA query_only = ON',
        });
        try {
            self::assertSame('needs_reconciliation', $repair->run($credit, false, 500));
        } finally {
            $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
                'pgsql' => 'SET default_transaction_read_only = off',
                'mysql' => 'SET SESSION TRANSACTION READ WRITE',
                default => 'PRAGMA query_only = OFF',
            });
        }
        self::assertSame($damaged, $s->sql->one($table, $scope));

        $window = MaintenanceState::down(300, $s->clock->now());
        $s->sql->update($table, ['attempted_milli' => 1800], $scope);
        try {
            $repair->run($credit, true, 500);
            self::fail('The grade repair overwrote unrelated attempted-credit damage.');
        } catch (CorruptHistoryException) {
            self::assertSame('1800', (string) $s->sql->one($table, $scope)['attempted_milli']);
        }
        $s->sql->update($table, ['attempted_milli' => $original['attempted_milli']], $scope);

        $grade = $s->sql->one('sis_grades', ['id' => $grades['A']]);
        $receipt = $s->sql->one('sis_history_operations', ['id' => $grade['scale_version_id']]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$receipt['id']]);
        try {
            $repair->run($credit, true, 500);
            self::fail('The grade repair accepted an unverified grading publication receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame($damaged, $s->sql->one($table, $scope));
        }
        $s->sql->insert('sis_history_operations', $receipt);

        $expire = true;
        try {
            $repair->run($credit, true, 500);
            self::fail('The grade repair committed after maintenance was lifted.');
        } catch (ConcurrentModificationException) {
            self::assertSame($damaged, $s->sql->one($table, $scope));
        }
        $expire = false;
        self::assertSame('applied', $repair->run($credit, true, 500));
        self::assertSame($original, $s->sql->one($table, $scope));
        self::assertSame('ready', $repair->run($credit, true, 500));
        self::assertSame($accepted, $ledger->resolveGradeChange(
            new EntityId($request['operation_id']),
            $review['review_token'],
        ));
        self::assertSame($before, $this->fixture->facts());
    }

    public function testGradingScaleRecoveryRetainsHistoricalGradesAndProgramInheritance(): void
    {
        $s = $this->fixture->sis;
        [, , , $postedGrades] = $this->graded();
        $service = $s->gradingScales();
        $original = $service->resolve();
        $originalVersion = new EntityId($original['version_id']);
        $definition = $original['definition']['grades'];
        $definition[0]['points_milli'] = 4500;
        $latest = $s->gradeScale($definition);
        $programReceipt = $s->gradeScale($definition, $s->program);
        $inherited = $service->review(
            $s->program,
            null,
            'Fictional return to institutional grading.',
            $service->view($s->program)['revision'],
        );
        $inheritReceipt = $service->commit($s->program, $inherited['review_token']);

        $globalId = \Domain\Gradebook\Service\GradingScaleService::GLOBAL_ID;
        $global = ['id' => $globalId];
        $programScope = ['id' => $s->program->value];
        $scales = 'sis_grading_scales';
        $grades = 'sis_grades';
        $gradeRow = ['id' => $postedGrades['B']];
        $missing = \Domain\Gradebook\ValueObject\PublishedGradeId::forVersion(
            new EntityId($latest['operation_id']),
            'B',
        );
        $oldGrade = $s->sql->one($grades, $gradeRow);
        $programScale = $s->sql->one($scales, $programScope);
        $globalScale = $s->sql->one($scales, $global);
        $expected = $service->resolve();
        $before = $this->fixture->facts();
        $sqlState = static function () use ($s, $scales, $grades): array {
            $scaleRows = array_column($s->sql->rows($scales), null, 'id');
            $gradeRows = array_column($s->sql->rows($grades), null, 'id');
            ksort($scaleRows);
            ksort($gradeRows);
            return [$scaleRows, $gradeRows];
        };
        $originalState = $sqlState();

        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $expire = false;
        $checks = 0;
        $mode->method('status')->willReturnCallback(static function () use (&$window, &$expire, &$checks) {
            return $expire && ++$checks > 1 ? MaintenanceState::up() : $window;
        });
        $repair = new \Infrastructure\Projection\SqlGradingScaleRecovery(
            $s->sql,
            EventStoreFixture::history($s->connection->queryBuilder()),
            $mode,
            $s->transactions,
        );
        self::assertSame('ready', $repair->run(null, false, 500));
        self::assertSame('ready', $repair->run($s->program, false, 500));

        $s->sql->update($grades, ['points_milli' => 1, 'ordinal' => 88], $gradeRow);
        $s->sql->update($scales, ['version_id' => $originalVersion->value, 'position' => 1], $global);
        $s->sql->execute('DELETE FROM sis_grades WHERE id = ?', [$missing->value]);
        $damaged = $sqlState();
        self::assertSame('maintenance_required', $repair->run(null, true, 500));
        $pg = $s->sql->driver() === 'pgsql';
        $pdo = $s->connection->pdo;
        $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
            'pgsql' => 'SET default_transaction_read_only = on',
            'mysql' => 'SET SESSION TRANSACTION READ ONLY',
            default => 'PRAGMA query_only = ON',
        });
        try {
            self::assertSame('needs_reconciliation', $repair->run(null, false, 500));
        } finally {
            $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
                'pgsql' => 'SET default_transaction_read_only = off',
                'mysql' => 'SET SESSION TRANSACTION READ WRITE',
                default => 'PRAGMA query_only = OFF',
            });
        }
        self::assertSame($damaged, $sqlState());

        $window = MaintenanceState::down(300, $s->clock->now());
        $receipt = $s->sql->one('sis_history_operations', ['id' => $originalVersion->value]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$receipt['id']]);
        try {
            $repair->run(null, true, 500);
            self::fail('Grading recovery accepted a missing original receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame($damaged, $sqlState());
        }
        $s->sql->insert('sis_history_operations', $receipt);

        $s->sql->update($grades, ['scale_id' => $s->program->value], $gradeRow);
        try {
            $repair->run(null, true, 500);
            self::fail('Grading recovery took over a competing grade route.');
        } catch (CorruptHistoryException) {
            self::assertSame($s->program->value, $s->sql->one($grades, $gradeRow)['scale_id']);
        }
        $s->sql->update($grades, ['scale_id' => $globalId], $gradeRow);
        $expire = true;
        try {
            $repair->run(null, true, 500);
            self::fail('Grading recovery committed after its maintenance window changed.');
        } catch (ConcurrentModificationException) {
            self::assertSame($damaged, $sqlState());
            self::assertSame($before, $this->fixture->facts());
        }
        $expire = false;
        self::assertSame('applied', $repair->run(null, true, 500));
        self::assertSame($originalState, $sqlState());
        self::assertSame($oldGrade, $s->sql->one($grades, $gradeRow));
        self::assertSame($globalScale, $s->sql->one($scales, $global));
        self::assertSame($expected, $service->resolve());

        $s->sql->execute('DELETE FROM sis_grades WHERE scale_id = ?', [$s->program->value]);
        $s->sql->execute('DELETE FROM sis_grading_scales WHERE id = ?', [$s->program->value]);
        self::assertSame('needs_reconciliation', $repair->run($s->program, false, 500));
        self::assertSame('applied', $repair->run($s->program, true, 500));
        self::assertSame('ready', $repair->run($s->program, true, 500));
        self::assertSame($programScale, $s->sql->one($scales, $programScope));
        self::assertSame($expected, $service->resolve($s->program));
        self::assertSame($programReceipt['operation_id'], $service->publication(
            $s->program,
            new EntityId($programReceipt['operation_id']),
        )['version_id']);
        self::assertSame($inheritReceipt, $service->commit($s->program, $inherited['review_token']));
        self::assertSame($originalState, $sqlState());
        self::assertSame($before, $this->fixture->facts());
        $s->gradeScale($definition, $s->program);
        self::assertSame('ready', $repair->run($s->program, false, 500));
    }

    public function testGradeChangePolicyRecoveryRestoresApprovalAndVerifiesEarlierReceipts(): void
    {
        $s = $this->fixture->sis;
        $this->graded();
        $ledger = $s->academicCredits();
        $table = 'sis_grade_change_policy';
        $scope = ['id' => \Domain\AcademicRecord\Repository\GradeChangeRepository::POLICY_ID];
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $repair = new \Infrastructure\Projection\SqlGradeChangePolicyRecovery(
            $s->sql,
            EventStoreFixture::history($s->connection->queryBuilder()),
            $mode,
            $s->transactions,
        );
        $s->sql->update($table, ['mode' => 'approval', 'revision' => 7], $scope);
        self::assertSame('unrecorded', $repair->run(false, 500));
        self::assertSame(['mode' => 'approval', 'revision' => 7], $ledger->gradeChangePolicy());
        $ledger->saveGradeChangePolicy('direct', 7);
        $ledger->saveGradeChangePolicy('approval', 8);
        $expected = $s->sql->one($table, $scope);
        $facts = $this->fixture->facts();
        $s->sql->update($table, ['mode' => 'direct'], $scope);
        try {
            $ledger->gradeChangePolicy();
            self::fail('A changed row silently replaced the recorded approval policy.');
        } catch (CorruptHistoryException) {
            self::assertSame('direct', $s->sql->one($table, $scope)['mode']);
        }
        self::assertSame('maintenance_required', $repair->run(true, 500));
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
            'pgsql' => 'SET default_transaction_read_only = on',
            'mysql' => 'SET SESSION TRANSACTION READ ONLY',
            default => 'PRAGMA query_only = ON',
        });
        try {
            self::assertSame('needs_reconciliation', $repair->run(false, 500));
        } finally {
            $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
                'pgsql' => 'SET default_transaction_read_only = off',
                'mysql' => 'SET SESSION TRANSACTION READ WRITE',
                default => 'PRAGMA query_only = OFF',
            });
        }
        self::assertSame('direct', $s->sql->one($table, $scope)['mode']);

        $window = MaintenanceState::down(300, $s->clock->now());
        $stream = \Domain\AcademicRecord\GradeChangePolicy::stream();
        $history = EventStoreFixture::history($s->connection->queryBuilder());
        $first = $history->page($stream)->events[0];
        $receipt = $s->sql->one('sis_history_operations', ['id' => $first->operation->value]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$receipt['id']]);
        try {
            $repair->run(true, 500);
            self::fail('Policy recovery accepted a missing earlier publication receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame('direct', $s->sql->one($table, $scope)['mode']);
        }
        $s->sql->insert('sis_history_operations', $receipt);
        self::assertSame('applied', $repair->run(true, 500));
        $s->sql->execute('DELETE FROM sis_grade_change_policy WHERE id = ?', [$scope['id']]);
        self::assertSame('applied', $repair->run(true, 500));
        self::assertSame('ready', $repair->run(false, 500));
        self::assertSame($expected, $s->sql->one($table, $scope));
        self::assertSame($facts, $this->fixture->facts());
        $audit = $this->createStub(\Domain\Audit\Repository\AuditTrail::class);
        $audit->method('record')->willThrowException(new \RuntimeException('Fictional policy audit failure.'));
        try {
            $s->academicCredits($audit)->saveGradeChangePolicy('direct', 9);
            self::fail('A failed audit committed a grade-change policy publication.');
        } catch (\RuntimeException $failure) {
            self::assertSame('Fictional policy audit failure.', $failure->getMessage());
            self::assertSame($expected, $s->sql->one($table, $scope));
            self::assertSame($facts, $this->fixture->facts());
        }
        self::assertSame(['mode' => 'direct', 'revision' => 10], $ledger->saveGradeChangePolicy('direct', 9));
    }

    public function testStandingBundleRecoveryVerifiesPolicyAndEarlierDecisionReceipts(): void
    {
        $s = $this->fixture->sis;
        $student = $s->student()->id;
        $pursuit = $s->workPursuits()->activePursuit($student);
        $standing = $s->standingService();
        $definition = $standing->saveDefinition(
            null, 'GOOD', 'Fictional standing', true, null, EntityId::generate(),
        );
        $row = ['id' => EntityId::generate()->value, 'definition_id' => $definition['id'],
            'code' => $definition['code'], 'title' => $definition['title'], 'starts_on' => '2026-08-01',
            'ends_on' => null, 'policy_reference' => 'Fictional reviewed standing'];
        $commit = static fn (array $review): array => $standing->commit(
            $student, $pursuit, new EntityId($review['operation_id']), $review['rows'],
            $review['revision'], $review['reason'], $review['review_token'], $review['historical_evidence'],
        );
        $set = static fn (array $rows): array => $standing->review(
            $student, $pursuit, $rows, $standing->view($student, $pursuit)['revision'], 'Fictional standing decision.',
        );
        $first = $set([$row]);
        $original = $commit($first);
        $row['ends_on'] = '2026-09-01';
        $commit($set([$row]));
        $policy = $s->standingPolicies();
        $publish = static function () use ($policy): array {
            $current = $policy->view();
            $r = $policy->review($current['rules'], $current['version'], 'Fictional standing policy.');
            return $policy->publish(new EntityId($r['publication_id']), $r['rules'], $r['version'], $r['reason'],
                $r['review_token']);
        };
        $olderPolicy = $publish();
        $last = $publish();
        $olderReference = new EntityId($olderPolicy['publication_id']);
        $olderPublication = $policy->publicationReceipt($olderReference);
        self::assertSame($olderPolicy['version'], $olderPublication['version']);
        self::assertSame($last['version'], $olderPublication['current']['version']);
        $policyKey = ['id' => \Domain\Student\StandingProposalPolicy::ID];
        $standingKey = ['pursuit_id' => $pursuit->value];
        $expected = $standing->view($student, $pursuit);
        $before = $this->fixture->facts();
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $history = EventStoreFixture::history($s->connection->queryBuilder());
        $policyRepair = new \Infrastructure\Projection\SqlStandingPolicyRecovery(
            $s->sql, $history, $mode, $s->transactions,
        );
        $standingRepair = new \Infrastructure\Projection\SqlStandingReconciliation(
            $s->sql, $history, new SqlStudentRecordRepository($s->sql),
            new \Infrastructure\Persistence\Repository\SqlStudentStandingRepository($s->sql),
            $s->standingLedger(), $mode, $s->transactions,
        );
        $s->sql->execute('DELETE FROM sis_standing_proposal_policy_state WHERE id = ?', [$policyKey['id']]);
        $s->sql->execute('DELETE FROM sis_student_standing WHERE pursuit_id = ?', [$pursuit->value]);
        self::assertSame('maintenance_required', $policyRepair->run(true, 500));
        self::assertSame('maintenance_required', $standingRepair->run($pursuit, true, 500));
        $this->fixture->withReadOnlyConnection(static function () use ($policyRepair, $standingRepair, $pursuit): void {
            self::assertSame('needs_reconciliation', $policyRepair->run(false, 500));
            self::assertSame('needs_reconciliation', $standingRepair->run($pursuit, false, 500));
        });
        $window = MaintenanceState::down(300, $s->clock->now());
        $receipt = $s->sql->one('sis_history_operations', ['id' => $first['operation_id']]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$receipt['id']]);
        try {
            $standingRepair->run($pursuit, true, 500);
            self::fail('Standing recovery accepted a missing earlier receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame([], $s->sql->rows('sis_student_standing', $standingKey));
        }
        $s->sql->insert('sis_history_operations', $receipt);
        self::assertSame('applied', $policyRepair->run(true, 500));
        $s->sql->update('sis_standing_proposal_policy_state', ['version' => 1], $policyKey);
        self::assertSame('applied', $policyRepair->run(true, 500));
        self::assertSame('applied', $standingRepair->run($pursuit, true, 500));
        self::assertSame('ready', $policyRepair->run(false, 500));
        self::assertSame('ready', $standingRepair->run($pursuit, false, 500));
        self::assertSame($last['publication_id'], $policy->view()['publication_id']);
        self::assertSame($before, $this->fixture->facts());
        self::assertSame($olderPublication, $policy->publicationReceipt($olderReference));
        self::assertSame($expected, $standing->view($student, $pursuit));
        self::assertSame($original, $commit($first));
    }

    public function testGradeComparisonPolicyRecoveryRestoresOnlyTheVerifiedCheckpoint(): void
    {
        $s = $this->fixture->sis;
        $this->graded();
        $service = $s->comparisonPolicies();
        $table = 'sis_grade_comparison_policy_state';
        $scope = ['id' => \Domain\Gradebook\GradeComparisonPolicy::ID];
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $expireOnCommit = false;
        $calls = 0;
        $mode->method('status')->willReturnCallback(static function () use (
            &$window,
            &$expireOnCommit,
            &$calls,
        ): MaintenanceState {
            return $expireOnCommit && ++$calls > 1 ? MaintenanceState::up() : $window;
        });
        $repair = new \Infrastructure\Projection\SqlGradeComparisonPolicyRecovery(
            $s->sql,
            EventStoreFixture::history($s->connection->queryBuilder()),
            $mode,
            $s->transactions,
        );
        self::assertSame('unrecorded', $repair->run(false, 500));
        $s->sql->execute("DELETE FROM $table WHERE id = ?", [$scope['id']]);
        try {
            $repair->run(false, 500);
            self::fail('Recovery assumed defaults without a checkpoint or journal.');
        } catch (CorruptHistoryException) {
            self::assertSame([], $s->sql->rows($table, $scope));
        }
        $s->sql->insert($table, $scope + ['version' => 0]);

        $publish = static fn (array $review): array => $service->publish(
            new EntityId($review['publication_id']),
            $review['rules'],
            $review['version'],
            $review['reason'],
            $review['review_token'],
        );
        $default = \Domain\Gradebook\ValueObject\CourseworkGradePolicy::DEFAULT;
        $rounded = ['rounding' => 'half_up', 'decimal_places' => 0, 'cap_at_hundred' => true];
        $first = $service->review($default, 0, 'Fictional initial reviewed policy.');
        $originalReceipt = $publish($first);
        $second = $service->review($rounded, 1, 'Fictional subsequent reviewed policy.');
        $publish($second);
        $expected = $service->view();
        $before = $this->fixture->facts();

        $s->sql->update($table, ['version' => 1], $scope);
        self::assertSame('maintenance_required', $repair->run(true, 500));
        try {
            $service->view();
            self::fail('A stale checkpoint exposed an inconsistent policy.');
        } catch (ConcurrentModificationException) {
            self::assertSame('1', (string) $s->sql->one($table, $scope)['version']);
        }
        $pg = $s->sql->driver() === 'pgsql';
        $pdo = $s->connection->pdo;
        $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
            'pgsql' => 'SET default_transaction_read_only = on',
            'mysql' => 'SET SESSION TRANSACTION READ ONLY',
            default => 'PRAGMA query_only = ON',
        });
        try {
            self::assertSame('needs_reconciliation', $repair->run(false, 500));
        } finally {
            $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
                'pgsql' => 'SET default_transaction_read_only = off',
                'mysql' => 'SET SESSION TRANSACTION READ WRITE',
                default => 'PRAGMA query_only = OFF',
            });
        }

        $window = MaintenanceState::down(300, $s->clock->now());
        try {
            $repair->run(true, 1);
            self::fail('Recovery exceeded its replay budget.');
        } catch (\Domain\Shared\EventSourcing\HistoryReadLimitException) {
            self::assertSame('1', (string) $s->sql->one($table, $scope)['version']);
        }
        $stream = $s->sql->one('sis_history_streams', ['stream_type' => 'grade_comparison_policy']);
        $streamKey = ['id' => $stream['id']];
        $s->sql->update('sis_history_streams', ['aggregate_id' => EntityId::generate()->value], $streamKey);
        $s->sql->update($table, ['version' => 0], $scope);
        try {
            $repair->run(false, 500);
            self::fail('Recovery mistook a displaced journal for an unpublished policy.');
        } catch (CorruptHistoryException) {
            self::assertSame('0', (string) $s->sql->one($table, $scope)['version']);
        }
        $s->sql->update('sis_history_streams', ['aggregate_id' => $stream['aggregate_id']], $streamKey);
        $s->sql->update($table, ['version' => 1], $scope);
        $receipt = $s->sql->one('sis_history_operations', ['id' => $first['publication_id']]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$receipt['id']]);
        try {
            $repair->run(true, 500);
            self::fail('Recovery applied without the earlier authenticated receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame('1', (string) $s->sql->one($table, $scope)['version']);
        }
        $s->sql->insert('sis_history_operations', $receipt);

        $expireOnCommit = true;
        try {
            $repair->run(true, 500);
            self::fail('Recovery committed after the maintenance window changed.');
        } catch (ConcurrentModificationException) {
            self::assertSame('1', (string) $s->sql->one($table, $scope)['version']);
            self::assertSame($before, $this->fixture->facts());
        }
        $expireOnCommit = false;
        self::assertSame('applied', $repair->run(true, 500));
        self::assertSame($expected, $service->view());
        $s->sql->execute("DELETE FROM $table WHERE id = ?", [$scope['id']]);
        self::assertSame('needs_reconciliation', $repair->run(false, 500));
        self::assertSame([], $s->sql->rows($table, $scope));
        self::assertSame('applied', $repair->run(true, 500));
        self::assertSame('ready', $repair->run(true, 500));
        self::assertSame($originalReceipt, $publish($first));
        self::assertSame($expected, $service->view());
        self::assertSame($before, $this->fixture->facts());

        $third = $service->review($default, 2, 'Fictional new publication after recovery.');
        self::assertSame(3, $publish($third)['version']);
        self::assertSame('ready', $repair->run(false, 500));
    }

    public function testGradeCertificationRecoveryRestoresSummariesWithoutRecertifyingGrades(): void
    {
        $s = $this->fixture->sis;
        [$student, $section, $enrollment, $grades] = $this->graded();
        $service = $s->gradeCertifications();
        $confirm = static fn (array $review): array => $service->confirm(
            $section->id,
            new EntityId($review['operation_id']),
            $review['revision'],
            $review['expected_version'],
            $review['reason'],
            $review['acknowledged_history_gaps'],
            $review['review_token'],
        );
        $first = $service->review($section->id, 'Fictional original class certification.', true);
        $firstReceipt = $confirm($first);
        $credit = $s->academicCredits();
        $correction = $credit->review(
            $student->id, $section->id, $enrollment->id, new EntityId($grades['A']), 1,
            reason: 'Fictional grade correction after certification.',
        );
        $credit->commit($student->id, $section->id, $correction['review_token']);
        $second = $service->review($section->id, 'Fictional later class certification.', true);
        $confirm($second);
        $table = 'sis_grade_certification_views';
        $scope = ['section_id' => $section->id->value];
        $snapshot = static function () use ($s, $table, $scope): array {
            $rows = array_column($s->sql->rows($table, $scope), null, 'id');
            ksort($rows);
            return $rows;
        };
        $original = $snapshot();
        self::assertCount(2, $original);
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $repair = new \Infrastructure\Projection\SqlGradeCertificationRecovery(
            $s->sql, EventStoreFixture::history($s->connection->queryBuilder()),
            $s->registration, $mode, $s->transactions,
        );
        self::assertSame('maintenance_required', $repair->run($section->id, true, 500));
        self::assertSame('ready', $repair->run($section->id, false, 500));

        $s->sql->execute('DELETE FROM sis_grade_certification_views WHERE id = ?', [$first['operation_id']]);
        $s->sql->update($table, ['student_count' => 999, 'source_hash' => str_repeat('0', 64)], [
            'id' => $second['operation_id'],
        ]);
        $damaged = $snapshot();
        $window = MaintenanceState::down(300, $s->clock->now());
        $pg = $s->sql->driver() === 'pgsql';
        $pdo = $s->connection->pdo;
        $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
            'pgsql' => 'SET default_transaction_read_only = on',
            'mysql' => 'SET SESSION TRANSACTION READ ONLY',
            default => 'PRAGMA query_only = ON',
        });
        try {
            self::assertSame('needs_reconciliation', $repair->run($section->id, false, 500));
        } finally {
            $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
                'pgsql' => 'SET default_transaction_read_only = off',
                'mysql' => 'SET SESSION TRANSACTION READ WRITE',
                default => 'PRAGMA query_only = OFF',
            });
        }
        self::assertSame($damaged, $snapshot());

        $receipt = $s->sql->one('sis_history_operations', ['id' => $first['operation_id']]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$receipt['id']]);
        try {
            $repair->run($section->id, true, 500);
            self::fail('Certification recovery accepted a missing original receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame($damaged, $snapshot());
        }
        $s->sql->insert('sis_history_operations', $receipt);
        $other = $s->section();
        $s->sql->insert($table, array_replace($original[$first['operation_id']], ['section_id' => $other->id->value]));
        try {
            $repair->run($section->id, true, 500);
            self::fail('Certification recovery overwrote a competing section route.');
        } catch (CorruptHistoryException) {
            self::assertSame($other->id->value, $s->sql->one($table, ['id' => $first['operation_id']])['section_id']);
        }
        $s->sql->execute('DELETE FROM sis_grade_certification_views WHERE id = ?', [$first['operation_id']]);

        if ($pg) {
            $pdo->exec("CREATE FUNCTION reject_fixture_certification() RETURNS trigger LANGUAGE plpgsql AS
                'BEGIN RAISE EXCEPTION ''fictional certification refusal''; END'");
            $pdo->exec('CREATE TRIGGER reject_fixture_certification BEFORE UPDATE ON sis_grade_certification_views
                FOR EACH ROW EXECUTE FUNCTION reject_fixture_certification()');
        } elseif ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $pdo->exec("CREATE TRIGGER reject_fixture_certification BEFORE UPDATE ON sis_grade_certification_views
                FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fictional certification refusal'");
        } else {
            $pdo->exec("CREATE TRIGGER reject_fixture_certification BEFORE UPDATE ON sis_grade_certification_views
                BEGIN SELECT RAISE(ABORT, 'fictional certification refusal'); END");
        }
        // Leave the fixture's other section intact and compare every retained business fact after recovery.
        $before = $this->fixture->facts();
        try {
            $repair->run($section->id, true, 500);
            self::fail('Certification recovery committed a partial summary rebuild.');
        } catch (PDOException) {
            self::assertSame($damaged, $snapshot());
            self::assertSame($before, $this->fixture->facts());
        } finally {
            if ($pg) {
                $pdo->exec('DROP TRIGGER reject_fixture_certification ON sis_grade_certification_views');
                $pdo->exec('DROP FUNCTION reject_fixture_certification()');
            } else {
                $pdo->exec('DROP TRIGGER reject_fixture_certification');
            }
        }
        self::assertSame('applied', $repair->run($section->id, true, 500));
        self::assertSame('ready', $repair->run($section->id, true, 500));
        self::assertSame($original, $snapshot());
        self::assertSame($firstReceipt, $confirm($first));
        self::assertSame($before, $this->fixture->facts());
        self::assertSame('B', $service->detail($section->id, new EntityId($first['operation_id']))['rows'][0]['grade_code']);
        self::assertSame('A', $service->detail($section->id, new EntityId($second['operation_id']))['rows'][0]['grade_code']);
        $next = $service->review($section->id, 'Fictional follow-up after recovery.', true);
        $confirm($next);
        self::assertSame('ready', $repair->run($section->id, false, 500));
    }

    public function testInstitutionalGradeChangeRecoveryPreservesResolvedAndPendingDecisions(): void
    {
        $r = $this->fixture;
        $s = $r->sis;
        [$student, $section, $enrollment, $grades] = $this->graded();
        $ledger = $s->academicCredits();
        $requester = $s->access->actor;
        $approver = $s->user();
        $ledger->saveGradeChangePolicy('approval', 0);
        $review = $ledger->review(
            $student->id, $section->id, $enrollment->id, new EntityId($grades['A']), 1,
            reason: 'Fictional corrected assessment and units.', attemptedMilli: 4500,
        );
        $request = new EntityId($ledger->commit($student->id, $section->id, $review['review_token'])['operation_id']);
        $s->access->actor = $approver;
        $approval = $ledger->reviewGradeChange($request, 'approved', 'Fictional independent registrar approval.');
        $approved = $ledger->resolveGradeChange($request, $approval['review_token']);
        $credit = new EntityId($s->sql->one('sis_academic_credits', ['source_id' => $enrollment->id->value])['id']);
        $s->access->actor = $requester;
        $later = $ledger->review(
            $student->id, $section->id, $enrollment->id, new EntityId($grades['B']), 2,
            reason: 'Fictional later review.',
        );
        $pending = new EntityId($ledger->commit($student->id, $section->id, $later['review_token'])['operation_id']);
        $originalApproved = $ledger->gradeChangeRequest($request);
        $originalPending = $ledger->gradeChangeRequest($pending);
        $otherFacts = static function () use ($r): array {
            $data = $r->facts();
            unset($data['sis_grade_change_requests']);
            return $data;
        };
        $accepted = $otherFacts();

        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $repair = new \Infrastructure\Projection\SqlInstitutionalGradeChangeRecovery(
            $s->sql,
            EventStoreFixture::history($s->connection->queryBuilder()),
            $ledger,
            $s->enrollmentLedger(),
            new \Infrastructure\Persistence\Repository\SqlGradeChangeRepository($s->sql, $s->dropCipher),
            $mode,
            $s->transactions,
        );
        self::assertSame('ready', $repair->run($credit, false, 500));
        self::assertSame('maintenance_required', $repair->run($credit, true, 500));
        $window = MaintenanceState::down(300, $s->clock->now());
        $table = 'sis_grade_change_requests';
        $s->sql->execute('DELETE FROM sis_grade_change_requests WHERE id = ?', [$request->value]);
        $s->sql->update($table, ['details' => 'invalid', 'status' => 'rejected'], ['id' => $pending->value]);
        $damaged = $r->facts();
        $pg = $s->sql->driver() === 'pgsql';
        $pdo = $s->connection->pdo;
        $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
            'pgsql' => 'SET default_transaction_read_only = on',
            'mysql' => 'SET SESSION TRANSACTION READ ONLY',
            default => 'PRAGMA query_only = ON',
        });
        try {
            self::assertSame('needs_reconciliation', $repair->run($credit, false, 500));
        } finally {
            $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
                'pgsql' => 'SET default_transaction_read_only = off',
                'mysql' => 'SET SESSION TRANSACTION READ WRITE',
                default => 'PRAGMA query_only = OFF',
            });
        }
        self::assertSame($damaged, $r->facts());

        $receipt = $s->sql->one('sis_history_operations', ['id' => $approved['operation_id']]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$receipt['id']]);
        try {
            $repair->run($credit, true, 500);
            self::fail('Recovery accepted an unverified original approval receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame([], $s->sql->rows($table, ['id' => $request->value]));
        }
        $s->sql->insert('sis_history_operations', $receipt);
        $conflict = $s->sql->one($table, ['id' => $pending->value]);
        $conflict['id'] = EntityId::generate()->value;
        $s->sql->insert($table, $conflict);
        try {
            $repair->run($credit, true, 500);
            self::fail('Recovery accepted an unexplained request row.');
        } catch (CorruptHistoryException) {
            self::assertSame($conflict, $s->sql->one($table, ['id' => $conflict['id']]));
        }
        $s->sql->execute('DELETE FROM sis_grade_change_requests WHERE id = ?', [$conflict['id']]);

        if ($pg) {
            $pdo->exec("CREATE FUNCTION reject_fixture_grade_request() RETURNS trigger LANGUAGE plpgsql AS
                'BEGIN RAISE EXCEPTION ''fictional request refusal''; END'");
            $pdo->exec('CREATE TRIGGER reject_fixture_grade_request BEFORE UPDATE ON sis_grade_change_requests
                FOR EACH ROW EXECUTE FUNCTION reject_fixture_grade_request()');
        } elseif ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $pdo->exec("CREATE TRIGGER reject_fixture_grade_request BEFORE UPDATE ON sis_grade_change_requests
                FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fictional request refusal'");
        } else {
            $pdo->exec("CREATE TRIGGER reject_fixture_grade_request BEFORE UPDATE ON sis_grade_change_requests
                BEGIN SELECT RAISE(ABORT, 'fictional request refusal'); END");
        }
        try {
            $repair->run($credit, true, 500);
            self::fail('Recovery committed a partial request rebuild.');
        } catch (PDOException) {
            self::assertSame($damaged, $r->facts());
        } finally {
            if ($pg) {
                $pdo->exec('DROP TRIGGER reject_fixture_grade_request ON sis_grade_change_requests');
                $pdo->exec('DROP FUNCTION reject_fixture_grade_request()');
            } else {
                $pdo->exec('DROP TRIGGER reject_fixture_grade_request');
            }
        }

        self::assertSame('applied', $repair->run($credit, true, 500));
        self::assertSame('ready', $repair->run($credit, false, 500));
        self::assertSame($accepted, $otherFacts());
        self::assertEquals($originalApproved, $ledger->gradeChangeRequest($request));
        self::assertEquals($originalPending, $ledger->gradeChangeRequest($pending));
        $read = $otherFacts();
        $s->access->actor = $approver;
        self::assertSame($approved, $ledger->resolveGradeChange($request, $approval['review_token']));
        self::assertSame($read, $otherFacts());
        $next = $ledger->reviewGradeChange($pending, 'rejected', 'Fictional independent rejection after recovery.');
        $ledger->resolveGradeChange($pending, $next['review_token']);
        self::assertSame('rejected', $ledger->gradeChangeRequest($pending)['status']);
        self::assertSame($grades['A'], $s->sql->one('sis_academic_credits', ['id' => $credit->value])['grade_id']);
    }

    public function testInstitutionalAttributionRecoveryDoesNotReinstateAnEarlyRemovedAttempt(): void
    {
        $s = $this->fixture->sis;
        $student = $s->student()->id;
        $section = $s->section();
        $enrollment = $s->service->register($student, $section->id);
        $credit = new EntityId($s->sql->one('sis_academic_credits', ['source_id' => $enrollment->id->value])['id']);
        $s->dropService()->drop($student, $section->id);
        self::assertSame([], $s->sql->rows('sis_academic_credits', ['id' => $credit->value]));
        self::assertSame([], $s->sql->rows('sis_enrollments', ['id' => $enrollment->id->value]));
        $before = $this->fixture->facts();
        $mode = $this->createStub(MaintenanceMode::class);
        $mode->method('status')->willReturn(MaintenanceState::down(300, $s->clock->now()));
        $repair = new \Infrastructure\Projection\SqlInstitutionalAttributionRecovery(
            $s->sql, EventStoreFixture::history($s->connection->queryBuilder()),
            $s->academicCredits(), $s->enrollmentLedger(), $mode, $s->transactions,
        );
        $s->sql->execute('DELETE FROM sis_work_pursuit_scopes WHERE id = ?', [$credit->value]);
        self::assertSame('needs_reconciliation', $repair->run($credit, false, 500));
        self::assertSame('applied', $repair->run($credit, true, 500));
        self::assertSame('ready', $repair->run($credit, false, 500));
        self::assertSame($before, $this->fixture->facts());
    }

    public function testInstitutionalAttributionRecoveryPreservesGradesAndTheLaterReuseRevocation(): void
    {
        $s = $this->fixture->sis;
        $this->prepareTransferSourceView($s);
        $student = $s->student()->id;
        $section = $s->section(faculty: $s->access->actor);
        $enrollment = $s->service->register($student, $section->id);
        $credit = new EntityId($s->sql->one('sis_academic_credits', ['source_id' => $enrollment->id->value])['id']);
        $s->legacyGrade(new \Domain\Gradebook\GradeDefinition(EntityId::generate(), 'P', 0, true, false));
        $grade = $s->gradeCatalog()->byCode('P', $student);
        $gradeReview = $s->academicCredits()->review(
            $student, $section->id, $enrollment->id, new EntityId($grade['id']), 0,
        );
        $s->academicCredits()->commit($student, $section->id, $gradeReview['review_token']);
        $program = EntityId::generate();
        $s->sql->insert('sis_programs', [
            'id' => $program->value, 'code' => 'INST.REUSE', 'title' => 'Fictional receiving pursuit',
        ]);
        $target = $s->assignProgram($student, $program, $s->term);
        $service = $s->workPursuits();
        $approval = $service->reviewReuse($student, $target, [$credit->value], 'Fictional recorded reuse approval.');
        $approved = $service->commitReuse($student, $approval['review_token']);
        $key = ['id' => $credit->value];
        $table = 'sis_work_pursuit_scopes';
        $stale = $s->sql->one($table, $key);
        $review = $service->review($student, $credit, $target, 'revoke_reuse', 'Fictional later revocation.');
        $revoked = $service->commit($student, $credit, $review['review_token']);
        $expected = $s->workPursuitLedger()->load($credit)->projection();
        self::assertSame([], $expected['reuse']);

        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $history = EventStoreFixture::history($s->connection->queryBuilder());
        $repair = new \Infrastructure\Projection\SqlInstitutionalAttributionRecovery(
            $s->sql, $history, $s->academicCredits(), $s->enrollmentLedger(), $mode, $s->transactions,
        );
        self::assertSame('maintenance_required', $repair->run($credit, true, 500));
        self::assertSame('ready', $repair->run($credit, false, 500));
        $window = MaintenanceState::down(300, $s->clock->now());
        $foreign = $s->student($s->user())->id;
        $s->sql->update($table, ['student_id' => $foreign->value], $key);
        try {
            $repair->run($credit, true, 500);
            self::fail('Institutional attribution recovery overrode conflicting ownership.');
        } catch (CorruptHistoryException) {
            self::assertSame($foreign->value, $s->sql->one($table, $key)['student_id']);
        }
        $s->sql->update($table, ['student_id' => $student->value], $key);
        $before = $this->fixture->facts();
        $s->sql->update($table, ['projection_json' => $stale['projection_json'], 'version' => $stale['version']], $key);
        $damaged = $this->fixture->facts();
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
            'pgsql' => 'SET default_transaction_read_only = on',
            'mysql' => 'SET SESSION TRANSACTION READ ONLY',
            default => 'PRAGMA query_only = ON',
        });
        try {
            self::assertSame('needs_reconciliation', $repair->run($credit, false, 500));
        } finally {
            $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
                'pgsql' => 'SET default_transaction_read_only = off',
                'mysql' => 'SET SESSION TRANSACTION READ WRITE',
                default => 'PRAGMA query_only = OFF',
            });
        }
        self::assertSame($damaged, $this->fixture->facts());

        $receiptKey = ['id' => $credit->value];
        $receipt = $s->sql->one('sis_history_operations', $receiptKey);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$credit->value]);
        try {
            $repair->run($credit, true, 500);
            self::fail('Institutional attribution recovery accepted a missing academic receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame($stale, $s->sql->one($table, $key));
        }
        $s->sql->insert('sis_history_operations', $receipt);

        $calls = 0;
        $changing = $this->createStub(MaintenanceMode::class);
        $changing->method('status')->willReturnCallback(static function () use (&$calls, $window): MaintenanceState {
            return ++$calls === 1 ? $window : MaintenanceState::up();
        });
        $interrupted = new \Infrastructure\Projection\SqlInstitutionalAttributionRecovery(
            $s->sql, $history, $s->academicCredits(), $s->enrollmentLedger(), $changing, $s->transactions,
        );
        try {
            $interrupted->run($credit, true, 500);
            self::fail('Institutional attribution recovery committed after maintenance changed.');
        } catch (ConcurrentModificationException) {
            self::assertSame($damaged, $this->fixture->facts());
        }

        self::assertSame('applied', $repair->run($credit, true, 500));
        self::assertSame($before, $this->fixture->facts());
        $s->sql->execute('DELETE FROM sis_work_pursuit_scopes WHERE id = ?', [$credit->value]);
        self::assertSame('applied', $repair->run($credit, true, 500));
        self::assertSame($expected, $s->workPursuitLedger()->load($credit)->projection());
        self::assertSame($approved, $service->commitReuse($student, $approval['review_token']));
        self::assertSame($revoked, $service->commit($student, $credit, $review['review_token']));
        self::assertSame($before, $this->fixture->facts());
        $next = $service->review(
            $student, $credit, $target, 'approve_reuse', 'Fictional fresh reuse approval after repair.',
        );
        $service->commit($student, $credit, $next['review_token']);
        self::assertSame('ready', $repair->run($credit, false, 500));
    }

    public function testTransferAttributionRecoveryPreservesLaterReuseRevocationAndOriginalOwner(): void
    {
        require_once dirname(__DIR__) . '/Support/TransferAwardFixture.php';
        $s = $this->fixture->sis;
        $this->prepareTransferSourceView($s);
        $t = new \TransferAwardFixture($s, $s->dropCipher);
        $program = EntityId::generate();
        $s->sql->insert('sis_programs', [
            'id' => $program->value, 'code' => 'RECOV.REUSE', 'title' => 'Fictional receiving pursuit',
        ]);
        $target = $s->assignProgram($t->student, $program, $s->term);
        $service = $s->workPursuits();
        $review = $service->reviewReuse(
            $t->student, $target, [$t->credit->value], 'Fictional recorded reuse approval.',
        );
        $approved = $service->commitReuse($t->student, $review['review_token']);
        $table = 'sis_work_pursuit_scopes';
        $key = ['id' => $t->credit->value];
        $stale = $s->sql->one($table, $key);
        $revoke = $service->review(
            $t->student, $t->credit, $target, 'revoke_reuse', 'Fictional later revocation.',
        );
        $revoked = $service->commit($t->student, $t->credit, $revoke['review_token']);
        $expected = new \Infrastructure\Persistence\Repository\SqlWorkPursuitRepository($s->sql)
            ->projection($t->credit);
        self::assertSame([], $expected['reuse']);
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $history = EventStoreFixture::history($s->connection->queryBuilder());
        $repair = new \Infrastructure\Projection\SqlTransferRoutingRecovery(
            $s->sql, $history, $s->transferCredits(), $mode, $s->transactions,
        );
        self::assertSame('maintenance_required', $repair->run($t->award, true, 500, repairAttribution: true));
        self::assertSame('ready', $repair->run($t->award, false, 500, repairAttribution: true));
        $window = MaintenanceState::down(300, $s->clock->now());
        $foreign = $s->student($s->user())->id;
        $s->sql->update($table, ['student_id' => $foreign->value], $key);
        try {
            $repair->run($t->award, true, 500, repairAttribution: true);
            self::fail('Attribution recovery reassigned a conflicting student route.');
        } catch (CorruptHistoryException) {
            self::assertSame($foreign->value, $s->sql->one($table, $key)['student_id']);
        }
        $s->sql->update($table, ['student_id' => $t->student->value], $key);
        $accepted = $this->fixture->facts();
        $s->sql->update($table, ['projection_json' => $stale['projection_json'], 'version' => $stale['version']], $key);
        $damaged = $this->fixture->facts();
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
            'pgsql' => 'SET default_transaction_read_only = on',
            'mysql' => 'SET SESSION TRANSACTION READ ONLY',
            default => 'PRAGMA query_only = ON',
        });
        try {
            self::assertSame('needs_reconciliation', $repair->run($t->award, false, 500, repairAttribution: true));
        } finally {
            $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
                'pgsql' => 'SET default_transaction_read_only = off',
                'mysql' => 'SET SESSION TRANSACTION READ WRITE',
                default => 'PRAGMA query_only = OFF',
            });
        }
        self::assertSame($damaged, $this->fixture->facts());

        $receiptId = $revoked['operation_id'];
        $receipt = $s->sql->one('sis_history_operations', ['id' => $receiptId]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$receiptId]);
        try {
            $repair->run($t->award, true, 500, repairAttribution: true);
            self::fail('Attribution recovery accepted a missing revocation receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame($stale, $s->sql->one($table, $key));
        }
        $s->sql->insert('sis_history_operations', $receipt);

        $checks = 0;
        $changing = $this->createStub(MaintenanceMode::class);
        $changing->method('status')->willReturnCallback(
            static function () use (&$checks, $window): MaintenanceState {
                return ++$checks === 1 ? $window : MaintenanceState::up();
            },
        );
        $interrupted = new \Infrastructure\Projection\SqlTransferRoutingRecovery(
            $s->sql, $history, $s->transferCredits(), $changing, $s->transactions,
        );
        try {
            $interrupted->run($t->award, true, 500, repairAttribution: true);
            self::fail('Attribution recovery committed after maintenance changed.');
        } catch (ConcurrentModificationException) {
            self::assertSame($damaged, $this->fixture->facts());
        }
        self::assertSame('applied', $repair->run($t->award, true, 500, repairAttribution: true));
        $s->sql->execute('DELETE FROM sis_work_pursuit_scopes WHERE id = ?', [$t->credit->value]);
        self::assertSame('applied', $repair->run($t->award, true, 500, repairAttribution: true));
        self::assertSame('ready', $repair->run($t->award, false, 500, repairAttribution: true));
        $projection = new \Infrastructure\Persistence\Repository\SqlWorkPursuitRepository($s->sql)
            ->projection($t->credit);
        self::assertSame($expected, $projection);
        self::assertSame($approved, $service->commitReuse($t->student, $review['review_token']));
        self::assertSame($revoked, $service->commit($t->student, $t->credit, $revoke['review_token']));
        self::assertSame($accepted, $this->fixture->facts());
        $fresh = $service->review(
            $t->student, $t->credit, $target, 'approve_reuse', 'Fictional subsequent reviewed approval.',
        );
        $service->commit($t->student, $t->credit, $fresh['review_token']);
        self::assertSame('ready', $repair->run($t->award, false, 500, repairAttribution: true));
    }

    public function testTransferCourseBindingRecoveryRestoresTheAcceptedReplacementPublication(): void
    {
        require_once dirname(__DIR__) . '/Support/TransferAwardFixture.php';
        $s = $this->fixture->sis;
        $this->prepareTransferSourceView($s);
        $t = new \TransferAwardFixture($s, $s->dropCipher);
        $course = $s->section(20, 0)->courseId;
        $s->sql->update('sis_courses', ['code' => 'RECOV.220', 'title' => 'Fictional receiving course'], [
            'id' => $course->value,
        ]);
        $publication = $s->publishCourse($course);
        $courses = $t->courses();
        $review = $courses->review(
            $t->student,
            $t->award,
            $publication,
            0,
            '2026-08-10',
            'Fictional accepted course replacement.',
            $course,
        );
        $accepted = $courses->commit($t->student, $t->award, $review['review_token']);
        $s->sql->update('sis_courses', ['title' => 'Fictional later publication'], ['id' => $course->value]);
        $later = $s->publishCourse($course);
        $key = ['id' => $t->credit->value];
        $table = 'sis_credit_course_versions';
        $before = $this->fixture->facts();
        $expected = $s->sql->one($table, $key);
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $repair = new \Infrastructure\Projection\SqlTransferRoutingRecovery(
            $s->sql, EventStoreFixture::history($s->connection->queryBuilder()), $s->transferCredits(),
            $mode, $s->transactions,
        );
        self::assertSame('maintenance_required', $repair->run($t->award, true, 500, repairCourseBinding: true));
        self::assertSame('ready', $repair->run($t->award, false, 500, repairCourseBinding: true));
        $window = MaintenanceState::down(300, $s->clock->now());
        self::assertSame('unrecorded', $repair->run(EntityId::generate(), true, 500, repairCourseBinding: true));
        $s->sql->update($table, ['course_version_id' => $t->courseVersion->value], $key);
        $damaged = $this->fixture->facts();
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
            'pgsql' => 'SET default_transaction_read_only = on',
            'mysql' => 'SET SESSION TRANSACTION READ ONLY',
            default => 'PRAGMA query_only = ON',
        });
        try {
            self::assertSame('needs_reconciliation', $repair->run($t->award, false, 500, repairCourseBinding: true));
        } finally {
            $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
                'pgsql' => 'SET default_transaction_read_only = off',
                'mysql' => 'SET SESSION TRANSACTION READ WRITE',
                default => 'PRAGMA query_only = OFF',
            });
        }
        self::assertSame($damaged, $this->fixture->facts());
        self::assertSame('applied', $repair->run($t->award, true, 500, repairCourseBinding: true));
        self::assertSame($expected, $s->sql->one($table, $key));

        $s->sql->execute('DELETE FROM sis_credit_course_versions WHERE id = ?', [$t->credit->value]);
        $receipt = $s->sql->one('sis_history_operations', ['id' => $publication->value]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$publication->value]);
        try {
            $repair->run($t->award, true, 500, repairCourseBinding: true);
            self::fail('Course binding recovery accepted missing publication evidence.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame([], $s->sql->rows($table, $key));
        }
        $s->sql->insert('sis_history_operations', $receipt);
        $versionKey = ['id' => $publication->value];
        $retainedCourse = $s->sql->one('sis_course_versions', $versionKey);
        $s->sql->update('sis_course_versions', ['title' => 'Fictional damaged definition'], $versionKey);
        try {
            $repair->run($t->award, true, 500, repairCourseBinding: true);
            self::fail('Course binding recovery accepted a damaged retained definition.');
        } catch (CorruptHistoryException) {
            self::assertSame([], $s->sql->rows($table, $key));
        }
        $s->sql->update('sis_course_versions', ['title' => $retainedCourse['title']], $versionKey);

        $changing = $this->createStub(MaintenanceMode::class);
        $checks = 0;
        $changing->method('status')->willReturnCallback(
            static function () use (&$checks, $window): MaintenanceState {
                return ++$checks === 1 ? $window : MaintenanceState::up();
            },
        );
        $interrupted = new \Infrastructure\Projection\SqlTransferRoutingRecovery(
            $s->sql, EventStoreFixture::history($s->connection->queryBuilder()), $s->transferCredits(),
            $changing, $s->transactions,
        );
        try {
            $interrupted->run($t->award, true, 500, repairCourseBinding: true);
            self::fail('A changed maintenance window did not roll back the binding.');
        } catch (ConcurrentModificationException) {
            self::assertSame([], $s->sql->rows($table, $key));
        }

        self::assertSame('applied', $repair->run($t->award, true, 500, repairCourseBinding: true));
        self::assertSame('ready', $repair->run($t->award, false, 500, repairCourseBinding: true));
        self::assertSame($publication->value, $s->sql->one($table, $key)['course_version_id']);
        self::assertSame($accepted, $courses->commit($t->student, $t->award, $review['review_token']));
        self::assertSame($before, $this->fixture->facts());
        $next = $courses->review(
            $t->student, $t->award, $later, 1, '2026-08-10', 'Fictional authorized later course selection.',
        );
        $courses->commit($t->student, $t->award, $next['review_token']);
        self::assertSame($later->value, $s->sql->one($table, $key)['course_version_id']);
        self::assertSame('ready', $repair->run($t->award, false, 500, repairCourseBinding: true));
    }

    public function testTransferFactRecoveryRestoresMissingRowsAndRetainedCourseBinding(): void
    {
        require_once dirname(__DIR__) . '/Support/TransferAwardFixture.php';
        $r = $this->fixture;
        $s = $r->sis;
        $this->prepareTransferSourceView($s);
        $t = new \TransferAwardFixture($s, $s->dropCipher);
        $mode = $this->createStub(MaintenanceMode::class);
        $mode->method('status')->willReturn(MaintenanceState::down(300, $s->clock->now()));
        $repair = new \Infrastructure\Projection\SqlTransferRoutingRecovery(
            $s->sql, EventStoreFixture::history($s->connection->queryBuilder()), $s->transferCredits(),
            $mode, $s->transactions,
        );
        $credit = $s->sql->one('sis_academic_credits', ['id' => $t->credit->value]);
        $award = $s->sql->one('sis_transfer_awards', ['id' => $t->award->value]);
        foreach (['sis_transfer_awards', 'sis_academic_credits'] as $table) {
            $id = $table === 'sis_transfer_awards' ? $t->award->value : $t->credit->value;
            $s->sql->execute('DELETE FROM ' . $s->sql->quote($table) . ' WHERE id = ?', [$id]);
        }
        $without = $r->facts();
        self::assertSame('needs_reconciliation', $repair->run($t->award, false, 500, repairFacts: true));
        self::assertSame($without, $r->facts());
        self::assertSame('applied', $repair->run($t->award, true, 500, repairFacts: true));
        self::assertSame($credit, $s->sql->one('sis_academic_credits', ['id' => $t->credit->value]));
        self::assertSame($award, $s->sql->one('sis_transfer_awards', ['id' => $t->award->value]));
        self::assertSame(
            $t->courseVersion->value,
            $s->sql->one('sis_credit_course_versions', ['id' => $t->credit->value])['course_version_id'],
        );
        self::assertSame('ready', $repair->run($t->award, false, 500, repairFacts: true));
    }

    public function testTransferCorrectionReceiptRecoveryRestoresHistoryAndOriginalRetries(): void
    {
        require_once dirname(__DIR__) . '/Support/TransferAwardFixture.php';
        $s = $this->fixture->sis;
        $this->prepareTransferSourceView($s);
        $t = new \TransferAwardFixture($s, $s->dropCipher);
        $service = new AcademicRecoveryServices($s)->transfers();
        $commits = [];
        $table = 'sis_transfer_award_changes';
        foreach ([
            new AwardChange('amend', 4500, 'B', 'Fictional correction.'),
            new AwardChange('void', null, null, 'Fictional void.'),
            new AwardChange('reinstate', 4500, 'B', 'Fictional reinstatement.'),
        ] as $change) {
            $review = $service->preview($t->student, $t->award, $change);
            $op = new EntityId($review['operation_id']);
            $confirm = static fn (): array => $service->confirm(
                $t->student, $t->award, $op, $change, $review['revision'], $review['review_token'],
            );
            $accepted = $confirm();
            $commits[] = [$op->value, $accepted, $confirm, $s->sql->one($table, ['id' => $op->value])];
        }
        $expectedHistory = $service->history($t->student, $t->award);
        $before = $this->fixture->facts();
        $first = $commits[0][0];
        $second = $commits[1][0];
        $third = $commits[2][0];
        $s->sql->execute('DELETE FROM sis_transfer_award_changes WHERE id = ?', [$first]);
        $s->sql->update($table, ['encrypted_content' => 'damaged'], ['id' => $second]);
        $s->sql->update($table, ['created_at' => '2021-01-01T00:00:00+00:00'], ['id' => $third]);
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $repair = new \Infrastructure\Projection\SqlTransferRoutingRecovery(
            $s->sql, EventStoreFixture::history($s->connection->queryBuilder()), $s->transferCredits(),
            $mode, $s->transactions,
        );
        $run = static fn (bool $apply): string => $repair->run(
            $t->award, $apply, 500, repairCorrectionReceipts: true,
        );
        self::assertSame('maintenance_required', $run(true));
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
            'pgsql' => 'SET default_transaction_read_only = on',
            'mysql' => 'SET SESSION TRANSACTION READ ONLY',
            default => 'PRAGMA query_only = ON',
        });
        try {
            self::assertSame('needs_reconciliation', $run(false));
            self::assertSame([], $s->sql->rows($table, ['id' => $first]));
        } finally {
            $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
                'pgsql' => 'SET default_transaction_read_only = off',
                'mysql' => 'SET SESSION TRANSACTION READ WRITE',
                default => 'PRAGMA query_only = OFF',
            });
        }
        $window = MaintenanceState::down(300, $s->clock->now());
        $receipt = $s->sql->one('sis_history_operations', ['id' => $third]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$third]);
        try {
            $run(true);
            self::fail('Correction receipt recovery accepted missing operation evidence.');
        } catch (\Domain\Shared\EventSourcing\HistoryVerificationFailedException) {
            self::assertSame([], $s->sql->rows($table, ['id' => $first]));
            self::assertSame('damaged', $s->sql->one($table, ['id' => $second])['encrypted_content']);
        }
        $s->sql->insert('sis_history_operations', $receipt);
        self::assertSame('applied', $run(true));
        self::assertSame('ready', $run(true));
        self::assertSame($before, $this->fixture->facts());
        self::assertSame($expectedHistory, $service->history($t->student, $t->award));
        foreach ($commits as [$op, $accepted, $confirm, $row]) {
            self::assertSame($row, $s->sql->one($table, ['id' => $op]));
            self::assertSame($accepted, $confirm());
        }
    }

    public function testTransferFactRecoveryRepairsDamagedRowsAndPreservesTheLaterVoid(): void
    {
        require_once dirname(__DIR__) . '/Support/TransferAwardFixture.php';
        $r = $this->fixture;
        $s = $r->sis;
        $this->prepareTransferSourceView($s);
        $t = new \TransferAwardFixture($s, $s->dropCipher);
        $service = new AcademicRecoveryServices($s)->transfers();
        $change = new AwardChange('amend', 4500, 'B', 'Fictional retained correction.');
        $amend = $service->preview($t->student, $t->award, $change);
        $commit = static fn (array $review, AwardChange $request): array => $service->confirm(
            $t->student,
            $t->award,
            new EntityId($review['operation_id']),
            $request,
            $review['revision'],
            $review['review_token'],
        );
        $accepted = $commit($amend, $change);
        $void = new AwardChange('void', null, null, 'Fictional later void.');
        $commit($service->preview($t->student, $t->award, $void), $void);
        $awardKey = ['id' => $t->award->value];
        $creditKey = ['id' => $t->credit->value];
        $before = $r->facts();
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::down(300, $s->clock->now());
        $mode->method('status')->willReturn($window);
        $repair = new \Infrastructure\Projection\SqlTransferRoutingRecovery(
            $s->sql, EventStoreFixture::history($s->connection->queryBuilder()), $s->transferCredits(),
            $mode, $s->transactions,
        );
        $s->sql->update('sis_transfer_awards', ['completed_on' => '2026-03-03'], $awardKey);
        $s->sql->update('sis_academic_credits', ['status' => 'A', 'completed_milli' => 3000], $creditKey);
        $damaged = $r->facts();
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
            'pgsql' => 'SET default_transaction_read_only = on',
            'mysql' => 'SET SESSION TRANSACTION READ ONLY',
            default => 'PRAGMA query_only = ON',
        });
        try {
            self::assertSame('needs_reconciliation', $repair->run($t->award, false, 500, repairFacts: true));
        } finally {
            $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
                'pgsql' => 'SET default_transaction_read_only = off',
                'mysql' => 'SET SESSION TRANSACTION READ WRITE',
                default => 'PRAGMA query_only = OFF',
            });
        }
        self::assertSame($damaged, $r->facts());
        try {
            $repair->run($t->award, true, 500);
            self::fail('Route-only repair accepted damaged award facts.');
        } catch (CorruptHistoryException) {
            self::assertSame($damaged, $r->facts());
        }

        if ($pg) {
            $pdo->exec("CREATE FUNCTION reject_transfer_facts() RETURNS trigger LANGUAGE plpgsql AS
                'BEGIN RAISE EXCEPTION ''fictional award refusal''; END'");
            $pdo->exec('CREATE TRIGGER reject_transfer_facts BEFORE UPDATE ON sis_transfer_awards
                FOR EACH ROW EXECUTE FUNCTION reject_transfer_facts()');
        } elseif ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $pdo->exec("CREATE TRIGGER reject_transfer_facts BEFORE UPDATE ON sis_transfer_awards
                FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fictional award refusal'");
        } else {
            $pdo->exec("CREATE TRIGGER reject_transfer_facts BEFORE UPDATE ON sis_transfer_awards
                BEGIN SELECT RAISE(ABORT, 'fictional award refusal'); END");
        }
        try {
            $repair->run($t->award, true, 500, repairFacts: true);
            self::fail('Transfer recovery committed a partial credit repair.');
        } catch (PDOException) {
            self::assertSame($damaged, $r->facts());
        } finally {
            if ($pg) {
                $pdo->exec('DROP TRIGGER reject_transfer_facts ON sis_transfer_awards');
                $pdo->exec('DROP FUNCTION reject_transfer_facts()');
            } else {
                $pdo->exec('DROP TRIGGER reject_transfer_facts');
            }
        }
        self::assertSame('applied', $repair->run($t->award, true, 500, repairFacts: true));
        self::assertSame($before, $r->facts());
        self::assertSame('V', $s->sql->one('sis_academic_credits', $creditKey)['status']);
        self::assertSame($accepted, $commit($amend, $change));
        self::assertSame('ready', $repair->run($t->award, false, 500, repairFacts: true));
        $reinstate = new AwardChange('reinstate', 4500, 'B', 'Fictional reviewed reinstatement after repair.');
        $commit($service->preview($t->student, $t->award, $reinstate), $reinstate);
        self::assertSame('A', $s->sql->one('sis_academic_credits', $creditKey)['status']);
    }

    public function testTransferRoutingRecoveryPreservesSameInstitutionLineage(): void
    {
        require_once dirname(__DIR__) . '/Support/GraduationFixture.php';
        $s = $this->fixture->sis;
        $this->prepareTransferSourceView($s);
        $g = new \Tests\Support\GraduationFixture(sis: $s);
        $g->confirm($g->review());
        $g->confirm($g->review('confer'));
        $student = $g->curriculum->student;
        $program = EntityId::generate();
        $target = EntityId::generate();
        $s->sql->insert('sis_programs', [
            'id' => $program->value, 'code' => 'RECOV.NEXT', 'title' => 'Fictional receiving degree',
        ]);
        new SqlStudentRecordRepository($s->sql)->addAssignment(
            new \Domain\Student\StudentProgram($target, $student, $program, $s->term),
        );
        $source = $s->sql->rows('sis_academic_credits', ['student_id' => $student->value], 1)[0];
        $course = new EntityId($source['course_id']);
        $service = $s->internalTransfers();
        $review = $service->review($student, $target, 'grant', [
            'source_credit_id' => $source['id'], 'course_id' => $course->value,
            'course_version_id' => $s->publishCourse($course)->value, 'term_id' => $s->term->value,
            'credits_milli' => 3000, 'grade_code' => 'A',
        ], 'Fictional reviewed internal award.');
        $confirm = static fn (): array => $service->confirm(
            $student,
            $target,
            new EntityId($review['operation_id']),
            $review['action'],
            $review['request'],
            $review['reason'],
            $review['revision'],
            $review['review_token'],
        );
        $receipt = $confirm();
        $lineage = $s->sql->rows('sis_internal_transfer_awards')[0];
        $award = new EntityId($lineage['id']);
        $mode = $this->createStub(MaintenanceMode::class);
        $mode->method('status')->willReturn(MaintenanceState::down(300, $s->clock->now()));
        $repair = new \Infrastructure\Projection\SqlTransferRoutingRecovery(
            $s->sql,
            EventStoreFixture::history($s->connection->queryBuilder()),
            $s->transferCredits(),
            $mode,
            $s->transactions,
        );
        $before = $this->fixture->facts();
        $s->sql->execute('DELETE FROM sis_transfer_credit_streams WHERE id = ?', [$award->value]);
        self::assertSame('needs_reconciliation', $repair->run($award, false, 500));
        $s->sql->update('sis_internal_transfer_awards', ['lineage_hash' => str_repeat('0', 64)], ['id' => $award->value]);
        try {
            $repair->run($award, true, 500);
            self::fail('Recovery accepted conflicting same-institution lineage.');
        } catch (CorruptHistoryException) {
            self::assertSame([], $s->sql->rows('sis_transfer_credit_streams', ['id' => $award->value]));
        }
        self::assertSame('applied', $repair->run($award, true, 500, repairFacts: true));
        self::assertSame('ready', $repair->run($award, false, 500));
        self::assertSame($receipt, $confirm());
        self::assertSame($lineage, $s->sql->one('sis_internal_transfer_awards', ['id' => $award->value]));
        self::assertSame($before, $this->fixture->facts());
        $credit = ['id' => $lineage['credit_id']];
        $binding = $s->sql->one('sis_credit_course_versions', $credit);
        $s->sql->execute('DELETE FROM sis_credit_course_versions WHERE id = ?', [$lineage['credit_id']]);
        self::assertSame('applied', $repair->run($award, true, 500, repairCourseBinding: true));
        self::assertSame($binding, $s->sql->one('sis_credit_course_versions', $credit));
        self::assertSame($before, $this->fixture->facts());
        $attribution = $s->sql->one('sis_work_pursuit_scopes', $credit);
        $s->sql->update('sis_work_pursuit_scopes', ['projection_json' => 'invalid'], $credit);
        self::assertSame('applied', $repair->run($award, true, 500, repairAttribution: true));
        $restored = $s->sql->one('sis_work_pursuit_scopes', $credit);
        self::assertSame($attribution, $restored);
        self::assertSame($target->value, json_decode($restored['projection_json'], true)['owner_assignment_id']);
        self::assertSame($before, $this->fixture->facts());
    }

    public function testTransferRoutingRecoveryRestoresOnlyTheVerifiedAwardRoute(): void
    {
        require_once dirname(__DIR__) . '/Support/TransferAwardFixture.php';
        $r = $this->fixture;
        $s = $r->sis;
        $this->prepareTransferSourceView($s);
        $t = new \TransferAwardFixture($s, $s->dropCipher);
        $service = new AcademicRecoveryServices($s)->transfers();
        $change = new AwardChange('amend', 4500, 'B', 'Fictional original transfer correction.');
        $review = $service->preview($t->student, $t->award, $change);
        $confirm = static fn (): array => $service->confirm(
            $t->student,
            $t->award,
            new EntityId($review['operation_id']),
            $change,
            $review['revision'],
            $review['review_token'],
        );
        $accepted = $confirm();
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $repair = new \Infrastructure\Projection\SqlTransferRoutingRecovery(
            $s->sql,
            EventStoreFixture::history($s->connection->queryBuilder()),
            $s->transferCredits(),
            $mode,
            $s->transactions,
        );
        $table = 'sis_transfer_credit_streams';
        $where = ['id' => $t->award->value];
        $mapping = $s->sql->one($table, $where);
        self::assertSame('ready', $repair->run($t->award, false, 500));
        self::assertSame('maintenance_required', $repair->run($t->award, true, 500));
        $s->sql->execute('DELETE FROM sis_transfer_credit_streams WHERE id = ?', [$t->award->value]);
        $damaged = $r->facts();
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
            'pgsql' => 'SET default_transaction_read_only = on',
            'mysql' => 'SET SESSION TRANSACTION READ ONLY',
            default => 'PRAGMA query_only = ON',
        });
        try {
            self::assertSame('needs_reconciliation', $repair->run($t->award, false, 500));
        } finally {
            $pdo->exec(match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
                'pgsql' => 'SET default_transaction_read_only = off',
                'mysql' => 'SET SESSION TRANSACTION READ WRITE',
                default => 'PRAGMA query_only = OFF',
            });
        }
        self::assertSame($damaged, $r->facts());
        $window = MaintenanceState::down(300, $s->clock->now());
        $other = EntityId::generate()->value;
        $s->sql->insert($table, array_replace($mapping, ['id' => $other]));
        try {
            $repair->run($t->award, true, 500);
            self::fail('Recovery overrode a competing transfer route.');
        } catch (CorruptHistoryException) {
            self::assertSame($other, $s->sql->one($table, ['credit_id' => $t->credit->value])['id']);
        }
        $s->sql->execute('DELETE FROM sis_transfer_credit_streams WHERE id = ?', [$other]);

        $receipt = $s->sql->one('sis_history_operations', ['id' => $t->openingRequest->operation->value]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$receipt['id']]);
        try {
            $repair->run($t->award, true, 500);
            self::fail('Recovery accepted a missing original award receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame([], $s->sql->rows($table, $where));
        }
        $s->sql->insert('sis_history_operations', $receipt);

        $changing = $this->createStub(MaintenanceMode::class);
        $checks = 0;
        $changing->method('status')->willReturnCallback(
            static function () use (&$checks, $window): MaintenanceState {
                return ++$checks === 1 ? $window : MaintenanceState::up();
            },
        );
        $interrupted = new \Infrastructure\Projection\SqlTransferRoutingRecovery(
            $s->sql,
            EventStoreFixture::history($s->connection->queryBuilder()),
            $s->transferCredits(),
            $changing,
            $s->transactions,
        );
        try {
            $interrupted->run($t->award, true, 500);
            self::fail('Transfer recovery committed after the maintenance window changed.');
        } catch (ConcurrentModificationException) {
            self::assertSame($damaged, $r->facts());
        }

        self::assertSame('applied', $repair->run($t->award, true, 500));
        self::assertSame($mapping, $s->sql->one($table, $where));
        self::assertSame($accepted, $confirm());
        $after = $r->facts();
        unset($after[$table], $damaged[$table]);
        self::assertSame($damaged, $after);

        $void = new AwardChange('void', null, null, 'Fictional subsequent void.');
        $later = $service->preview($t->student, $t->award, $void);
        $service->confirm($t->student, $t->award, new EntityId($later['operation_id']), $void,
            $later['revision'], $later['review_token']);
        $expected = $r->facts();
        $s->sql->execute('DELETE FROM sis_transfer_credit_streams WHERE id = ?', [$t->award->value]);
        self::assertSame('applied', $repair->run($t->award, true, 500));
        self::assertSame('ready', $repair->run($t->award, false, 500));
        self::assertSame('V', $s->sql->one('sis_academic_credits', ['id' => $t->credit->value])['status']);
        self::assertSame($expected, $r->facts());
        self::assertSame('verified', new SqlAcademicProjectionVerifier(
            $s->sql,
            new SqlAcademicInputRepository($s->sql),
            $s->inputVerifier(),
        )->credit($t->credit)->status);
    }

    public function testTransferCorrectionsAndVoidsPreserveOriginalReceiptsAcrossProcessLoss(): void
    {
        require_once dirname(__DIR__) . '/Support/TransferAwardFixture.php';
        $r = $this->fixture;
        $s = $r->sis;
        $this->prepareTransferSourceView($s);
        $t = new \TransferAwardFixture($s, $s->dropCipher);
        $service = new AcademicRecoveryServices($s)->transfers();
        $change = new AwardChange('amend', 4500, 'B', 'Fictional accepted transfer correction.');
        $review = $service->preview($t->student, $t->award, $change);
        $command = ['student' => $t->student->value, 'award' => $t->award->value, 'review' => $review,
            'change' => ['kind' => 'amend', 'credits' => 4500, 'grade' => 'B', 'reason' => $change->reason]];
        $this->interrupted('correct_transfer', $command, 'transfer.award_amend');
        $this->lostReply('correct_transfer', $command);
        $receipt = $service->confirm(
            $t->student,
            $t->award,
            new EntityId($review['operation_id']),
            $change,
            $review['revision'],
            $review['review_token']
        );
        $credit = $s->sql->one('sis_academic_credits', ['id' => $t->credit->value]);
        self::assertSame(4500, (int) $credit['completed_milli']);
        self::assertSame(13500, (int) $credit['grade_points_milli']);
        self::assertSame(
            $t->courseVersion->value,
            $s->sql->one('sis_credit_course_versions', ['id' => $t->credit->value])['course_version_id']
        );
        $void = new AwardChange('void', null, null, 'Fictional subsequent void.');
        $later = $service->preview($t->student, $t->award, $void);
        $service->confirm(
            $t->student,
            $t->award,
            new EntityId($later['operation_id']),
            $void,
            $later['revision'],
            $later['review_token']
        );
        $before = $r->facts();
        $s->clock->time = $s->clock->time->modify('+1 hour');
        self::assertSame($receipt, $service->confirm(
            $t->student,
            $t->award,
            new EntityId($review['operation_id']),
            $change,
            $review['revision'],
            $review['review_token']
        ));
        self::assertSame($before, $r->facts());
        self::assertSame('V', $s->sql->one('sis_academic_credits', ['id' => $t->credit->value])['status']);
        self::assertSame('verified', new SqlAcademicProjectionVerifier(
            $s->sql,
            new SqlAcademicInputRepository($s->sql),
            $s->inputVerifier()
        )->credit($t->credit)->status);
    }
    private function prepareTransferSourceView(\SisFixture $s): void
    {
        // The native fixture copies tables, not views. Install the production view on disposable storage only.
        if (!\Infrastructure\Persistence\Migration\PortableView::exists($s->connection, 'sis_transfer_sources')) {
            require_once dirname(__DIR__, 2) . '/database/migrations/20261127000009_CreateSisInternalTransfers.php';
            $s->connection->command(\CreateSisInternalTransfers::viewSql($s->connection));
        }
    }

    private function financialFacts(): array
    {
        return array_intersect_key($this->fixture->facts(), array_flip([
            'sis_account_entries', 'sis_account_entry_heads', 'sis_student_accounts', 'sis_account_balances',
        ]));
    }

    public static function firstApprovalOutcomes(): array
    {
        return ['accepted first approval' => [true], 'terminated first approval' => [false]];
    }

    #[DataProvider('firstApprovalOutcomes')]
    public function testCompetingIndependentApprovalsCannotApplyTheCorrectionTwice(bool $firstCommits): void
    {
        $r = $this->fixture;
        $s = $r->sis;
        [$student, $section, $enrollment, $grades] = $this->graded();
        $ledger = $s->academicCredits();
        $ledger->saveGradeChangePolicy('approval', 0);
        $requestReview = $ledger->review(
            $student->id,
            $section->id,
            $enrollment->id,
            new EntityId($grades['A']),
            1,
            reason: 'Fictional correction for independent review.'
        );
        $submitted = $ledger->commit($student->id, $section->id, $requestReview['review_token']);
        $request = new EntityId($submitted['operation_id']);
        $s->access->actor = $firstActor = $s->user();
        $firstReview = $ledger->reviewGradeChange($request, 'approved', 'Fictional first independent approver.');
        $s->access->actor = $otherActor = $s->user();
        $otherReview = $ledger->reviewGradeChange($request, 'approved', 'Fictional other independent approver.');
        $command = static fn (array $review): array => [
            'request' => $request->value, 'token' => $review['review_token'],
        ];
        $before = $r->facts();
        $financial = $this->financialFacts();
        $s->access->actor = $firstActor;
        $first = $r->start('resolve_grade', $command($firstReview), 'academic.grade_change_approved');
        $r->send($first, 'go');
        $r->await($first, 'staged');
        self::assertSame($before, $r->facts());
        $s->access->actor = $otherActor;
        $second = $r->start('resolve_grade', $command($otherReview));
        $r->send($second, 'go');
        $r->await($second, 'running');
        if ($firstCommits) {
            $r->send($first, 'continue');
            self::assertSame('accepted', $r->result($first)['state']);
        } else {
            $r->kill($first);
        }
        $secondResult = $r->result($second);
        self::assertSame($firstCommits ? 'rejected' : 'accepted', $secondResult['state']);
        $credit = $s->sql->rows('sis_academic_credits')[0];
        self::assertSame($grades['A'], $credit['grade_id']);
        self::assertSame(2, (int) $credit['version']);
        self::assertSame('approved', $ledger->gradeChangeRequest($request)['status']);
        self::assertSame($financial, $this->financialFacts());
        $accepted = $r->facts();
        $s->access->actor = $firstCommits ? $firstActor : $otherActor;
        $chosen = $firstCommits ? $firstReview : $otherReview;
        $ledger->resolveGradeChange($request, $chosen['review_token']);
        self::assertSame($accepted, $r->facts());
    }

    public function testConcurrentMatriculationRetriesCreateOneCanonicalStudentAndPursuit(): void
    {
        $r = $this->fixture;
        $s = $r->sis;
        [$application, , $person] = $this->application();
        $decision = $s->decisionService();
        $decision->commit($application, $decision->review($application, true, 'Fictional admission.')['review_token']);
        $matriculation = $s->matriculationService();
        $review = $matriculation->review($application, 'Fictional concurrent matriculation.');
        $command = ['application' => $application->value, 'token' => $review['review_token']];
        $before = $r->facts();
        $first = $r->start('matriculate', $command, 'student.matriculated');
        $r->send($first, 'go');
        $r->await($first, 'staged');
        self::assertSame($before, $r->facts());
        $second = $r->start('matriculate', $command);
        $r->send($second, 'go');
        $r->await($second, 'running');
        $r->send($first, 'continue');
        $one = $r->result($first);
        $two = $r->result($second);
        self::assertSame('accepted', $one['state']);
        self::assertSame($one, $two);
        self::assertCount(1, $s->sql->rows('sis_persons'));
        self::assertCount(1, $s->sql->rows('sis_students'));
        self::assertCount(1, $s->sql->rows('sis_student_programs'));
        self::assertSame(
            $person->id->value,
            $s->admissions->student(new EntityId($one['result']['student_id']))->personId->value
        );
        $after = $r->facts();
        self::assertSame($one['result'], $matriculation->commit($application, $command['token']));
        self::assertSame($after, $r->facts());
    }
}
