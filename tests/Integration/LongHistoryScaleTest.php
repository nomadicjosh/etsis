<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\ValueObject\EntityId;
use Infrastructure\EventSourcing\HistoricalSchemaRegistry;
use Infrastructure\EventSourcing\ProtectedEventCodec;
use Infrastructure\EventSourcing\SqlHistoricalIntegrityVerifier;
use Infrastructure\EventSourcing\SqlHistoryTriage;
use PHPUnit\Framework\TestCase;

/**
 * Long histories with fictional records: global verification and triage over a large journal through their cursors,
 * long single streams at and beyond their event allowances, and a long academic record read. Default sizes keep the
 * ordinary suite quick; set ETSIS_SCALE_STREAMS, ETSIS_SCALE_STREAM_EVENTS and ETSIS_SCALE_COURSES for a measurement
 * run, and ETSIS_SCALE_REPORT to a private file to append the timings as JSON lines.
 */
final class LongHistoryScaleTest extends TestCase
{
    private static function scaleSize(string $name, int $default): int
    {
        $value = getenv($name);
        return is_string($value) && ctype_digit($value) && (int) $value > 0 ? (int) $value : $default;
    }

    private static function report(string $case, array $measurement): void
    {
        $file = getenv('ETSIS_SCALE_REPORT');
        if (is_string($file) && $file !== '') {
            file_put_contents(
                $file,
                json_encode(['case' => $case] + $measurement, JSON_THROW_ON_ERROR) . "\n",
                FILE_APPEND,
            );
        }
    }

    public function testGlobalVerificationAndTriageFinishALargeJournalThroughTheirCursors(): void
    {
        require_once dirname(__DIR__) . '/Support/HistoryVerificationFixture.php';
        $streams = self::scaleSize('ETSIS_SCALE_STREAMS', 300);
        $length = self::scaleSize('ETSIS_SCALE_STREAM_EVENTS', 10);
        $f = new \HistoryVerificationFixture();
        $built = hrtime(true);
        for ($i = 0; $i < $streams; $i++) {
            $f->stream($length);
        }
        $buildSeconds = (hrtime(true) - $built) / 1e9;
        $sql = $f->sis->sql;
        $codec = new ProtectedEventCodec(\EventStoreFixture::config($f->sis->connection->queryBuilder()));
        $verifier = new SqlHistoricalIntegrityVerifier($sql, $f->store, $codec, new HistoricalSchemaRegistry());
        $events = count($sql->rows('sis_history_events'));
        gc_collect_cycles();
        memory_reset_peak_usage();
        $baseline = memory_get_usage();

        $started = hrtime(true);
        $cursor = null;
        $checkedStreams = $checkedEvents = $calls = 0;
        do {
            $result = $verifier->verify($cursor, 50, 2000);
            $checkedStreams += $result->streams;
            $checkedEvents += $result->events;
            $cursor = $result->nextCursor;
            $calls++;
            self::assertLessThan(10_000, $calls, 'Global verification must finish through its cursor.');
        } while (!$result->complete);
        $verifySeconds = (hrtime(true) - $started) / 1e9;
        self::assertSame($streams, $checkedStreams);
        self::assertSame($events, $checkedEvents);

        $started = hrtime(true);
        $cursor = null;
        $calls = 0;
        do {
            $triage = new SqlHistoryTriage($sql, $verifier, $codec)->triage($cursor, 500, 20000);
            $cursor = $triage['cursor'];
            $calls++;
            self::assertFalse($triage['records_changed']);
            self::assertLessThan(10_000, $calls, 'Triage must finish through its cursor.');
        } while (!$triage['complete']);
        $triageSeconds = (hrtime(true) - $started) / 1e9;
        self::assertSame('healthy_journal', $triage['classification']);
        self::assertSame($streams, $triage['streams_checked']);
        self::assertSame([], $triage['missing_key_ids']);
        $growth = memory_get_peak_usage() - $baseline;
        self::assertLessThan(96 * 1024 * 1024, $growth, 'Cursor passes must not hold the whole journal in memory.');
        self::report('global_journal', [
            'streams' => $streams,
            'events' => $events,
            'build_seconds' => round($buildSeconds, 2),
            'verify_seconds' => round($verifySeconds, 2),
            'triage_seconds' => round($triageSeconds, 2),
            'triage_calls' => $calls,
            'peak_growth_mib' => round($growth / 1048576, 1),
        ]);
    }

