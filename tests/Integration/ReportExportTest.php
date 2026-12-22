<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Access\Repository\AccessRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\Enum\ChargeSource;
use Domain\Finance\Enum\EntryType;
use Domain\Finance\StudentAccount;
use Domain\Finance\ValueObject\AccountId;
use Domain\Finance\ValueObject\Money;
use Domain\Person\ValueObject\DirectoryPrivacyChoice;
use Domain\Person\ValueObject\ReceivedDirectoryPrivacyRequest;
use Domain\Reporting\Command\CancelReportExportCommand;
use Domain\Reporting\Command\RequestReportExportCommand;
use Domain\Reporting\Query\CancelledReportExportQuery;
use Domain\Reporting\Query\RequestedReportExportQuery;
use Domain\Reporting\Repository\ReportExportCapture;
use Domain\Reporting\Service\RelationalReportService;
use Domain\Reporting\Service\ReportExportRetention;
use Domain\Reporting\Service\ReportExportService;
use Domain\Reporting\Service\ReportSnapshotReader;
use Domain\Reporting\ValueObject\ReportExportArtifact;
use Domain\Reporting\ValueObject\ReportQuery;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\DateRange;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Restriction;
use EventStoreFixture;
use Infrastructure\Persistence\Repository\SqlRelationalReportRepository;
use Infrastructure\Persistence\Repository\SqlReportExportRepository;
use Infrastructure\Persistence\Repository\SqlReportLifecycleRepository;
use Infrastructure\Persistence\Repository\SqlReportRepository;
use Infrastructure\Persistence\Repository\SqlRestrictionRepository;
use Infrastructure\Reporting\SqlRelationalReportSource;
use Infrastructure\Reporting\SqlReportExportCapture;
use Infrastructure\Reporting\SqlReportResultReader;
use PHPUnit\Framework\TestCase;
use SisFixture;
use Tests\Support\DirectoryPrivacyFixture;

