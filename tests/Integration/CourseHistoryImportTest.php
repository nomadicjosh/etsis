<?php

declare(strict_types=1);

namespace Tests\Integration;

use DateTimeImmutable;
use Domain\AcademicRecord\Event\ImportedAcademicCreditWasCorrected;
use Domain\AcademicRecord\Event\ImportedAcademicCreditWasEstablished;
use Domain\AcademicRecord\ImportedAcademicCredit;
use Domain\AcademicRecord\ValueObject\ImportedAcademicCreditId;
use Domain\Catalog\Course;
use Domain\Import\Event\CourseHistoryWasImported;
use Domain\Import\Event\ImportedCourseHistoryWasCorrected;
use Domain\Import\Event\ImportedCourseHistoryWasRejected;
use Domain\Import\Event\ImportedCourseHistoryWasVerified;
use Domain\Import\ImportedCourseHistoryRecord;
use Domain\Import\Service\CourseHistoryImportService;
use Domain\Import\ValueObject\ImportedCourseHistoryRecordId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transfer\Event\TransferCreditWasEstablished;
use Domain\Transfer\ValueObject\TransferCreditId;
use PHPUnit\Framework\TestCase;
use SisFixture;
use Tests\Support\MessyLegacyExport;

final class CourseHistoryImportTest extends TestCase
{
    private const string REASON = 'Fictional move of course history from the older system';

