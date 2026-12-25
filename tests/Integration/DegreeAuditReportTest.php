<?php

declare(strict_types=1);

namespace Tests\Integration;

use Application\Http\Controller\PortalStudentProgressController;
use Application\Http\Controller\SisAcademicWorkController;
use Domain\DegreeAudit\Query\DegreeAuditDocumentQueryHandler;
use Domain\DegreeAudit\Query\DegreeProgressPreviewQueryHandler;
use Domain\DegreeAudit\Service\DegreeAuditDocuments;
use Domain\DegreeAudit\Service\DegreeProgressService;
use Domain\DegreeAudit\ValueObject\AuditRequirementsV3;
use Domain\DegreeAudit\ValueObject\DegreeAuditReport;
use Domain\Finance\ValueObject\Money;
use Domain\Portal\Query\StudentDegreeAuditDocumentQueryHandler;
use Domain\Portal\Service\StudentProgressService;
use Domain\Registration\Section;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transcript\ValueObject\TranscriptIssuer;
use Infrastructure\Documents\DegreeAuditPdfRenderer;
use Infrastructure\Persistence\Repository\SqlCampusRepository;
use Infrastructure\Persistence\Repository\SqlStudentRecordRepository;
use PHPUnit\Framework\TestCase;
use StudentRequirementsFixture;