final class ReportExportTest extends TestCase
{
    private ?\Tests\Support\WorkflowRecoveryFixture $native = null;

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
    }

    protected function tearDown(): void
    {
        $this->native?->close();
    }

    private function builder(SisFixture $s): SqlReportExportCapture
    {
        return new SqlReportExportCapture(
            new SqlReportResultReader($s->connection->queryBuilder(), new SqlRelationalReportSource($s->sql)),
            new ReportSnapshotReader(new SqlReportLifecycleRepository($s->sql), $s->dropCipher),
            $s->dropCipher,
        );
    }

    private function service(
        SisFixture $s,
        ?ReportExportCapture $capture = null,
        ?AuditTrail $audit = null,
        ?AccessRepository $permissions = null,
    ): ReportExportService {
        if ($permissions === null) {
            $permissions = $this->createStub(AccessRepository::class);
            $permissions->method('allows')->willReturnCallback(static fn(string $actor, string $permission): bool =>
                $permission !== 'sis:reporting:admin' &&
                ($s->access->staff || in_array($permission, $s->access->grants)));
        }
        return new ReportExportService(
            new SqlReportRepository($s->sql, $s->clock),
            new SqlRelationalReportRepository($s->sql),
            new SqlRelationalReportSource($s->sql),
            new SqlReportLifecycleRepository($s->sql),
            new SqlReportExportRepository($s->sql),
            $capture ?? $this->builder($s),
            $s->access,
            $permissions,
            $s->transactions,
            $audit ?? $s->audit,
            $s->dropCipher,
            $s->clock
        );
    }

    private function query(): array
    {
        return ['dataset' => 'students', 'columns' => [
            ['field' => 'institutional_id', 'label' => 'Student ID', 'aggregate' => 'none'],
            ['field' => 'full_name', 'label' => '=Name', 'aggregate' => 'none'],
        ], 'joins' => [], 'filters' => null, 'having' => null, 'sort' => [], 'distinct' => false];
    }

    private function report(SisFixture $s, ?array $definition = null): EntityId
    {
        $id = EntityId::generate();
        new RelationalReportService(
            new SqlReportRepository($s->sql, $s->clock),
            new SqlRelationalReportRepository($s->sql),
            new SqlRelationalReportSource($s->sql),
            $s->access,
            $s->transactions,
            $s->audit,
            $s->dropCipher,
            $s->clock,
            $s->reportLifecycles()
        )->save($id, EntityId::generate(), -1, 'Fictional export', $definition ?? $this->query());
        return $id;
    }

    public function testBusReadBacksReturnTheRequestedAndCancelledExportAndRecordNothing(): void
    {
        require_once dirname(__DIR__) . '/Support/ServiceBuses.php';
        $s = new SisFixture();
        $report = $this->report($s);
        $buses = new \ServiceBuses($this->service($s));
        $job = EntityId::generate();
        $rows = fn(): array => [$s->sql->rows('sis_report_exports'), $s->sql->rows('sis_audit')];
        $before = $rows();
        try {
            $buses->queries()->execute(new RequestedReportExportQuery($report, $job, 0));
            self::fail('An unrequested export was read back.');
        } catch (RecordNotFoundException) {
            self::assertSame($before, $rows());
        }
        $buses->commands()->execute(new RequestReportExportCommand($report, $job, 0));
        $queued = $rows();
        $requested = $buses->queries()->execute(new RequestedReportExportQuery($report, $job, 0));
        self::assertSame('queued', $requested['status']);
        self::assertSame($this->service($s)->request($report, $job, 0), $requested);
        self::assertSame($queued, $rows());
        try {
            $buses->queries()->execute(new CancelledReportExportQuery($report, $job));
            self::fail('An uncancelled export was read back as cancelled.');
        } catch (RecordNotFoundException) {
            self::assertSame($queued, $rows());
        }
        $buses->commands()->execute(new CancelReportExportCommand($report, $job));
        $cancelled = $rows();
        $read = $buses->queries()->execute(new CancelledReportExportQuery($report, $job));
        self::assertSame('cancelled', $read['status']);
        self::assertSame($cancelled, $rows());
        $this->expectException(ConcurrentModificationException::class);
        $buses->queries()->execute(new RequestedReportExportQuery($report, $job, 1));
    }

    public function testRecordedCredentialsUseProtectedBackgroundExportAndCurrentGraduationAuthority(): void
    {
        require_once dirname(__DIR__) . '/Support/GraduationFixture.php';
        $f = new \Tests\Support\GraduationFixture();
        $f->proposal['title'] = '=Fictional credential';
        $f->confirm($f->review());
        $f->confirm($f->review('confer'));
        $s = $f->sis;
        $query = ['dataset' => 'graduation', 'columns' => [
            ['field' => 'status', 'label' => 'Status', 'aggregate' => 'none'],
            ['field' => 'credential_title', 'label' => 'Credential', 'aggregate' => 'none'],
            ['field' => 'awarded_on', 'label' => 'Award date', 'aggregate' => 'none'],
        ]];
        $report = $this->report($s, $query);
        $service = $this->service($s);
        $job = EntityId::generate();
        $before = $this->history($s);
        $service->request($report, $job, 0);
        self::assertSame(1, $service->work(true)['ready']);
        $csv = implode('', $service->download($report, $job)->chunks);
        self::assertSame(
            ['conferred', "'=Fictional credential", $f->proposal['awarded_on']],
            str_getcsv(explode("\n", trim($csv))[1], escape: '')
        );
        self::assertStringNotContainsString(
            'Fictional credential',
            json_encode($s->sql->rows('sis_report_export_chunks')),
        );
        self::assertStringNotContainsString('Fictional reviewed graduation evidence', $csv);
        self::assertSame($before, $this->history($s));
        $s->access->staff = false;
        $s->access->grants = ['sis:reporting:manage', 'sis:reporting:run', 'sis:student:read'];
        $this->expectException(AccessDeniedException::class);
        $service->download($report, $job);
    }

    public function testProtectedGraduationExportFailureIsCorrelatedAndASeparateRequestCanSucceedAfterRecovery(): void
    {
        require_once dirname(__DIR__) . '/Support/GraduationFixture.php';
        $f = new \Tests\Support\GraduationFixture();
        $f->confirm($f->review());
        $s = $f->sis;
        $report = $this->report($s, ['dataset' => 'graduation', 'columns' => [
            ['field' => 'status', 'label' => 'Status', 'aggregate' => 'none'],
        ]]);
        $service = $this->service($s);
        $job = EntityId::generate();
        $service->request($report, $job, 0);
        $index = $s->sql->one('sis_graduation_report_index', ['id' => $f->curriculum->assignment->value]);
        $s->sql->execute('DELETE FROM sis_graduation_report_index WHERE id = ?', [$f->curriculum->assignment->value]);
        $before = $this->history($s);
        $app = \Codefy\Framework\Helpers\get_fresh_bootstrap();
        $app->delegate(ReportExportService::class, static fn() => $service);
        $command = new \Symfony\Component\Console\Tester\CommandTester(
            new \Application\Console\Commands\ExportReportsCommand($app),
        );
        $path = tempnam(sys_get_temp_dir(), 'etsis-report-incident-');
        self::assertIsString($path);
        $previousLog = ini_set('error_log', $path);
        self::assertIsString($previousLog);
        try {
            self::assertSame(1, $command->execute(['--apply' => true]));
            $output = $command->getDisplay();
            $log = (string) file_get_contents($path);
            self::assertStringContainsString('0 ready; 1 failed', $output);
            self::assertSame(1, preg_match('/Support reference: ([0-9a-f]{32})/', $output, $matches));
            self::assertStringContainsString(
                'etsis.report_export_projection_failure incident=' . $matches[1] . ' projection=graduation',
                $log,
            );
            foreach ([$report->value, $job->value, $f->curriculum->assignment->value, 'Fictional'] as $private) {
                self::assertStringNotContainsString($private, $output . $log);
            }
        } finally {
            ini_set('error_log', $previousLog);
            unlink($path);
        }
        self::assertSame('failed', $service->latest($report)['status']);
        self::assertSame([], $s->sql->rows('sis_report_export_chunks'));
        try {
            $service->download($report, $job);
            self::fail('A failed export exposed an artifact.');
        } catch (RecordNotFoundException) {
            self::assertSame($before, $this->history($s));
        }

        $projection = $s->graduationReporting();
        $reconcile = new \Infrastructure\Projection\SqlGraduationReportReconciliation(
            $s->sql,
            $f->curriculum->r->history,
            new \Infrastructure\Persistence\Repository\SqlGraduationRepository($s->sql, $projection),
            $s->graduationReader(),
            new \Infrastructure\Persistence\Repository\SqlStudentRecordRepository($s->sql),
            $projection,
            $s->transactions,
        );
        $app->delegate(\Domain\Graduation\Repository\GraduationReportReconciliation::class, static fn() => $reconcile);
        $repair = new \Symfony\Component\Console\Tester\CommandTester(
            new \Application\Console\Commands\ReconcileGraduationReportsCommand($app),
        );
        $selection = ['--pursuit' => $f->curriculum->assignment->value, '--json' => true];
        $businessTables = ['sis_graduation_cases', 'sis_student_programs', 'sis_academic_credits', 'sis_audit'];
        $businessFacts = array_map($s->sql->rows(...), $businessTables);
        $s->connection->pdo->exec('PRAGMA query_only = ON');
        try {
            self::assertSame(3, $repair->execute($selection));
            self::assertSame('needs_reconciliation', json_decode($repair->getDisplay(), true)['status']);
            self::assertSame([], $s->sql->rows('sis_graduation_report_index'));
        } finally {
            $s->connection->pdo->exec('PRAGMA query_only = OFF');
        }

        $head = $s->sql->one('sis_history_streams', [
            'stream_type' => 'graduation', 'aggregate_id' => $f->curriculum->assignment->value,
        ]);
        $s->sql->update('sis_history_streams', [
            'sealed_anchor' => 'Fictional private corrupted graduation anchor',
        ], ['id' => $head['id']]);
        $damagedHistory = $this->history($s);
        self::assertSame(1, $repair->execute($selection + ['--apply' => true]));
        self::assertSame('journal_integrity', json_decode($repair->getDisplay(), true)['failure_kind']);
        self::assertStringNotContainsString('private corrupted', $repair->getDisplay());
        self::assertSame([], $s->sql->rows('sis_graduation_report_index'));
        self::assertSame($damagedHistory, $this->history($s));
        $s->sql->update('sis_history_streams', ['sealed_anchor' => $head['sealed_anchor']], ['id' => $head['id']]);

        self::assertSame(0, $repair->execute($selection + ['--apply' => true]));
        self::assertSame('applied', json_decode($repair->getDisplay(), true)['status']);
        $rebuilt = $s->sql->one('sis_graduation_report_index', ['id' => $f->curriculum->assignment->value]);
        self::assertSame($projection->verified($index), $projection->verified($rebuilt));
        self::assertSame(0, $repair->execute($selection + ['--apply' => true]));
        self::assertSame('ready', json_decode($repair->getDisplay(), true)['status']);
        self::assertSame($rebuilt, $s->sql->one('sis_graduation_report_index', ['id' => $selection['--pursuit']]));
        self::assertSame($businessFacts, array_map($s->sql->rows(...), $businessTables));
        self::assertSame('failed', $service->request($report, $job, 0)['status']);
        $next = EntityId::generate();
        self::assertSame('queued', $service->request($report, $next, 0)['status']);
        self::assertSame(0, $command->execute(['--apply' => true]));
        self::assertStringContainsString('Status', implode('', $service->download($report, $next)->chunks));
        self::assertSame($before, $this->history($s));
    }

    public function testSelectedCurriculumExportRecoversThroughVerifiedIndexRepair(): void
    {
        require_once dirname(__DIR__) . '/Support/StudentSpecializationRequirementsFixture.php';
        $f = new \StudentSpecializationRequirementsFixture();
        $s = $f->r->sis;
        $id = $f->assignment->value;
        $report = $this->report($s, ['dataset' => 'selected_components', 'columns' => [
            ['field' => 'component_code', 'label' => 'Component', 'aggregate' => 'none'],
        ]]);
        $service = $this->service($s);
        $failed = EntityId::generate();
        $service->request($report, $failed, 0);
        $priorIndex = $s->sql->rows('sis_student_curriculum_components');
        self::assertCount(1, $priorIndex);
        $s->sql->execute('DELETE FROM sis_student_curriculum_components WHERE assignment_id = ?', [$id]);
        $result = $service->work(true);
        self::assertSame(1, $result['failed']);
        self::assertSame('curriculum', $result['projection_failures'][0]->value);
        self::assertSame([], $s->sql->rows('sis_report_export_chunks'));
        $tables = ['sis_student_specializations', 'sis_student_specialization_requirements',
            'sis_student_programs', 'sis_academic_credits', 'sis_audit'];
        $facts = array_map($s->sql->rows(...), $tables);
        $history = $this->history($s);

        $app = \Codefy\Framework\Helpers\get_fresh_bootstrap();
        $app->delegate(\Infrastructure\Persistence\SqlRecords::class, static fn () => $s->sql);
        $app->delegate(\Domain\Shared\Persistence\UnitOfWork::class, static fn () => $s->transactions);
        $app->delegate(
            \Domain\Student\Repository\StudentRecordRepository::class,
            static fn () => new \Infrastructure\Persistence\Repository\SqlStudentRecordRepository($s->sql),
        );
        $app->delegate(
            \Domain\Shared\EventSourcing\HistoricalEventStore::class,
            static fn () => $f->r->history,
        );
        $command = new \Symfony\Component\Console\Tester\CommandTester(
            new \Application\Console\Commands\ReconcileCurriculumReportsCommand($app),
        );
        $selection = ['--pursuit' => $id, '--json' => true];
        $s->connection->pdo->exec('PRAGMA query_only = ON');
        try {
            self::assertSame(3, $command->execute($selection));
            self::assertSame('needs_reconciliation', json_decode($command->getDisplay(), true)['status']);
            self::assertSame([], $s->sql->rows('sis_student_curriculum_components'));
        } finally {
            $s->connection->pdo->exec('PRAGMA query_only = OFF');
        }
        self::assertSame(3, $command->execute($selection + ['--apply' => true, '--events' => '1']));
        self::assertSame('limited', json_decode($command->getDisplay(), true)['status']);

        $head = $s->sql->one('sis_history_streams', [
            'stream_type' => 'student_specializations', 'aggregate_id' => $id,
        ]);
        $s->sql->update('sis_history_streams', ['sealed_anchor' => 'Fictional private damaged source'], [
            'id' => $head['id'],
        ]);
        $damaged = $this->history($s);
        self::assertSame(1, $command->execute($selection + ['--apply' => true]));
        self::assertSame('journal_integrity', json_decode($command->getDisplay(), true)['failure_kind']);
        self::assertStringNotContainsString('Fictional private', $command->getDisplay());
        self::assertSame([], $s->sql->rows('sis_student_curriculum_components'));
        self::assertSame($damaged, $this->history($s));
        $s->sql->update('sis_history_streams', ['sealed_anchor' => $head['sealed_anchor']], ['id' => $head['id']]);

        $selectionHeader = $s->sql->one('sis_student_specializations', ['id' => $id]);
        $s->sql->update('sis_student_specializations', ['selected_json' => '[]'], ['id' => $id]);
        self::assertSame(1, $command->execute($selection + ['--apply' => true]));
        self::assertSame([], $s->sql->rows('sis_student_curriculum_components'));
        self::assertSame('[]', $s->sql->one('sis_student_specializations', ['id' => $id])['selected_json']);
        $s->sql->update('sis_student_specializations', ['selected_json' => $selectionHeader['selected_json']], [
            'id' => $id,
        ]);

        self::assertSame(0, $command->execute($selection + ['--apply' => true]));
        self::assertSame('applied', json_decode($command->getDisplay(), true)['status']);
        self::assertSame($priorIndex, $s->sql->rows('sis_student_curriculum_components'));
        self::assertSame(0, $command->execute($selection + ['--apply' => true]));
        self::assertSame('ready', json_decode($command->getDisplay(), true)['status']);
        self::assertSame($facts, array_map($s->sql->rows(...), $tables));
        self::assertSame($history, $this->history($s));

        self::assertSame('failed', $service->request($report, $failed, 0)['status']);
        $fresh = EntityId::generate();
        self::assertSame('queued', $service->request($report, $fresh, 0)['status']);
        self::assertSame(1, $service->work(true)['ready']);
        self::assertStringContainsString('DATA', implode('', $service->download($report, $fresh)->chunks));
        self::assertSame($history, $this->history($s));
    }

    public function testAdvisingExportRecoversDatesWithoutRewritingTheAuthenticatedCheckIn(): void
    {
        $s = new SisFixture();
        $student = $s->student($s->user());
        $pursuitRow = $s->sql->rows('sis_student_programs', ['student_id' => $student->id->value], 1)[0];
        $pursuit = new EntityId($pursuitRow['id']);
        $owner = $s->admissions->person($student->personId)->ownerUserId;
        $repo = new \Infrastructure\Persistence\Repository\SqlAdvisingCheckInRepository($s->sql, $s->dropCipher, $s->transactions);
        $first = EntityId::generate();
        $other = EntityId::generate();
        foreach ([$first, $other] as $id) {
            $checkIn = \Domain\Advising\AdvisingCheckIn::create(
                $id,
                $student->id,
                $pursuit,
                $owner,
                $s->access->actor,
                '2026-08-09',
                '2026-08-20',
                'Fictional private advising note.',
                'Fictional private next step.',
                '2026-08-10T00:30:00Z',
            );
            $repo->save($checkIn, null);
            $checkIn->change('respond', $owner, 0, 'Fictional private response.', '2026-08-11T00:30:00Z');
            $repo->save($checkIn, 0);
        }
        $table = 'sis_advising_checkins';
        $firstKey = ['id' => $first->value];
        $otherKey = ['id' => $other->value];
        $original = $s->sql->one($table, $firstKey);
        $otherRow = $s->sql->one($table, $otherKey);
        $history = $this->history($s);
        $report = $this->report($s, ['dataset' => 'advising_followups', 'columns' => [
            ['field' => 'held_on', 'label' => 'Meeting date', 'aggregate' => 'none'],
        ]]);
        $exports = $this->service($s);
        $failed = EntityId::generate();
        $exports->request($report, $failed, 0);
        $s->sql->update($table, ['held_on' => null, 'responded_on' => null], $firstKey);
        $damaged = $s->sql->one($table, $firstKey);
        $failure = $exports->work(true);
        self::assertSame(1, $failure['failed']);
        self::assertSame('advising_follow_up', $failure['projection_failures'][0]->value);
        self::assertSame([], $s->sql->rows('sis_report_export_chunks'));
        $audit = $s->sql->rows('sis_audit');

        $app = \Codefy\Framework\Helpers\get_fresh_bootstrap();
        $app->delegate(\Infrastructure\Projection\SqlAdvisingDateReconciliation::class, static fn () =>
            new \Infrastructure\Projection\SqlAdvisingDateReconciliation($s->sql, $s->dropCipher, $s->transactions));
        $repair = new \Symfony\Component\Console\Tester\CommandTester(
            new \Application\Console\Commands\ReconcileAdvisingDatesCommand($app),
        );
        $options = ['--check-in' => $first->value, '--json' => true];
        $s->connection->pdo->exec('PRAGMA query_only = ON');
        try {
            self::assertSame(3, $repair->execute($options));
            self::assertSame(['status' => 'needs_reconciliation'], json_decode($repair->getDisplay(), true));
            self::assertSame($damaged, $s->sql->one($table, $firstKey));
        } finally {
            $s->connection->pdo->exec('PRAGMA query_only = OFF');
        }

        $s->sql->update($table, ['sealed_data' => 'Fictional private damaged conversation'], $firstKey);
        $badSource = $s->sql->one($table, $firstKey);
        self::assertSame(1, $repair->execute($options + ['--apply' => true]));
        self::assertSame(['status' => 'not_verified'], json_decode($repair->getDisplay(), true));
        self::assertSame($badSource, $s->sql->one($table, $firstKey));
        self::assertStringNotContainsString('Fictional', $repair->getDisplay());
        $s->sql->update($table, ['sealed_data' => $original['sealed_data']], $firstKey);

        self::assertSame(0, $repair->execute($options + ['--apply' => true]));
        self::assertSame(['status' => 'applied'], json_decode($repair->getDisplay(), true));
        self::assertSame($original, $s->sql->one($table, $firstKey));
        self::assertSame($otherRow, $s->sql->one($table, $otherKey));
        self::assertSame($audit, $s->sql->rows('sis_audit'));
        self::assertSame(0, $repair->execute($options + ['--apply' => true]));
        self::assertSame(['status' => 'ready'], json_decode($repair->getDisplay(), true));
        self::assertSame('failed', $exports->request($report, $failed, 0)['status']);

        $new = EntityId::generate();
        self::assertSame('queued', $exports->request($report, $new, 0)['status']);
        self::assertSame(1, $exports->work(true)['ready']);
        $csv = implode('', $exports->download($report, $new)->chunks);
        self::assertStringContainsString('2026-08-09', $csv);
        self::assertStringNotContainsString('Fictional private', $csv);
        self::assertSame($history, $this->history($s));
    }

    public function testExportWorkerSeparatesJournalFailureFromProjectionReadiness(): void
    {
        $s = new SisFixture();
        $report = $this->report($s);
        $capture = $this->createStub(ReportExportCapture::class);
        $kind = \Domain\Shared\EventSourcing\HistoryFailureKind::KeyUnavailable;
        $capture->method('capture')->willThrowException(
            new \Domain\Shared\EventSourcing\CorruptHistoryException($kind),
        );
        $service = $this->service($s, $capture);
        $service->request($report, EntityId::generate(), 0);
        $result = $service->work(true);
        self::assertSame(1, $result['failed']);
        self::assertSame([['kind' => $kind, 'chain_check' => null]], $result['history_failures']);
        self::assertArrayNotHasKey('projection_failures', $result);
        self::assertSame([], $s->sql->rows('sis_report_export_chunks'));
    }

    public function testAccountChargeComponentsUseTheExistingEncryptedBackgroundExport(): void
    {
        $s = new SisFixture();
        $account = StudentAccount::open(new AccountId(), $s->student()->id, $s->term, 'USD');
        $account->post(
            EntityId::generate(),
            EntryType::Charge,
            new Money(5000, 'USD'),
            $s->access->actor,
            chargeSource: ChargeSource::TermTuition
        );
        $account->post(
            EntityId::generate(),
            EntryType::Charge,
            new Money(250, 'USD'),
            $s->access->actor,
            chargeSource: ChargeSource::TermFee
        );
        $s->saveAccount($account);
        $definition = ['dataset' => 'accounts', 'columns' => array_map(
            static fn(string $field): array => ['field' => $field, 'label' => $field, 'aggregate' => 'none'],
            ['currency', 'tuition_minor', 'fees_minor', 'manual_charges_minor', 'unclassified_charges_minor']
        )];
        $report = $this->report($s, $definition);
        $service = $this->service($s);
        $job = EntityId::generate();
        $before = $this->history($s);
        $service->request($report, $job, 0);
        self::assertSame(1, $service->work(true)['ready']);
        $csv = implode('', $service->download($report, $job)->chunks);
        self::assertSame(['USD', '5000', '250', '0', '0'], str_getcsv(explode("\n", trim($csv))[1], escape: ''));
        self::assertStringNotContainsString('tuition_minor', json_encode($s->sql->rows('sis_report_export_chunks')));
        self::assertSame($before, $this->history($s));
    }

    public function testCustomLabelsUseTheCompleteEncryptedExportAndRemainFormulaSafe(): void
    {
        $s = new SisFixture();
        $s->section(fee: 0);
        $definition = ['dataset' => 'sections', 'columns' => [
            ['field' => 'section_code', 'label' => 'Fictional label', 'aggregate' => 'none', 'label_mapping' => [
                'branches' => [['when' => ['condition' => 'AND', 'rules' => [
                    ['id' => 'enrollment_status', 'operator' => 'is_null'],
                ]], 'label' => '=FICTIONAL-LABEL']], 'otherwise' => null,
            ]],
        ]];
        $report = $this->report($s, $definition);
        $service = $this->service($s);
        $job = EntityId::generate();
        $service->request($report, $job, 0);
        self::assertSame(1, $service->work(true)['ready']);
        $csv = implode('', $service->download($report, $job)->chunks);
        self::assertStringContainsString("'=FICTIONAL-LABEL", $csv);
        self::assertStringNotContainsString('FICTIONAL-LABEL', json_encode($s->sql->rows('sis_report_export_chunks')));
        $s->access->staff = false;
        $s->access->grants = ['sis:reporting:manage', 'sis:reporting:run', 'sis:catalog:manage'];
        $this->expectException(AccessDeniedException::class);
        $service->download($report, $job);
    }

    public function testDecimalConstantsUseTheCompleteEncryptedExportWithoutChangingFacts(): void
    {
        $s = new SisFixture();
        $s->section(25, 0);
        $definition = ['dataset' => 'sections', 'columns' => [
            ['field' => 'capacity', 'label' => 'Fictional planning units', 'aggregate' => 'none',
                'calculation' => ['operator' => '/', 'value' => '2']],
            ['field' => 'capacity', 'label' => 'Unknown ratio', 'aggregate' => 'none',
                'calculation' => ['operator' => '/', 'value' => '0']],
        ]];
        $report = $this->report($s, $definition);
        $service = $this->service($s);
        $job = EntityId::generate();
        $before = $this->history($s);
        $service->request($report, $job, 0);
        self::assertSame(1, $service->work(true)['ready']);
        $csv = implode('', $service->download($report, $job)->chunks);
        self::assertSame(['12.5', ''], str_getcsv(explode("\n", trim($csv))[1], escape: ''));
        self::assertStringNotContainsString('planning units', json_encode($s->sql->rows('sis_report_export_chunks')));
        self::assertSame($before, $this->history($s));
        $s->access->staff = false;
        $s->access->grants = ['sis:reporting:run'];
        $this->expectException(AccessDeniedException::class);
        $service->download($report, $job);
    }

    public function testNestedCalculationsUseTheCompleteEncryptedExportWithCurrentGrants(): void
    {
        $s = new SisFixture();
        $s->section(26, 0);
        $definition = ['dataset' => 'sections', 'columns' => [
            ['field' => 'capacity', 'label' => 'Fictional grouped units', 'aggregate' => 'none',
                'calculation' => ['operator' => '/',
                    'left' => ['group' => ['operator' => '-',
                        'left' => ['field' => 'capacity'], 'right' => ['value' => '5']]],
                    'group' => ['operator' => '+', 'left' => ['value' => '2'], 'right' => ['value' => '2']]]],
        ]];
        $report = $this->report($s, $definition);
        $service = $this->service($s);
        $job = EntityId::generate();
        $before = $this->history($s);
        $service->request($report, $job, 0);
        self::assertSame(1, $service->work(true)['ready']);
        $csv = implode('', $service->download($report, $job)->chunks);
        self::assertSame(['5.25'], str_getcsv(explode("\n", trim($csv))[1], escape: ''));
        self::assertStringNotContainsString('grouped units', json_encode($s->sql->rows('sis_report_export_chunks')));
        self::assertSame($before, $this->history($s));
        $s->access->staff = false;
        $s->access->grants = ['sis:reporting:run'];
        $this->expectException(AccessDeniedException::class);
        $service->download($report, $job);
    }

    private function history(SisFixture $s): array
    {
        return array_map($s->sql->rows(...), ['sis_history_events', 'sis_history_streams', 'sis_history_operations']);
    }

    public function testCompleteMultiPageExportRunsOnlyInWorkerAndKeepsResultsEncrypted(): void
    {
        $s = new SisFixture();
        for ($i = 0; $i < 53; $i++) {
            $s->student();
        }
        $report = $this->report($s);
        $service = $this->service($s);
        $person = $s->sql->rows('sis_persons', [], 1)[0];
        $s->sql->update('sis_persons', ['given_name' => '=1+1'], ['id' => $person['id']]);
        $history = $this->history($s);
        $operation = EntityId::generate();
        $job = $service->request($report, $operation, 0);
        self::assertSame('queued', $job['status']);
        self::assertCount(0, $s->sql->rows('sis_report_export_chunks'));
        self::assertSame($job, $service->request($report, $operation, 0));
        self::assertSame($job, $service->request($report, EntityId::generate(), 0));
        self::assertSame(['examined' => 1, 'ready' => 0, 'failed' => 0, 'apply' => false], $service->work());
        self::assertSame('queued', $service->latest($report)['status']);
        self::assertSame(1, $service->work(true)['ready']);
        self::assertSame(53, $service->latest($report)['rows']);
        self::assertSame('ready', $service->latest($report)['status']);
        $download = $service->download($report, $operation);
        $csv = implode('', $download->chunks);
        self::assertSame(54, substr_count($csv, "\n"));
        self::assertStringContainsString("'=Name", $csv);
        self::assertStringContainsString("'=1+1 Example", $csv);
        self::assertStringContainsString('Alex Example', $csv);
        self::assertSame(strlen($csv), $download->bytes);
        self::assertStringNotContainsString('Alex Example', json_encode($s->sql->rows('sis_report_export_chunks')));
        self::assertStringNotContainsString('Fictional export', json_encode($s->sql->rows('sis_report_exports')));
        self::assertStringNotContainsString('Alex Example', json_encode($download));
        self::assertSame($history, $this->history($s));
    }

    public function testCompleteStudentExportCarriesOnlySelectedColumnsAcrossAnOwnerPrivacyChoice(): void
    {
        require_once dirname(__DIR__) . '/Support/DirectoryPrivacyFixture.php';
        if (getenv('ETSIS_WORKFLOW_NATIVE_QUALIFICATION') === '1') {
            require_once dirname(__DIR__) . '/Support/WorkflowRecoveryFixture.php';
            $this->native = new \Tests\Support\WorkflowRecoveryFixture();
        }
        $s = $this->native?->sis ?? new SisFixture();
        $student = $s->student();
        $verified = $s->student();
        $pending = $s->student();
        $verifiedHold = EntityId::generate();
        $pendingHold = EntityId::generate();
        $holds = new SqlRestrictionRepository($s->sql);
        $dates = new DateRange($s->clock->now()->modify('-1 day'));
        $holds->add(new Restriction($verifiedHold, $verified->personId, 'FERPA', 0, $dates));
        $holds->add(new Restriction($pendingHold, $pending->personId, 'FERPA', 0, $dates));
        $s->transactions->run(static function () use ($s): void {
            for ($index = 0; $index < 510; $index++) {
                $s->student();
            }
        });
        $staff = $s->access->actor;
        $report = $this->report($s);
        $service = $this->service($s);
        $job = EntityId::generate();
        $service->request($report, $job, 0);

        $s->access->actor = $s->admissions->person($student->personId)->ownerUserId;
        $privacy = DirectoryPrivacyFixture::owner($s);
        $view = $privacy->view();
        $choice = new DirectoryPrivacyChoice(
            $student->personId,
            $student->id,
            new EntityId($view['operation_id']),
            $view['identity_version'],
            $view['version'],
            $view['legacy_revision'],
            'requested',
            true,
        );
        self::assertSame('requested', $privacy->choose($choice)['action']);
        $s->access->actor = $staff;
        $received = DirectoryPrivacyFixture::staff($s);
        $context = $received->context($verified->id);
        $evidence = 'Fictional private directory restriction evidence.';
        $command = ReceivedDirectoryPrivacyRequest::from(array_intersect_key($context, array_flip([
            'person_id', 'student_id', 'identity_version', 'version', 'operation_id', 'revision',
        ])) + [
            'action' => 'hold_verified', 'received_on' => $context['today'], 'target_operation_id' => null,
            'method' => 'paper', 'evidence_reference' => $evidence, 'verified' => true,
            'policy_reference' => 'Fictional institutional directory policy.', 'reason' => 'Fictional reviewed evidence.',
            'legacy_restriction_id' => $verifiedHold->value,
            'legacy_restriction_revision' => $context['legacy_restriction_revisions'][$verifiedHold->value],
        ]);
        $review = $received->review($verified->id, $command);
        self::assertSame('hold_verified', $received->confirm($verified->id, $command, $review['review_token'])['action']);
        self::assertSame([], $received->context($verified->id)['pending_legacy_holds']);
        $history = $this->history($s);

        self::assertSame(1, $service->work(true)['ready']);
        $csv = implode('', $service->download($report, $job)->chunks);
        $rows = array_map(static fn(string $line): array => str_getcsv($line, escape: ''), explode("\n", trim($csv)));
        self::assertSame(['Student ID', "'=Name"], array_shift($rows));
        self::assertCount(513, $rows);
        self::assertSame([2], array_values(array_unique(array_map(count(...), $rows))));
        $identifiers = array_column($s->sql->rows('sis_person_identifiers'), 'institutional_id');
        $downloaded = array_column($rows, 0);
        sort($identifiers, SORT_STRING);
        sort($downloaded, SORT_STRING);
        self::assertSame($identifiers, $downloaded);
        $restricted = $s->admissions->person($student->personId)->institutionalId->value;
        self::assertContains([$restricted, 'Alex Example'], $rows);
        self::assertStringNotContainsString($evidence, $csv);
        self::assertStringNotContainsString($verifiedHold->value, $csv);
        self::assertStringNotContainsString($pendingHold->value, $csv);
        self::assertSame([$pendingHold->value], $received->context($pending->id)['pending_legacy_holds']);
        self::assertSame($history, $this->history($s));
    }

    public function testStaticExportUsesRetainedResultsAfterLiveRecordsChange(): void
    {
        $s = new SisFixture();
        $student = $s->student();
        $report = $this->report($s);
        $s->reportLifecycles()->configure($report, EntityId::generate(), 0, 'static', null);
        $s->sql->update('sis_persons', ['given_name' => 'Changed current name'], ['id' => $student->personId->value]);
        $s->student();
        $service = $this->service($s);
        $job = EntityId::generate();
        $service->request($report, $job, 1);
        self::assertSame(1, $service->work(true)['ready']);
        $csv = implode('', $service->download($report, $job)->chunks);
        self::assertStringContainsString('Alex Example', $csv);
        self::assertStringNotContainsString('Changed current name', $csv);
        self::assertSame(2, substr_count($csv, "\n"));
    }

    public function testExportsRemainPrivateEvenWhenTheReportIsShared(): void
    {
        $s = new SisFixture();
        $s->student();
        $report = $this->report($s);
        $service = $this->service($s);
        $job = EntityId::generate();
        $service->request($report, $job, 0);
        $service->work(true);
        $other = $s->user();
        new SqlReportRepository($s->sql, $s->clock)->share($report, $other);
        $s->access->actor = $other;
        self::assertNull($service->latest($report));
        foreach (['download', 'cancel'] as $method) {
            try {
                $service->$method($report, $job);
                self::fail('A shared report exposed a different account export.');
            } catch (AccessDeniedException) {
                self::assertTrue(true);
            }
        }
        $ownJob = EntityId::generate();
        $service->request($report, $ownJob, 0);
        self::assertSame(1, $service->work(true)['ready']);
        self::assertSame('ready', $service->latest($report)['status']);
    }

    public function testRevocationAndChangedDefinitionsPreventPublicationAndDownloads(): void
    {
        $s = new SisFixture();
        $s->student();
        $report = $this->report($s);
        $service = $this->service($s);
        $job = EntityId::generate();
        $service->request($report, $job, 0);
        $s->access->staff = false;
        $s->access->grants = ['sis:reporting:run'];
        $failed = $service->work(true);
        self::assertSame(1, $failed['failed']);
        self::assertArrayNotHasKey('projection_failures', $failed);
        self::assertArrayNotHasKey('history_failures', $failed);
        self::assertSame([], $s->sql->rows('sis_report_export_chunks'));
        $s->access->staff = true;
        $next = EntityId::generate();
        $service->request($report, $next, 0);
        $s->sql->update('sis_report_queries', ['version' => 1], ['id' => $report->value]);
        self::assertSame(1, $service->work(true)['failed']);
        self::assertSame('failed', $service->latest($report)['status']);
        self::assertSame([], $s->sql->rows('sis_report_export_chunks'));
        $this->expectException(ConcurrentModificationException::class);
        $service->request($report, EntityId::generate(), 0);
    }

    public function testDownloadRechecksPrivateJobOwnershipAfterAudit(): void
    {
        $s = new SisFixture();
        $s->student();
        $report = $this->report($s);
        $service = $this->service($s);
        $job = EntityId::generate();
        $service->request($report, $job, 0);
        self::assertSame(1, $service->work(true)['ready']);
        $other = $s->user();
        $before = $s->sql->rows('sis_report_exports');
        $audit = $this->createMock(AuditTrail::class);
        $audit->expects(self::once())->method('record')->willReturnCallback(
            static function () use ($s, $job, $other): void {
                $s->sql->update('sis_report_exports', ['actor_id' => $other->value], ['id' => $job->value]);
            }
        );
        try {
            $this->service($s, audit: $audit)->download($report, $job);
            self::fail('A download returned after its private job changed owners.');
        } catch (AccessDeniedException) {
            self::assertSame($before, $s->sql->rows('sis_report_exports'));
            self::assertStringContainsString('Alex Example', implode('', $service->download($report, $job)->chunks));
        }
    }

    public function testCancellationDuringCaptureCannotPublishOrRestoreTheDownload(): void
    {
        $s = new SisFixture();
        $s->student();
        $report = $this->report($s);
        $plain = $this->service($s);
        $job = EntityId::generate();
        $plain->request($report, $job, 0);
        $capture = $this->createStub(ReportExportCapture::class);
        $capture->method('capture')->willReturnCallback(function (
            $id,
            $r,
            $query,
            $state
        ) use (
            $s,
            $plain,
            $report,
            $job
        ) {
            $result = $this->builder($s)->capture($id, $r, $query, $state);
            $plain->cancel($report, $job);
            return $result;
        });
        self::assertSame(0, $this->service($s, $capture)->work(true)['ready']);
        self::assertSame('cancelled', $plain->latest($report)['status']);
        self::assertSame([], $s->sql->rows('sis_report_export_chunks'));
        self::assertSame('cancelled', $plain->request($report, $job, 0)['status']);
        $this->expectException(RecordNotFoundException::class);
        $plain->download($report, $job);
    }

    public function testAuthenticatedChunksCannotBeMovedAlteredOrOmitted(): void
    {
        $s = new SisFixture();
        $s->student();
        $report = $this->report($s);
        $service = $this->service($s);
        $job = EntityId::generate();
        $service->request($report, $job, 0);
        $service->work(true);
        $chunks = $s->sql->rows('sis_report_export_chunks', ['export_id' => $job->value]);
        $original = $chunks[0]['encrypted_content'];
        foreach (['fictional-invalid-private-output', $chunks[1]['encrypted_content']] as $replacement) {
            $s->sql->update(
                'sis_report_export_chunks',
                ['encrypted_content' => $replacement],
                ['id' => $chunks[0]['id']]
            );
            try {
                $service->download($report, $job);
                self::fail('A damaged export was returned.');
            } catch (\RuntimeException | \Defuse\Crypto\Exception\CryptoException) {
                self::assertTrue(true);
            }
        }
        $s->sql->update('sis_report_export_chunks', ['encrypted_content' => $original], ['id' => $chunks[0]['id']]);
        $s->sql->execute('DELETE FROM sis_report_export_chunks WHERE id = ?', [$chunks[1]['id']]);
        try {
            $service->download($report, $job);
            self::fail('An incomplete export was returned.');
        } catch (\RuntimeException) {
            self::assertTrue(true);
        }
        $service->cancel($report, $job);
        self::assertSame([], $s->sql->rows('sis_report_export_chunks'));
        $this->expectException(RecordNotFoundException::class);
        $service->download($report, $job);
    }

    public function testExpiredExportsAreUnavailableBeforeBoundedCleanupAndHistoryIsUntouched(): void
    {
        $s = new SisFixture();
        $s->student();
        $report = $this->report($s);
        $service = $this->service($s);
        $job = EntityId::generate();
        $service->request($report, $job, 0);
        $service->work(true);
        $history = $this->history($s);
        $s->clock->time = $s->clock->time->modify('+1 day');
        self::assertNull($service->latest($report));
        try {
            $service->download($report, $job);
            self::fail('An expired export was returned.');
        } catch (ConcurrentModificationException) {
            self::assertTrue(true);
        }
        $retention = new ReportExportRetention(new SqlReportExportRepository($s->sql), $s->transactions, $s->clock);
        self::assertSame(0, $retention->run()['removed']);
        self::assertCount(1, $s->sql->rows('sis_report_exports'));
        self::assertSame(1, $retention->run(true)['removed']);
        self::assertSame([], $s->sql->rows('sis_report_export_chunks'));
        self::assertSame($history, $this->history($s));
    }

    public function testFailedAuditOrRevokedAuthorityRollsBackPublicationAndDiscardsChunks(): void
    {
        $s = new SisFixture();
        $s->student();
        $report = $this->report($s);
        $service = $this->service($s);
        $job = EntityId::generate();
        $service->request($report, $job, 0);
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(static function () use ($s): void {
            $s->access->staff = false;
            $s->access->grants = [];
        });
        self::assertSame(1, $this->service($s, audit: $audit)->work(true)['failed']);
        self::assertSame([], $s->sql->rows('sis_report_export_chunks'));
        self::assertNull($s->sql->rows('sis_report_exports')[0]['encrypted_manifest']);
    }

    public function testReadTraversalRollsBackLimitsAndStaticCapturesKeepTheirExistingBounds(): void
    {
        $s = new SisFixture();
        $s->student();
        $s->student();
        $source = new SqlRelationalReportSource($s->sql);
        $query = new ReportQuery($this->query(), $source->datasets()['students']);
        try {
            $reader = new SqlReportResultReader($s->connection->queryBuilder(), $source);
            $reader->read($query, static fn() => null, 1, 5000, 5);
            self::fail('Oversized output was accepted.');
        } catch (ValidationException) {
            self::assertFalse($s->connection->pdo->inTransaction());
        }
        $builder = $this->builder($s);
        $artifact = $builder->capture(EntityId::generate(), EntityId::generate(), $query, null);
        self::assertSame(2, $artifact->rows);
        self::assertStringNotContainsString('Alex Example', json_encode($artifact));
    }

    public function testExportCanExceedStaticCaptureRowsWithoutRetainingAPlaintextResultSet(): void
    {
        $s = new SisFixture();
        $s->transactions->run(static function () use ($s): void {
            for ($i = 0; $i < 5001; $i++) {
                $s->sql->insert('sis_rooms', ['id' => EntityId::generate()->value, 'code' => 'R-' . $i,
                    'name' => 'Fictional room ' . $i, 'capacity' => 20, 'building_id' => null]);
            }
        });
        $definition = ['dataset' => 'rooms', 'columns' => [
            ['field' => 'room_code', 'label' => 'Room', 'aggregate' => 'none'],
        ], 'joins' => [], 'filters' => null, 'having' => null, 'sort' => [], 'distinct' => false];
        $source = new SqlRelationalReportSource($s->sql);
        $artifact = $this->builder($s)->capture(
            EntityId::generate(),
            EntityId::generate(),
            new ReportQuery($definition, $source->datasets()['rooms']),
            null
        );
        self::assertSame(5001, $artifact->rows);
        self::assertCount(102, $artifact->chunks);
        self::assertLessThan(100000, $artifact->bytes);
        self::assertStringNotContainsString('R-5000', implode('', $artifact->chunks));
        self::assertFalse($s->connection->pdo->inTransaction());
    }

    public function testReclaimedLeasePreventsAnEarlierWorkerFromPublishingOverItsReplacement(): void
    {
        $s = new SisFixture();
        $s->student();
        $report = $this->report($s);
        $plain = $this->service($s);
        $job = EntityId::generate();
        $plain->request($report, $job, 0);
        $capture = $this->createStub(ReportExportCapture::class);
        $capture->method('capture')->willReturnCallback(function ($id, $r, $query, $state) use ($s, $plain) {
            $artifact = $this->builder($s)->capture($id, $r, $query, $state);
            $s->clock->time = $s->clock->time->modify('+3 minutes');
            self::assertSame(1, $plain->work(true)['ready']);
            return $artifact;
        });
        self::assertSame(0, $this->service($s, $capture)->work(true)['ready']);
        self::assertSame('ready', $plain->latest($report)['status']);
        self::assertSame(2, (int) $s->sql->rows('sis_report_exports')[0]['attempts']);
        self::assertStringContainsString('Alex Example', implode('', $plain->download($report, $job)->chunks));
    }

    public function testRetentionDuringAnInterruptedCaptureCannotRestoreDeletedArtifacts(): void
    {
        $s = new SisFixture();
        $s->student();
        $report = $this->report($s);
        $plain = $this->service($s);
        $plain->request($report, EntityId::generate(), 0);
        $capture = $this->createStub(ReportExportCapture::class);
        $capture->method('capture')->willReturnCallback(function ($id, $r, $query, $state) use ($s) {
            $artifact = $this->builder($s)->capture($id, $r, $query, $state);
            $s->clock->time = $s->clock->time->modify('+1 day');
            $retention = new ReportExportRetention(new SqlReportExportRepository($s->sql), $s->transactions, $s->clock);
            self::assertSame(1, $retention->run(true)['removed']);
            return $artifact;
        });
        self::assertSame(0, $this->service($s, $capture)->work(true)['ready']);
        self::assertNull($plain->latest($report));
        self::assertSame([], $s->sql->rows('sis_report_exports'));
        self::assertSame([], $s->sql->rows('sis_report_export_chunks'));
    }

    public function testRepeatedlyInterruptedExportsStopWithoutReadingMoreSourceData(): void
    {
        $s = new SisFixture();
        $report = $this->report($s);
        $job = EntityId::generate();
        $this->service($s)->request($report, $job, 0);
        $s->sql->update('sis_report_exports', ['status' => 'running', 'attempts' => 3,
            'lease_until' => '2026-01-01T00:00:00+00:00'], ['id' => $job->value]);
        $capture = $this->createMock(ReportExportCapture::class);
        $capture->expects(self::never())->method('capture');
        $service = $this->service($s, $capture);
        self::assertSame(1, $service->work(true)['failed']);
        self::assertSame('failed', $service->latest($report)['status']);
        self::assertSame([], $s->sql->rows('sis_report_export_chunks'));
    }
    public function testHistoricalStudentExportRetainsCutoffAndEarlierBalanceAfterLaterActivity(): void
    {
        require_once dirname(__DIR__) . '/Support/HistoricalFinancialFixture.php';
        $f = new \Tests\Support\HistoricalFinancialFixture();
        $s = $f->sis;
        $account = $f->account();
        $account->post(
            EntityId::generate(),
            \Domain\Finance\Enum\EntryType::Charge,
            new \Domain\Finance\ValueObject\Money(10000, 'USD'),
            $s->access->actor
        );
        $f->save($account, '2026-08-03T10:00:00Z');
        $definition = $f->definition();
        $definition['columns'] = [
            ['field' => 'cutoff_utc', 'label' => 'Recorded cutoff UTC', 'aggregate' => 'none'],
            ['field' => 'currency', 'label' => 'Currency', 'aggregate' => 'none'],
            ['field' => 'balance_minor', 'label' => 'Balance in minor units', 'aggregate' => 'none'],
        ];
        $report = EntityId::generate();
        $f->reports()->save($report, EntityId::generate(), -1, 'Fictional historical export', $definition);
        $account->post(
            EntityId::generate(),
            \Domain\Finance\Enum\EntryType::Payment,
            new \Domain\Finance\ValueObject\Money(2500, 'USD'),
            $s->access->actor
        );
        $f->save($account, '2026-08-04T10:00:00Z');
        $service = $this->service($s);
        $job = $service->request($report, EntityId::generate(), 0);
        $events = $this->history($s);
        $service->work(true);
        $download = $service->download($report, new EntityId($job['id']));
        $csv = implode('', iterator_to_array($download->chunks));
        self::assertStringContainsString('2026-08-03 10:00:00', $csv);
        self::assertStringContainsString('USD,10000', $csv);
        self::assertStringNotContainsString('7500', $csv);
        self::assertSame($events, $this->history($s));
    }
}