    /** @return array{0:SisFixture,1:EntityId,2:array<string,EntityId>} */
    private function fixture(): array
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
        require_once dirname(__DIR__) . '/Support/MessyLegacyExport.php';
        $f = new SisFixture();
        $grade = static fn(string $code, int $points, bool $passes, bool $gpa, ?int $lo, ?int $hi): array => [
            'code' => $code, 'min_score_milli' => $lo, 'max_score_milli' => $hi, 'points_milli' => $points,
            'passes' => $passes, 'counts_gpa' => $gpa,
        ];
        $f->gradeScale([
            $grade('A', 4000, true, true, 90000, 100000),
            $grade('B', 3000, true, true, 80000, 89999),
            $grade('W', 0, false, false, null, null),
            $grade('I', 0, false, false, null, null),
        ]);
        $f->sql->insert('sis_terms', ['id' => EntityId::generate()->value, 'code' => '2025FA',
            'starts_on' => '2025-08-20', 'ends_on' => '2025-12-19', 'add_drop_ends_on' => '2025-09-01']);
        $f->sql->insert('sis_terms', ['id' => EntityId::generate()->value, 'code' => '2027SP',
            'starts_on' => '2027-01-15', 'ends_on' => '2027-05-10', 'add_drop_ends_on' => '2027-01-30']);
        $courses = [];
        foreach (
            ['HIST-101' => 'World History', 'MATH-110' => 'College Algebra', 'ARTS-100' => 'Drawing',
            'ELEC-100' => 'General Elective'] as $code => $title
        ) {
            $courses[$code] = EntityId::generate();
            $f->registration->addCourse(new Course($courses[$code], $code, $title, 3000));
        }
        // Students first: L-1001 verified, L-1014 left unverified, as in a staged migration.
        $students = $f->studentImports();
        $request = ['source' => 'Legacy-SIS', 'csv' => MessyLegacyExport::students(',', true, [
            'clean active, trailing spaces, lower-case codes', 'inactive',
        ]), 'mapping' => MessyLegacyExport::STUDENT_MAPPING, 'delimiter' => ',', 'reason' => self::REASON,
            'mode' => 'add', 'choices' => []];
        $preview = $students->preview($request);
        $students->commit($request + ['job_id' => EntityId::generate()->value], $preview['review_token']);
        $record = $f->sql->one('sis_student_imports', ['external_id' => 'L-1001']);
        $f->importedStudentReview()->verify(new EntityId($record['id']), 1, self::REASON);
        $student = new EntityId($f->sql->one('sis_student_imports', ['external_id' => 'L-1001'])['student_id']);
        $f->clock->time = new DateTimeImmutable('2027-01-10T10:00:00-07:00');
        return [$f, $student, $courses];
    }

    private function request(
        string $target,
        string $csv,
        array $mapping,
        string $mode = 'add',
        bool $verify = false,
        array $skip = []
    ): array {
        return ['target' => $target, 'source' => 'Legacy-SIS', 'csv' => $csv, 'mapping' => $mapping,
            'delimiter' => ',', 'reason' => self::REASON, 'mode' => $mode, 'verify' => $verify,
            'choices' => array_map(static fn(string $id): array => ['external_id' => $id, 'action' => 'skip'], $skip)];
    }

    private function courses(?array $labels, string $mode = 'add', bool $verify = false): array
    {
        return $this->request(
            CourseHistoryImportService::COURSES,
            MessyLegacyExport::courseHistory($labels),
            MessyLegacyExport::COURSE_HISTORY_MAPPING,
            $mode,
            $verify
        );
    }

    private function confirm(CourseHistoryImportService $service, array $request, ?EntityId $job = null): array
    {
        $preview = $service->preview($request);
        self::assertTrue($preview['ready'], json_encode($preview['plan']));
        return $service->commit(
            $request + ['job_id' => ($job ?? EntityId::generate())->value],
            $preview['review_token']
        );
    }

    private function stream(SisFixture $f, StreamReference $stream): array
    {
        return array_map(static fn($stored) => $stored->event, $f->historyStore()->page($stream)->events);
    }

    private function work(SisFixture $f, EntityId $student): \Domain\DegreeAudit\ValueObject\AcademicInputSet
    {
        return $f->inputVerifier()->verify($student, new HistoryReadBudget());
    }

    private const array CLEAN = ['clean A, lower-case codes and spaces', 'decimal comma credits',
        'withdrawn grade, repeat in a later term', 'incomplete grade'];

    public function testMessyExportReviewShowsEveryProblemAndRecordsNothing(): void
    {
        [$f, $student] = $this->fixture();
        $events = $f->sql->rows('sis_history_events');
        $preview = $f->courseHistoryImports()->preview($this->courses(null));
        $actions = [];
        foreach ($preview['plan'] as $item) {
            $actions[$item['external_id']] = [$item['action'], $item['hold'] ?? false];
        }
        self::assertSame(['create', false], $actions['C-2']);
        self::assertSame(3500, $preview['plan'][1]['facts']['attempted_milli']);
        self::assertSame(['create', false], $actions['C-3']);
        self::assertSame(['create', false], $actions['C-4']);
        self::assertSame('conflict', $actions['C-5'][0]);
        self::assertStringContainsString('No grade is guessed', $preview['plan'][4]['message']);
        self::assertSame('conflict', $actions['C-6'][0]);
        self::assertStringContainsString('registration', $preview['plan'][5]['message']);
        self::assertSame('conflict', $actions['C-7'][0]);
        self::assertSame('conflict', $actions['C-8'][0]);
        self::assertSame('conflict', $actions['c-8'][0]);
        self::assertSame('conflict', $actions['C-9'][0]);
        self::assertStringContainsString('Verify the imported student first', $preview['plan'][9]['message']);
        self::assertSame(['create', true], $actions['C-10']);
        self::assertSame('invalid', $actions['C-11'][0]);
        self::assertSame('invalid', $actions['C-12'][0]);
        // C-1 and C-13 name the same course and term for one student: the file is corrected first.
        self::assertSame('conflict', $actions['C-1'][0]);
        self::assertSame('conflict', $actions['C-13'][0]);
        self::assertFalse($preview['ready']);
        self::assertNull($preview['review_token']);
        self::assertSame($events, $f->sql->rows('sis_history_events'));
        self::assertSame([], $f->sql->rows('sis_course_history_imports'));
        self::assertSame([], $this->work($f, $student)->items);
    }

    public function testImportedRowsAreHonestFactsThatCountNowhereUntilVerified(): void
    {
        [$f, $student] = $this->fixture();
        $credits = $f->sql->rows('sis_academic_credits');
        $result = $this->confirm($f->courseHistoryImports(), $this->courses(self::CLEAN));
        self::assertSame(['imported' => 4, 'linked' => 0, 'skipped' => 0, 'omitted' => 0], $result);
        $rows = $f->sql->rows('sis_course_history_imports');
        self::assertCount(4, $rows);
        self::assertSame(['unverified'], array_values(array_unique(array_column($rows, 'state'))));
        $record = $f->sql->one('sis_course_history_imports', ['external_id' => 'C-1']);
        self::assertSame(['course', 'legacy-sis', 'A', 3000, $student->value], [$record['kind'], $record['source'],
            $record['grade_code'], (int) $record['attempted_milli'], $record['student_id']]);
        $events = $this->stream($f, new StreamReference(
            new ImportedCourseHistoryRecordId($record['id']),
            ImportedCourseHistoryRecord::STREAM,
        ));
        self::assertCount(1, $events);
        self::assertInstanceOf(CourseHistoryWasImported::class, $events[0]);
        self::assertSame('C-1', $events[0]->payload()['source_record']);
        // Nothing reaches the academic record, registrations, charges or the student's coursework.
        self::assertSame($credits, $f->sql->rows('sis_academic_credits'));
        self::assertSame([], $f->sql->rows('sis_enrollments'));
        self::assertSame([], $f->sql->rows('sis_imported_course_credits'));
        self::assertSame([], $this->work($f, $student)->items);
        self::assertSame([], $f->sql->rows('sis_standing_rechecks'));
    }

    public function testVerifyingAStudentAcceptsImportedCreditThatCountsLikeOtherCoursework(): void
    {
        [$f, $student, $courses] = $this->fixture();
        $job = EntityId::generate();
        $this->confirm($f->courseHistoryImports(), $this->courses(self::CLEAN), $job);
        $review = $f->importedCourseHistoryReview();
        $view = $review->student($student);
        self::assertCount(4, $view['items']);
        self::assertNull($view['gpa_before']);
        // (3 x 4.0 + 3.5 x 3.0) / 6.5 GPA credits; W and I do not count toward the GPA.
        self::assertSame('3.461', $view['gpa_after']);
        try {
            $review->verifyStudent($student, null, 3, self::REASON);
            self::fail('A stale count must verify nothing.');
        } catch (ConcurrentModificationException) {
        }
        self::assertSame([], $f->sql->rows('sis_imported_course_credits'));
        self::assertSame(['verified' => 4], $review->verifyStudent($student, null, 4, self::REASON));
        $record = $f->sql->one('sis_course_history_imports', ['external_id' => 'C-1']);
        self::assertSame(['verified', 2], [$record['state'], (int) $record['version']]);
        $credit = $f->sql->one('sis_academic_credits', ['id' => $record['credit_id']]);
        self::assertSame(['institutional', $record['id'], 'HIST-101', 3000, 3000, 12000], [$credit['credit_type'],
            $credit['source_id'], $credit['course_code'], (int) $credit['attempted_milli'],
            (int) $credit['completed_milli'], (int) $credit['grade_points_milli']]);
        // Honest provenance: one imported-credit fact, attributed to the verifier, never a registration or posting.
        $events = $this->stream($f, new StreamReference(
            new ImportedAcademicCreditId($record['credit_id']),
            ImportedAcademicCredit::STREAM,
        ));
        self::assertCount(1, $events);
        self::assertInstanceOf(ImportedAcademicCreditWasEstablished::class, $events[0]);
        self::assertSame(['legacy-sis', 'C-1', $record['id'], '2025FA'], [
            $events[0]->payload()['provenance']['source'], $events[0]->payload()['provenance']['source_record'],
            $events[0]->payload()['provenance']['import_record_id'], $events[0]->payload()['provenance']['term_code'],
        ]);
        $stored = $f->historyStore()->page(new StreamReference(
            new ImportedAcademicCreditId($record['credit_id']),
            ImportedAcademicCredit::STREAM,
        ))->events[0];
        self::assertSame($f->access->actor->value, $stored->context->actor?->value);
        self::assertSame(self::REASON, $stored->context->reason);
        $import = $this->stream($f, new StreamReference(
            new ImportedCourseHistoryRecordId($record['id']),
            ImportedCourseHistoryRecord::STREAM,
        ));
        self::assertInstanceOf(ImportedCourseHistoryWasVerified::class, $import[1]);
        self::assertSame([], $f->sql->rows('sis_enrollments'));
        self::assertSame([], $f->sql->rows('sis_academic_credit_streams'));
        // The shared verifier, which GPA, standing, degree progress, transcripts and prerequisites read, sees them.
        $work = $this->work($f, $student);
        self::assertSame('verified', $work->status->value);
        self::assertCount(4, $work->items);
        $byCourse = [];
        foreach ($work->items as $item) {
            $byCourse[$item['course_code'] . '/' . $item['term_code']] = $item;
        }
        self::assertSame('institutional', $byCourse['HIST-101/2025FA']['credit_type']);
        self::assertSame('A', $byCourse['HIST-101/2025FA']['grade']['code']);
        self::assertFalse($byCourse['HIST-101/2025FA']['earlier_history_unknown']);
        self::assertSame(0, $byCourse['HIST-101/2026FA']['completed_milli']);
        $gpa = new \Domain\Transcript\Service\TranscriptGpaService(
            new \Domain\Gradebook\Service\RetainedGradingReader($f->historyStore()),
        )->summarize($work->items, new HistoryReadBudget());
        // The transcript GPA uses the retained grading policy: (12 + 10.5) / 6.5 = 3.461.
        self::assertSame('determined', $gpa['review']['status']);
        self::assertSame(6500, $gpa['review']['groups'][0]['gpa_credits_milli']);
        self::assertSame(3461, $gpa['review']['value_milli']);
        // Attributed to the student's program and queued for the standing check in the same transaction.
        self::assertCount(4, $f->sql->rows('sis_standing_rechecks', ['student_id' => $student->value]));
        $assignment = $f->workPursuits()->activePursuit($student);
        $scoped = $f->workPursuits()->forPursuit($work, $student, $assignment, new HistoryReadBudget());
        self::assertCount(4, $scoped->items);
        // Replay rebuilds the same credit from its events.
        $rebuilt = $f->importedCredits()->load(new EntityId($record['credit_id']));
        self::assertSame($rebuilt->credit(), $f->importedCredits()->assertProjection($rebuilt));
        unset($courses);
    }

    public function testTamperedImportedCreditRowIsCaughtByTheSharedVerifier(): void
    {
        [$f, $student] = $this->fixture();
        $this->confirm($f->courseHistoryImports(), $this->courses(['clean A, lower-case codes and spaces']));
        $f->importedCourseHistoryReview()->verifyStudent($student, null, 1, self::REASON);
        $record = $f->sql->one('sis_course_history_imports', ['external_id' => 'C-1']);
        $f->sql->update('sis_academic_credits', ['grade_points_milli' => 9000], ['id' => $record['credit_id']]);
        $this->expectException(CorruptHistoryException::class);
        $this->work($f, $student);
    }

    public function testVerifyAsImportedVerifiesPassingRowsAndHoldsQuestionableOnes(): void
    {
        [$f, $student] = $this->fixture();
        $request = $this->courses([...self::CLEAN, 'earned credits disagree with the grade'], verify: true);
        $preview = $f->courseHistoryImports()->preview($request);
        self::assertSame('Import and verify.', $preview['plan'][0]['message']);
        self::assertSame(1, $preview['summary']['hold']);
        $this->confirm($f->courseHistoryImports(), $request);
        $states = array_column($f->sql->rows('sis_course_history_imports'), 'state', 'external_id');
        self::assertSame(['C-1' => 'verified', 'C-10' => 'unverified', 'C-2' => 'verified', 'C-3' => 'verified',
            'C-4' => 'verified'], self::sorted($states));
        self::assertCount(4, $this->work($f, $student)->items);
        $stored = $f->historyStore()->page(new StreamReference(
            new ImportedCourseHistoryRecordId(
                $f->sql->one('sis_course_history_imports', ['external_id' => 'C-2'])['id'],
            ),
            ImportedCourseHistoryRecord::STREAM,
        ))->events;
        self::assertSame($f->access->actor->value, $stored[1]->context->actor?->value);
    }

    public function testVerifyAsImportedNeedsTheVerifyDuty(): void
    {
        [$f] = $this->fixture();
        $f->access->staff = false;
        $f->access->grants = ['sis:import:manage', 'sis:student:read'];
        $request = $this->courses(self::CLEAN, verify: true);
        try {
            $f->courseHistoryImports()->preview($request);
            self::fail('Verifying while importing needs the verify duty.');
        } catch (AccessDeniedException) {
        }
        // Without the checkbox the same importer may bring the rows in unverified.
        self::assertTrue($f->courseHistoryImports()->preview($this->courses(self::CLEAN))['ready']);
        $this->confirm($f->courseHistoryImports(), $this->courses(self::CLEAN));
        $review = $f->importedCourseHistoryReview();
        $student = new EntityId($f->sql->rows('sis_course_history_imports')[0]['student_id']);
        $this->expectException(AccessDeniedException::class);
        $review->verifyStudent($student, null, 4, self::REASON);
    }

    public function testRejectKeepsTheRowAndUpdateModeChangesOnlyUnverifiedRows(): void
    {
        [$f, $student] = $this->fixture();
        $this->confirm($f->courseHistoryImports(), $this->courses(['clean A, lower-case codes and spaces',
            'decimal comma credits']));
        $c2 = $f->sql->one('sis_course_history_imports', ['external_id' => 'C-2']);
        $f->importedCourseHistoryReview()->reject(new EntityId($c2['id']), 1, self::REASON);
        $c2 = $f->sql->one('sis_course_history_imports', ['external_id' => 'C-2']);
        self::assertSame(['rejected', 2], [$c2['state'], (int) $c2['version']]);
        self::assertInstanceOf(ImportedCourseHistoryWasRejected::class, $this->stream($f, new StreamReference(
            new ImportedCourseHistoryRecordId($c2['id']),
            ImportedCourseHistoryRecord::STREAM,
        ))[1]);
        // Update mode: C-1 changes grade (unverified, corrected with the original kept); C-2 is rejected.
        $csv = str_replace(',a' . "\r\n", ',B' . "\r\n", MessyLegacyExport::courseHistory([
            'clean A, lower-case codes and spaces',
        ]));
        $request = $this->request(
            CourseHistoryImportService::COURSES,
            $csv,
            MessyLegacyExport::COURSE_HISTORY_MAPPING,
            'update'
        );
        $preview = $f->courseHistoryImports()->preview($request);
        self::assertSame('update', $preview['plan'][0]['action'], json_encode($preview['plan']));
        $this->confirm($f->courseHistoryImports(), $request);
        $c1 = $f->sql->one('sis_course_history_imports', ['external_id' => 'C-1']);
        self::assertSame(['B', 2], [$c1['grade_code'], (int) $c1['version']]);
        $events = $this->stream($f, new StreamReference(
            new ImportedCourseHistoryRecordId($c1['id']),
            ImportedCourseHistoryRecord::STREAM,
        ));
        self::assertInstanceOf(ImportedCourseHistoryWasCorrected::class, $events[1]);
        self::assertSame(['A', 'B'], [$events[1]->payload()['before']['grade_code'],
            $events[1]->payload()['after']['grade_code']]);
        $rejected = $f->courseHistoryImports()->preview($this->courses(['decimal comma credits'], 'update'));
        self::assertSame('conflict', $rejected['plan'][0]['action']);
        // Verified rows are refused; corrections go through the academic record.
        $f->importedCourseHistoryReview()->verifyStudent($student, null, 1, self::REASON);
        $after = $f->courseHistoryImports()->preview(
            $this->courses(['clean A, lower-case codes and spaces'], 'update'),
        );
        self::assertSame('conflict', $after['plan'][0]['action']);
        self::assertStringContainsString('verified', $after['plan'][0]['message']);
    }

    public function testCorrectingVerifiedImportedGradeRetainsTheOriginal(): void
    {
        [$f, $student] = $this->fixture();
        $this->confirm($f->courseHistoryImports(), $this->courses(['clean A, lower-case codes and spaces']));
        $review = $f->importedCourseHistoryReview();
        $review->verifyStudent($student, null, 1, self::REASON);
        $record = $f->sql->one('sis_course_history_imports', ['external_id' => 'C-1']);
        $view = $review->credit(new EntityId($record['id']));
        self::assertSame([1, 'A'], [$view['version'], $view['grade_code']]);
        $review->correct(new EntityId($record['id']), 1, 3000, 'b', 'Fictional transcription error found');
        $view = $review->credit(new EntityId($record['id']));
        self::assertSame([2, 'B', 'A'], [$view['version'], $view['grade_code'], $view['original_grade_code']]);
        $events = $this->stream($f, new StreamReference(
            new ImportedAcademicCreditId($record['credit_id']),
            ImportedAcademicCredit::STREAM,
        ));
        self::assertInstanceOf(ImportedAcademicCreditWasCorrected::class, $events[1]);
        self::assertSame('A', $events[0]->payload()['grade']['code']);
        self::assertSame(9000, (int) $f->sql->one('sis_academic_credits', ['id' => $record['credit_id']])[
            'grade_points_milli'
        ]);
        self::assertSame('B', $this->work($f, $student)->items[0]['grade']['code']);
        self::assertCount(2, $f->sql->rows('sis_standing_rechecks', ['student_id' => $student->value]));
        $this->expectException(ConcurrentModificationException::class);
        $review->correct(new EntityId($record['id']), 1, 3000, 'A', 'Stale correction');
    }

    public function testTransferCreditIsVerifiedAsTransferCreditWithoutAnEquivalencyRule(): void
    {
        [$f, $student] = $this->fixture();
        $request = $this->request(
            CourseHistoryImportService::TRANSFERS,
            MessyLegacyExport::transfers(),
            MessyLegacyExport::TRANSFER_MAPPING
        );
        $preview = $f->courseHistoryImports()->preview($request);
        $actions = array_column($preview['plan'], 'action', 'external_id');
        self::assertSame(['T-1' => 'create', 'T-2' => 'create', 'T-3' => 'invalid', 'T-4' => 'conflict',
            'T-5' => 'conflict'], $actions);
        $request = $this->request(CourseHistoryImportService::TRANSFERS, MessyLegacyExport::transfers([
            'clean transfer', 'general elective equivalent',
        ]), MessyLegacyExport::TRANSFER_MAPPING, verify: true);
        $this->confirm($f->courseHistoryImports(), $request);
        $t1 = $f->sql->one('sis_course_history_imports', ['external_id' => 'T-1']);
        self::assertSame(['verified', 'Riverbend Community College', 'HIS 110', 'A-', '2025-12-19'], [
            $t1['state'], $t1['institution_name'], $t1['external_course_code'], $t1['recorded_grade'],
            $t1['completed_on'],
        ]);
        $events = $this->stream($f, new StreamReference(new TransferCreditId($t1['id']), 'transfer_credit'));
        self::assertInstanceOf(TransferCreditWasEstablished::class, $events[0]);
        self::assertSame('imported', $events[0]->payload()['provenance']);
        self::assertNull($events[0]->payload()['source']['equivalency']);
        self::assertSame('T-1', $events[0]->payload()['source']['imported']['source_record']);
        self::assertSame([], $f->sql->rows('sis_transfer_awards'));
        self::assertSame('imported', $f->sql->one('sis_transfer_sources', ['id' => $t1['id']])['source_kind']);
        $work = $this->work($f, $student);
        self::assertSame('verified', $work->status->value);
        self::assertCount(2, $work->items);
        self::assertSame(['transfer'], array_values(array_unique(array_column($work->items, 'credit_type'))));
        self::assertSame(7000, array_sum(array_column($work->items, 'completed_milli')));
        $record = $f->transferCredits()->verified(
            $f->sql->one('sis_transfer_sources', ['id' => $t1['id']]) + ['credit' => []],
        );
        self::assertSame('imported', $record['source_kind']);
    }

    public function testVerifiedImportedTransferIsAmendedThroughTheTransferCorrectionPath(): void
    {
        [$f, $student] = $this->fixture();
        $this->confirm($f->courseHistoryImports(), $this->request(
            CourseHistoryImportService::TRANSFERS,
            MessyLegacyExport::transfers(['clean transfer']),
            MessyLegacyExport::TRANSFER_MAPPING,
            verify: true,
        ));
        $award = new EntityId($f->sql->one('sis_course_history_imports', ['external_id' => 'T-1'])['id']);
        $config = \Qubus\Config\Collection::factory([]);
        $config->setConfigKey('app', [
            'crypto_key' => \Defuse\Crypto\Key::createNewRandomKey()->saveToAsciiSafeString(),
        ]);
        $cipher = new \Infrastructure\Communications\DefuseMessageCipher($config);
        $service = new \Domain\Transfer\Service\TransferAwardService(
            new \Infrastructure\Persistence\Repository\SqlTransferAwardRepository($f->sql, $f->gradeCatalog()),
            $f->registration,
            $f->access,
            $f->transactions,
            $f->audit,
            $cipher,
            $f->clock,
            $f->transferCredits(),
            new \Domain\Shared\Service\ReviewProof($cipher, $f->clock),
        );
        $change = new \Domain\Transfer\ValueObject\AwardChange('amend', 4000, 'B', 'Fictional evaluation review.');
        $review = $service->preview($student, $award, $change);
        $service->confirm(
            $student,
            $award,
            new EntityId($review['operation_id']),
            $change,
            $review['revision'],
            $review['review_token'],
        );
        $events = $this->stream($f, new StreamReference(new TransferCreditId($award->value), 'transfer_credit'));
        self::assertCount(2, $events);
        self::assertSame('imported', $events[0]->payload()['provenance']);
        self::assertSame(3000, $events[0]->payload()['credit']['attempted_milli']);
        $work = $this->work($f, $student);
        self::assertSame([4000, 'B'], [$work->items[0]['attempted_milli'], $work->items[0]['grade']['code']]);
    }

    public function testBulkVerificationCoversStudentsOfOneJobWithTheStatedCount(): void
    {
        [$f, $student] = $this->fixture();
        $job = EntityId::generate();
        $this->confirm($f->courseHistoryImports(), $this->courses(self::CLEAN), $job);
        $review = $f->importedCourseHistoryReview();
        self::assertSame(1, $review->page('unverified', $job)['job_students']);
        try {
            $review->verifyJob($job, 2, self::REASON);
            self::fail('A stale student count verifies nothing.');
        } catch (ConcurrentModificationException) {
        }
        self::assertSame(
            ['students' => 1, 'verified' => 4, 'remaining' => 0],
            $review->verifyJob($job, 1, self::REASON)
        );
        self::assertCount(4, $this->work($f, $student)->items);
    }

    public function testResubmittingTheSameFileDoesNotDuplicate(): void
    {
        [$f] = $this->fixture();
        $this->confirm($f->courseHistoryImports(), $this->courses(self::CLEAN));
        $again = $f->courseHistoryImports()->preview($this->courses(self::CLEAN));
        self::assertSame(['conflict'], array_values(array_unique(array_column($again['plan'], 'action'))));
        self::assertCount(4, $f->sql->rows('sis_course_history_imports'));
    }

    public function testStudentImportCanVerifyRecordsAsTheyAreImported(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
        require_once dirname(__DIR__) . '/Support/MessyLegacyExport.php';
        $f = new SisFixture();
        $service = $f->studentImports();
        $request = ['source' => 'Legacy-SIS', 'csv' => MessyLegacyExport::students(',', true, [
            'clean active, trailing spaces, lower-case codes',
        ]), 'mapping' => MessyLegacyExport::STUDENT_MAPPING, 'delimiter' => ',', 'reason' => self::REASON,
            'mode' => 'add', 'choices' => [], 'verify' => true];
        $preview = $service->preview($request);
        self::assertStringContainsString('verify this student', $preview['plan'][0]['message']);
        $service->commit($request + ['job_id' => EntityId::generate()->value], $preview['review_token']);
        $record = $f->sql->one('sis_student_imports', ['external_id' => 'L-1001']);
        self::assertSame(['verified', 2], [$record['state'], (int) $record['version']]);
        self::assertCount(1, $f->sql->rows('sis_students'));
        self::assertSame($f->access->actor->value, $record['decided_by']);
    }

    public function testQueuedImportVerifiesInServerBatchesAndResubmittingChangesNothing(): void
    {
        [$f, $student] = $this->fixture();
        require_once dirname(__DIR__) . '/Support/ImportRecoveryServices.php';
        require_once dirname(__DIR__) . '/Support/PhotoFixture.php';
        $services = new \Tests\Support\ImportRecoveryServices($f);
        $services->prepare();
        $roles = new \Infrastructure\Persistence\Repository\SqlAccessRepository($f->sql);
        foreach (['sis:student:read', 'sis:gradebook:amend'] as $name) {
            $permission = $f->sql->one('sis_access_permissions', ['name' => $name]);
            $roles->assign(
                \Domain\Access\Enum\GrantKind::UserPermission,
                $f->access->actor,
                new EntityId($permission['id']),
                true,
            );
        }
        $csv = MessyLegacyExport::BOM . implode(',', MessyLegacyExport::COURSE_HISTORY_HEADERS) . "\r\n";
        for ($i = 1; $i <= 27; $i++) {
            $code = sprintf('QH-%03d', $i);
            $f->registration->addCourse(new Course(EntityId::generate(), $code, "Queued course $i", 3000));
            $csv .= "Q-$i,L-1001,2025FA,$code,,3,,A\r\n";
        }
        $request = CourseHistoryImportService::request($this->request(
            CourseHistoryImportService::COURSES,
            $csv,
            MessyLegacyExport::COURSE_HISTORY_MAPPING,
            verify: true,
        ));
        $request['choices'] = [];
        $queue = $services->queue();
        $review = $queue->stage(CourseHistoryImportService::COURSES, $request, $f->courseHistoryImports()
            ->preview($request));
        self::assertSame([], $f->sql->rows('sis_course_history_imports'));
        self::assertSame('queued', $queue->submit($review['review_token'])['state']);
        self::assertStringNotContainsString('QH-001', json_encode($f->sql->rows('sis_import_artifacts')));
        $worker = $services->worker();
        self::assertSame('processed', $worker->runOne());
        self::assertCount(25, $f->sql->rows('sis_course_history_imports', ['state' => 'verified']));
        self::assertSame('completed', $worker->runOne());
        self::assertCount(27, $f->sql->rows('sis_course_history_imports', ['state' => 'verified']));
        self::assertSame(27, $queue->status(new EntityId($review['job_id']))['imported']);
        self::assertCount(27, $this->work($f, $student)->items);
        $events = count($f->sql->rows('sis_history_events'));
        self::assertSame('completed', $queue->submit($review['review_token'])['state']);
        self::assertSame('idle', $worker->runOne());
        self::assertCount($events, $f->sql->rows('sis_history_events'));
        self::assertSame([$review['job_id']], array_values(array_unique(array_column(
            $f->sql->rows('sis_course_history_imports'),
            'job_id',
        ))));
    }

    private static function sorted(array $values): array
    {
        ksort($values, SORT_STRING);
        return $values;
    }
}