/** The readable audit and its PDF come only from the evaluated review and record nothing. */
final class DegreeAuditReportTest extends TestCase
{
    private const array TABLES = [
        'sis_history_events',
        'sis_history_operations',
        'sis_history_streams',
        'sis_academic_credits',
        'sis_enrollments',
    ];

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/StudentRequirementsFixture.php';
        require_once dirname(__DIR__) . '/Support/DegreeProgressFixture.php';
    }

    public function testCompletedProgramListsAppliedCoursesPerGroupWithoutWriting(): void
    {
        $f = $this->institution();
        foreach ([0, 1, 2, 4] as $i) {
            $this->work($f, $i);
        }
        $before = $this->snapshot($f);
        $review = new DegreeProgressPreviewQueryHandler($this->progress($f))->handle(
            new \Domain\DegreeAudit\Query\DegreeProgressPreviewQuery($f->student, $f->assignment),
        );
        self::assertSame('feasible', $review['allocation']['outcome']);
        $report = $review['report'];
        self::assertSame($before, $this->snapshot($f));
        self::assertNotEmpty($report['groups']);
        foreach ($report['groups'] as $group) {
            self::assertSame(DegreeAuditReport::COMPLETED, $group['status']);
            self::assertNotEmpty($group['rows']);
        }
        $first = $review['allocation']['groups'][0]['placements'][0];
        $row = $report['groups'][0]['rows'][0];
        self::assertSame($first['course_code'], $row['course_code']);
        self::assertSame('completed', $row['status']);
        self::assertSame('A', $row['grade']);
        self::assertSame($first['credits_milli'], $row['credits_milli']);
        self::assertSame(['code' => 'applied', 'credits_milli' => $first['credits_milli']], $row['explanation']);
        foreach ($report['groups'] as $group) {
            self::assertNull($group['still_needed']);
            foreach ($group['rows'] as $listed) {
                self::assertIsString($listed['explanation']['code'] ?? null, 'Every row explains itself.');
            }
        }
        self::assertSame([], array_filter(
            $report['still_needed'],
            static fn(array $item): bool => $item['kind'] === 'group',
        ));
        self::assertSame(100, $report['progress']['requirements_percent']);
        $json = json_encode($report, JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString($f->student->value, $json);
        foreach ($review['records'] as $record) {
            self::assertStringNotContainsString($record['id'], $json);
        }
    }

    public function testIncompleteProgramShowsGroupStatusAndWhatIsStillNeeded(): void
    {
        $f = $this->institution();
        $this->work($f, 0);
        $this->work($f, 1, null);
        $view = $this->owner($f)->review($f->student, $f->assignment);
        self::assertSame('infeasible', $view['allocation']['outcome']);
        $report = $view['report'];
        $statuses = array_column($report['groups'], 'status');
        self::assertNotContains(DegreeAuditReport::COMPLETED, $statuses);
        self::assertContains(DegreeAuditReport::IN_PROGRESS, $statuses);
        $rows = array_merge(...array_column($report['groups'], 'rows'));
        self::assertContains('in_progress', array_column($rows, 'status'));
        self::assertContains('IP', array_column($rows, 'grade'));
        self::assertContains('in_progress', array_column(array_column($rows, 'explanation'), 'code'));
        self::assertNotEmpty(array_filter(array_column($report['groups'], 'still_needed')));
        self::assertStringNotContainsString('reason', json_encode($view, JSON_THROW_ON_ERROR));
        $kinds = array_column($report['still_needed'], 'kind');
        self::assertContains('group', $kinds);
        self::assertContains('minimum', $kinds);
        $credits = array_values(array_filter(
            $report['still_needed'],
            static fn(array $item): bool => ($item['key'] ?? null) === 'min_credits_milli',
        ))[0];
        self::assertSame(12000, $credits['required_milli']);
        self::assertGreaterThan(0, $credits['shortfall_milli']);
        self::assertLessThan(100, $report['progress']['requirements_percent']);
        self::assertSame([], $report['unused']);
    }

    public function testOwnerAndStaffDownloadAPrivateUnofficialPdf(): void
    {
        $f = $this->institution();
        $this->work($f, 0);
        $before = $this->snapshot($f);
        $documents = $this->documents($f);
        $owner = new PortalStudentProgressController($this->bus(
            new StudentDegreeAuditDocumentQueryHandler($this->owner($f), $documents),
        ));
        $response = $owner->document($f->student->value, $f->assignment->value);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/pdf', $response->getHeaderLine('Content-Type'));
        self::assertSame('private, no-store', $response->getHeaderLine('Cache-Control'));
        self::assertStringContainsString('attachment', $response->getHeaderLine('Content-Disposition'));
        self::assertStringStartsWith('%PDF', (string) $response->getBody());
        self::assertSame($before, $this->snapshot($f));

        $staff = new SisAcademicWorkController($this->bus(
            new DegreeAuditDocumentQueryHandler($this->progress($f), $documents),
        ));
        $response = $staff->document($f->student->value, $f->assignment->value);
        self::assertSame('application/pdf', $response->getHeaderLine('Content-Type'));
        self::assertSame('private, no-store', $response->getHeaderLine('Cache-Control'));
        self::assertStringStartsWith('%PDF', (string) $response->getBody());
    }

    public function testPdfShowsTheStudentProgramGroupsAndUnofficialNotice(): void
    {
        $f = $this->institution();
        $this->work($f, 0);
        $view = $this->owner($f)->review($f->student, $f->assignment);
        $html = new DegreeAuditPdfRenderer()->html([
            'institution' => 'Fictional <College>',
            'student' => ['name' => 'Fictional Learner', 'institutional_id' => 'FIX-0001'],
            'as_of' => '2026-12-23',
            'reports' => [['label' => null] + $view['report']],
        ]);
        self::assertStringContainsString('Fictional &lt;College&gt;', $html);
        self::assertStringContainsString('Fictional Learner', $html);
        self::assertStringContainsString('FIX-0001', $html);
        self::assertStringContainsString('Unofficial degree audit', $html);
        self::assertStringContainsString(htmlspecialchars($view['report']['groups'][0]['name']), $html);
        self::assertStringContainsString($view['report']['groups'][0]['rows'][0]['course_code'], $html);
        self::assertStringContainsString('Required for this group and not completed yet.', $html);
        self::assertStringContainsString('class="group-needed"', $html);
        self::assertStringNotContainsString('<script', $html);
    }

    public function testAnotherSignedInPersonCannotDownloadTheOwnersAudit(): void
    {
        $f = $this->institution();
        $this->work($f, 0);
        $s = $f->f->sis;
        $other = $s->user();
        $s->legacyPerson($other, 'Other', 'Owner');
        $s->access->actor = $other;
        $handler = new StudentDegreeAuditDocumentQueryHandler($this->owner($f), $this->documents($f));
        $this->expectException(AccessDeniedException::class);
        $handler->handle(new \Domain\Portal\Query\StudentDegreeAuditDocumentQuery($f->student, $f->assignment));
    }

    public function testReportIsOmittedWhenTheReviewIsNotReady(): void
    {
        self::assertNull(DegreeAuditReport::fromProgress(['status' => 'needs_selection']));
        self::assertSame(['status' => 'limited'], DegreeAuditReport::attach(['status' => 'limited']));
    }

    private function progress(StudentRequirementsFixture $f): DegreeProgressService
    {
        return \DegreeProgressFixture::service(
            $f->f->sis,
            $f->f->history,
            $f->service,
            $f->f->catalog->fixture->cipher,
        );
    }

    private function owner(StudentRequirementsFixture $f): StudentProgressService
    {
        $s = $f->f->sis;
        return new StudentProgressService(
            new SqlCampusRepository($s->sql, $s->clock, new \Infrastructure\Portal\SymfonyContentMarkup()),
            new SqlStudentRecordRepository($s->sql),
            $this->progress($f),
            $s->access,
        );
    }

    private function documents(StudentRequirementsFixture $f): DegreeAuditDocuments
    {
        $s = $f->f->sis;
        return new DegreeAuditDocuments(
            $s->admissions,
            new TranscriptIssuer('Fictional College'),
            new DegreeAuditPdfRenderer(),
            $s->clock,
        );
    }

    private function bus(\Codefy\QueryBus\QueryHandler $handler): \Codefy\QueryBus\QueryBus
    {
        return new class ($handler) implements \Codefy\QueryBus\QueryBus {
            public function __construct(private \Codefy\QueryBus\QueryHandler $handler)
            {
            }

            public function execute(\Codefy\QueryBus\Query $query): mixed
            {
                return $this->handler->handle($query);
            }
        };
    }

    /** @return array<string,list<array<string,mixed>>> */
    private function snapshot(StudentRequirementsFixture $f): array
    {
        $rows = [];
        foreach (self::TABLES as $table) {
            $rows[$table] = $f->f->sis->sql->rows($table);
        }
        return $rows;
    }

    private function institution(): StudentRequirementsFixture
    {
        $f = new StudentRequirementsFixture();
        $f->f->sis->gradeScale([
            ['code' => 'A', 'min_score_milli' => 90000, 'max_score_milli' => 100000, 'points_milli' => 4000,
                'passes' => true, 'counts_gpa' => true],
            ['code' => 'B', 'min_score_milli' => 80000, 'max_score_milli' => 89999, 'points_milli' => 3000,
                'passes' => true, 'counts_gpa' => true],
            ['code' => 'F', 'min_score_milli' => 0, 'max_score_milli' => 79999, 'points_milli' => 0,
                'passes' => false, 'counts_gpa' => true],
            ['code' => 'TR', 'min_score_milli' => null, 'max_score_milli' => null, 'points_milli' => 0,
                'passes' => true, 'counts_gpa' => false],
        ]);
        $d = $f->f->definition;
        $d['min_credits_milli'] = 12000;
        $d['min_resident_milli'] = 6000;
        $d['min_cumulative_gpa_milli'] = $d['min_overall_gpa_milli'] = 3500;
        $d['policies']['transfer_overall_gpa'] = 'include_eligible';
        $row = $f->f->degrees->view($f->f->degree);
        $f->f->degrees->save($f->f->degree, $row['revision'], new AuditRequirementsV3($d));
        $f->version = new EntityId($f->f->publishDegree()['operation_id']);
        $f->assign();
        return $f;
    }

    private function work(StudentRequirementsFixture $f, int $index, ?string $grade = 'A'): void
    {
        $s = $f->f->sis;
        $c = $f->f->groupDefinition['courses'][$index];
        $section = new Section(
            EntityId::generate(),
            new EntityId($c['course_id']),
            $s->term,
            $s->access->actor,
            'FICTIONAL.' . $index,
            20,
            true,
            true,
            new Money(0, 'USD'),
        );
        $s->registration->addSection($section);
        $bindings = $f->f->catalog->bindings();
        $review = $bindings->review($section->id, new EntityId($c['version_id']), 'Fictional retained offering.');
        $bindings->commit($section->id, $review['review_token']);
        $enrollment = $s->service->register($f->student, $section->id)->id;
        if ($grade === null) {
            return;
        }
        $choices = array_column(
            $s->academicCredits()->choices($f->student, $section->id, $enrollment)['items'],
            'id',
            'code',
        );
        $review = $s->academicCredits()
            ->review($f->student, $section->id, $enrollment, new EntityId($choices[$grade]), 0);
        $s->academicCredits()->commit($f->student, $section->id, $review['review_token']);
    }
}