    /**
     * The same journal pass on the configured native server (PostgreSQL, MariaDB or MySQL) in an owned disposable
     * database; see native-workflow-qualification.md for the opt-in environment.
     */
    public function testGlobalVerificationAndTriageFinishALargeJournalOnANativeDatabase(): void
    {
        if (getenv('ETSIS_WORKFLOW_NATIVE_QUALIFICATION') !== '1') {
            self::markTestSkipped('The native journal measurement requires explicit private native fixture settings.');
        }
        require_once dirname(__DIR__) . '/Support/HistoryVerificationFixture.php';
        require_once dirname(__DIR__) . '/Support/NativeQualificationDatabase.php';
        $streams = self::scaleSize('ETSIS_SCALE_STREAMS', 300);
        $length = self::scaleSize('ETSIS_SCALE_STREAM_EVENTS', 10);
        $h = new \HistoryVerificationFixture();
        $lease = sys_get_temp_dir() . '/etsis-scale-' . bin2hex(random_bytes(6));
        mkdir($lease, 0700);
        $source = null;
        try {
            $source = new \Tests\Support\NativeQualificationDatabase($lease);
            $source->seed($h->sis);
            $connection = $source->connection();
            $sql = new \Infrastructure\Persistence\SqlRecords($connection->queryBuilder());
            $schemas = new HistoricalSchemaRegistry();
            $store = new \Infrastructure\EventSourcing\SqlHistoricalEventStore(
                $sql,
                new \Infrastructure\Persistence\DatabaseUnitOfWork($connection->queryBuilder()),
                $h->sis->clock,
                $h->codec,
                $schemas,
            );
            $before = (int) $sql->fetch('SELECT COUNT(*) AS n FROM sis_history_events')[0]['n'];
            $built = hrtime(true);
            for ($i = 0; $i < $streams; $i++) {
                $h->stream($length, $store);
            }
            $buildSeconds = (hrtime(true) - $built) / 1e9;
            $verifier = new SqlHistoricalIntegrityVerifier($sql, $store, $h->codec, $schemas);
            $started = hrtime(true);
            $cursor = null;
            $checked = 0;
            do {
                $result = $verifier->verify($cursor, 50, 2000);
                $checked += $result->events;
                $cursor = $result->nextCursor;
            } while (!$result->complete);
            $verifySeconds = (hrtime(true) - $started) / 1e9;
            self::assertSame($before + $streams * $length, $checked);
            $started = hrtime(true);
            $cursor = null;
            do {
                $triage = new SqlHistoryTriage($sql, $verifier, $h->codec)->triage($cursor, 500, 20000);
                $cursor = $triage['cursor'];
            } while (!$triage['complete']);
            $triageSeconds = (hrtime(true) - $started) / 1e9;
            self::assertSame('healthy_journal', $triage['classification']);
            self::report('native_global_journal', [
                'driver' => $connection->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME),
                'streams' => $streams,
                'events' => $checked,
                'build_seconds' => round($buildSeconds, 2),
                'verify_seconds' => round($verifySeconds, 2),
                'triage_seconds' => round($triageSeconds, 2),
            ]);
        } finally {
            $source?->close();
            if (is_dir($lease)) {
                @rmdir($lease);
            }
        }
    }

    public function testLongStreamsAreLimitedOrContinuedAtTheirAllowanceAndNeverSilentlyTruncated(): void
    {
        require_once dirname(__DIR__) . '/Support/HistoryVerificationFixture.php';
        $f = new \HistoryVerificationFixture();
        $sql = $f->sis->sql;
        $codec = new ProtectedEventCodec(\EventStoreFixture::config($f->sis->connection->queryBuilder()));
        $verifier = new SqlHistoricalIntegrityVerifier($sql, $f->store, $codec, new HistoricalSchemaRegistry());
        $long = $f->stream(2100);
        $short = $f->stream(5);
        $reference = static fn($stream): EntityId => new EntityId((string) $sql->rows('sis_history_streams', [
            'stream_type' => $stream->type,
            'aggregate_id' => (string) $stream->aggregateId,
        ], 1)[0]['id']);

        $started = hrtime(true);
        $limited = $verifier->verifyStream($reference($long), 500);
        self::assertSame(['status' => 'limited', 'events_checked' => 500], $limited);
        // Even the largest allowance stops short of a 2,100-event stream and says so.
        self::assertSame('limited', $verifier->verifyStream($reference($long), 2000)['status']);
        self::assertSame(['status' => 'verified', 'events_checked' => 5], $verifier->verifyStream($reference($short)));
        $streamSeconds = (hrtime(true) - $started) / 1e9;

        // A full replay of the long stream through the bounded page API returns every event, in order.
        $started = hrtime(true);
        $cursor = null;
        $positions = 0;
        do {
            $page = $f->store->page($long, $cursor, 100);
            foreach ($page->events as $event) {
                self::assertSame(++$positions, $event->event->playhead());
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        $replaySeconds = (hrtime(true) - $started) / 1e9;
        self::assertSame(2100, $positions);

        // Triage reports the oversized stream as not fully checked rather than healthy or failed.
        $triage = new SqlHistoryTriage($sql, $verifier, $codec)->triage(null, 500, 20000);
        self::assertTrue($triage['complete']);
        self::assertNotSame('healthy_journal', $triage['classification']);
        self::assertNotContains($triage['classification'], ['isolated', 'shared', 'shared_key']);
        self::report('long_stream', [
            'events' => 2100,
            'selected_checks_seconds' => round($streamSeconds, 2),
            'full_replay_seconds' => round($replaySeconds, 2),
            'triage_classification' => $triage['classification'],
        ]);
    }

    public function testALongAcademicRecordIsReadWithinItsBudget(): void
    {
        require_once dirname(__DIR__) . '/Support/StudentRequirementsFixture.php';
        require_once dirname(__DIR__) . '/Support/DegreeProgressFixture.php';
        $courses = self::scaleSize('ETSIS_SCALE_COURSES', 12);
        $f = new \StudentRequirementsFixture();
        $s = $f->f->sis;
        $s->gradeScale([
            ['code' => 'A', 'min_score_milli' => 90000, 'max_score_milli' => 100000, 'points_milli' => 4000,
                'passes' => true, 'counts_gpa' => true],
            ['code' => 'B', 'min_score_milli' => 80000, 'max_score_milli' => 89999, 'points_milli' => 3000,
                'passes' => true, 'counts_gpa' => true],
            ['code' => 'F', 'min_score_milli' => 0, 'max_score_milli' => 79999, 'points_milli' => 0,
                'passes' => false, 'counts_gpa' => true],
        ]);
        $definition = $f->f->definition;
        $definition['policies']['repeat_gpa'] = 'all_eligible';
        $definition['policies']['repeat_attempt_order'] = 'academic_period';
        $row = $f->f->degrees->view($f->f->degree);
        $f->f->degrees->save(
            $f->f->degree,
            $row['revision'],
            new \Domain\DegreeAudit\ValueObject\AuditRequirementsV3($definition),
        );
        $f->version = new EntityId($f->f->publishDegree()['operation_id']);
        $f->assign();
        $ledger = $s->academicCredits();
        $built = hrtime(true);
        $expectedPoints = 0;
        $expectedEarned = 0;
        $terms = 1;
        for ($i = 0; $i < $courses; $i++) {
            if ($i > 0 && $i % 5 === 0) {
                // Five courses per term, as the fixture's term course limit allows; later blocks get their own terms.
                $term = EntityId::generate();
                $year = 2014 + $terms++;
                $s->sql->insert('sis_terms', [
                    'id' => $term->value,
                    'code' => $year . 'LH',
                    'starts_on' => $year . '-01-10',
                    'ends_on' => $year . '-05-10',
                    'add_drop_ends_on' => $year . '-01-24',
                ]);
                $s->transactions->run(fn() => $s->registration->configureWindow(
                    $term,
                    new \Domain\Registration\RegistrationWindow(
                        new \Domain\Shared\ValueObject\DateRange(
                            new \DateTimeImmutable('2026-08-01'),
                            new \DateTimeImmutable('2026-08-31'),
                        ),
                        5,
                    ),
                ));
                $s->term = $term;
            }
            $grade = ['A', 'B', 'A', 'F'][$i % 4];
            $section = $s->section(faculty: $s->access->actor);
            $enrollment = $s->service->register($f->student, $section->id)->id;
            $choices = array_column($ledger->choices($f->student, $section->id, $enrollment)['items'], 'id', 'code');
            $review = $ledger->review($f->student, $section->id, $enrollment, new EntityId($choices[$grade]), 0);
            $ledger->commit($f->student, $section->id, $review['review_token']);
            $expectedPoints += ['A' => 4000, 'B' => 3000, 'F' => 0][$grade];
            $expectedEarned += $grade === 'F' ? 0 : 1;
        }
        $buildSeconds = (hrtime(true) - $built) / 1e9;
        $events = $s->sql->rows('sis_history_events');

        $started = hrtime(true);
        $review = \DegreeProgressFixture::service($s, $f->f->history, $f->service, $f->f->catalog->fixture->cipher)
            ->preview($f->student, $f->assignment);
        $progressSeconds = (hrtime(true) - $started) / 1e9;
        self::assertCount($courses, $review['records']);
        self::assertSame($events, $s->sql->rows('sis_history_events'), 'Reading the record must not write history.');
        $grades = array_count_values(array_map(
            static fn(array $record): string => (string) ($record['retained_grade']['code'] ?? ''),
            $review['records'],
        ));
        self::assertCount($terms, array_unique(array_column($review['records'], 'term_id')));
        self::assertSame($courses * 3000, array_sum(array_column($review['records'], 'attempted_milli')));
        self::assertSame($courses - intdiv($courses, 4), ($grades['A'] ?? 0) + ($grades['B'] ?? 0));
        self::assertSame(intdiv($courses, 4), $grades['F'] ?? 0);
        self::assertLessThan(60.0, $progressSeconds, 'A long record must stay readable within one minute.');
        $started = hrtime(true);
        $totals = $this->calculation($f)->preview($f->student, $f->assignment);
        $gpaSeconds = (hrtime(true) - $started) / 1e9;
        self::assertSame('review', $totals['status']);
        self::assertCount($courses, $totals['records']);
        self::assertSame($expectedPoints * 3, $totals['totals']['quality_points_milli']);
        self::assertSame($expectedEarned * 3000, $totals['totals']['earned_milli']);
        self::assertSame(intdiv($expectedPoints, $courses), $totals['totals']['gpa_milli']);
        self::assertSame($events, $s->sql->rows('sis_history_events'));
        self::assertLessThan(60.0, $gpaSeconds, 'GPA totals for a long record must stay within one minute.');
        self::report('long_academic_record', [
            'courses' => $courses,
            'terms' => $terms,
            'events' => count($events),
            'build_seconds' => round($buildSeconds, 2),
            'degree_progress_seconds' => round($progressSeconds, 2),
            'gpa_totals_seconds' => round($gpaSeconds, 2),
            'expected_quality_points_milli' => $expectedPoints * 3,
            'expected_passed_courses' => $expectedEarned,
        ]);
    }

    private function calculation(\StudentRequirementsFixture $f): \Domain\DegreeAudit\Service\AcademicCalculationService
    {
        $s = $f->f->sis;
        $students = new \Infrastructure\Persistence\Repository\SqlStudentRecordRepository($s->sql);
        $inputs = new \Domain\DegreeAudit\Service\AcademicInputService(
            new \Domain\DegreeAudit\Service\AcademicInputVerifier(
                new \Infrastructure\Persistence\Repository\SqlAcademicInputRepository($s->sql),
                $s->academicCredits(),
                $s->transferCredits(),
                $s->enrollmentLedger(),
                $s->importedCredits(),
            ),
            $students,
            $f->service,
            $s->transactions,
            $s->workPursuits(),
        );
        return new \Domain\DegreeAudit\Service\AcademicCalculationService(
            $inputs,
            $f->service,
            new \Domain\DegreeAudit\Service\AcademicPolicyEvaluator(),
            new \Domain\DegreeAudit\Service\RetainedAttemptReader(
                new \Domain\Registration\Service\RetainedSectionReader($f->f->history),
            ),
            $students,
            $s->transactions,
            new \Domain\DegreeAudit\Service\GradingRepublicationVerifier(
                new \Domain\Gradebook\Service\RetainedGradingReader($f->f->history),
            ),
        );
    }
}
