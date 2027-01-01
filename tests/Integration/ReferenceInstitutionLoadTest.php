<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Catalog\Course;
use Domain\Finance\ValueObject\Money;
use Domain\Finance\Service\TaxFormFiguresService;
use Domain\Person\Service\PersonSsnReader;
use Domain\Registration\Section;
use Domain\Reporting\Service\ReportSnapshotReader;
use Domain\Reporting\ValueObject\ReportExportArtifact;
use Domain\Reporting\ValueObject\ReportQuery;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use EventStoreFixture;
use Infrastructure\Persistence\Repository\SqlAddressBookRepository;
use Infrastructure\Persistence\Repository\SqlPersonSsnRepository;
use Infrastructure\Persistence\Repository\SqlReportLifecycleRepository;
use Infrastructure\Persistence\Repository\SqlTaxFormFigureRepository;
use Infrastructure\Reporting\SqlRelationalReportSource;
use Infrastructure\Reporting\SqlReportExportCapture;
use Infrastructure\Reporting\SqlReportResultReader;
use PDO;
use PHPUnit\Framework\TestCase;
use SisFixture;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Support\WorkflowRecoveryFixture;

/**
 * Reference-institution load measurement: a term-sized cohort through ordinary registration and billing, reports
 * and exports at volume, web response times and a registration rush on final seats. Opt-in only
 * (ETSIS_REFERENCE_LOAD=1), normally with native qualification; sizes come from ETSIS_REFERENCE_* variables.
 * Results go to standard error as counts and timings only, never identifiers.
 */
final class ReferenceInstitutionLoadTest extends TestCase
{
    private ?WorkflowRecoveryFixture $fixture = null;
    private array $cleanup = [];

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . "/Support/SisFixture.php";
        require_once dirname(__DIR__) . "/Support/WorkflowRecoveryFixture.php";
    }

    protected function setUp(): void
    {
        if (getenv("ETSIS_REFERENCE_LOAD") !== "1") {
            self::markTestSkipped("Set ETSIS_REFERENCE_LOAD=1 to build and measure the reference institution.");
        }
        $this->fixture = new WorkflowRecoveryFixture();
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->cleanup) as $step) {
            $step();
        }
        $this->fixture?->close();
        $this->fixture = null;
    }

    private static function setting(string $name, int $default, int $minimum, int $maximum): int
    {
        $value = getenv("ETSIS_REFERENCE_" . $name);
        $value = $value === false || $value === "" ? $default : filter_var($value, FILTER_VALIDATE_INT);
        if (!is_int($value) || $value < $minimum || $value > $maximum) {
            self::fail("ETSIS_REFERENCE_" . $name . " must be " . $minimum . ".." . $maximum . ".");
        }
        return $value;
    }

    private static function report(string $label, array $data): void
    {
        fwrite(STDERR, $label . " " . json_encode($data, JSON_THROW_ON_ERROR) . "\n");
    }

    private static function percentiles(array $values): array
    {
        sort($values);
        $pick = static fn(float $share): float => $values === []
            ? 0.0 : (float) $values[min(count($values) - 1, (int) floor($share * count($values)))];
        return ["count" => count($values), "p50" => round($pick(0.5), 1), "p95" => round($pick(0.95), 1),
            "max" => round($values === [] ? 0 : (float) end($values), 1)];
    }

    private function section(SisFixture $s, int $number, int $capacity, int $fee): Section
    {
        $course = new Course(EntityId::generate(), sprintf("RI-%05d", $number), "Fictional reference course", 3000);
        $s->registration->addCourse($course);
        $section = new Section(
            EntityId::generate(),
            $course->id,
            $s->term,
            null,
            $course->code . "-01",
            $capacity,
            true,
            true,
            new Money($fee, "USD"),
        );
        $s->registration->addSection($section);
        return $section;
    }

    private function engine(SisFixture $s): string
    {
        return $s->connection->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) . " "
        . $s->connection->pdo->getAttribute(PDO::ATTR_SERVER_VERSION);
    }

    /** Active enrollments per section and the account balance total, read straight from the projections. */
    private function totals(SisFixture $s): array
    {
        $pdo = $s->connection->pdo;
        return [
            "active" => (int) $pdo->query("SELECT COUNT(*) FROM sis_enrollments WHERE status IN ('A', 'N')")
                ->fetchColumn(),
            "duplicates" => (int) $pdo->query("SELECT COUNT(*) FROM (SELECT student_id, section_id FROM "
                . "sis_enrollments WHERE status IN ('A', 'N') GROUP BY student_id, section_id HAVING COUNT(*) > 1) d")
                ->fetchColumn(),
            "oversold" => (int) $pdo->query("SELECT COUNT(*) FROM (SELECT e.section_id FROM sis_enrollments e "
                . "JOIN sis_sections s ON s.id = e.section_id WHERE e.status IN ('A', 'N') "
                . "GROUP BY e.section_id, s.capacity HAVING COUNT(*) > s.capacity) o")->fetchColumn(),
            "balance_minor" => (int) $pdo->query("SELECT COALESCE(SUM(balance_minor), 0) FROM sis_account_balances")
                ->fetchColumn(),
            "expected_minor" => (int) $pdo->query("SELECT COALESCE(SUM(s.fee_minor), 0) FROM sis_enrollments e "
                . "JOIN sis_sections s ON s.id = e.section_id WHERE e.status IN ('A', 'N')")->fetchColumn(),
        ];
    }

    public function testATermSizedCohortRegistersAndBillsExactlyAndReportsStayWithinTheirLimits(): void
    {
        $s = $this->fixture->sis;
        $students = self::setting("STUDENTS", 10000, 20, 50000);
        $sectionCount = self::setting("SECTIONS", 2000, 10, 10000);
        $per = self::setting("PER_STUDENT", 4, 1, 8);
        mt_srand(self::setting("SEED", 20261230, 1, PHP_INT_MAX));
        $start = microtime(true);

        // Plan each student's distinct sections first, then size sections to the demand with a realistic slack.
        $plan = [];
        $demand = array_fill(0, $sectionCount, 0);
        for ($i = 0; $i < $students; $i++) {
            $picked = [];
            while (count($picked) < $per) {
                $picked[mt_rand(0, $sectionCount - 1)] = true;
            }
            $plan[$i] = array_keys($picked);
            foreach ($plan[$i] as $index) {
                ++$demand[$index];
            }
        }
        $sections = [];
        $nearFull = 0;
        foreach ($demand as $index => $count) {
            $slack = match (true) {
                $index % 10 === 0 => mt_rand(1, 2),
                $index % 10 <= 3 => mt_rand(0, 3),
                default => mt_rand(8, 20),
            };
            $nearFull += $slack <= 3 ? 1 : 0;
            $sections[$index] = $this->section($s, $index, $count + $slack, 5000 * mt_rand(1, 6));
        }
        $built = ["sections" => round(microtime(true) - $start, 1)];
        $phase = microtime(true);
        $people = [];
        for ($i = 0; $i < $students; $i++) {
            $owner = $s->user();
            $people[$i] = ["owner" => $owner->value, "student" => $s->student($owner)->id->value];
        }
        $built["students"] = round(microtime(true) - $phase, 1);

        // The whole cohort through the ordinary registration path, which also bills each section's charge.
        $phase = microtime(true);
        $times = [];
        foreach ($plan as $i => $indexes) {
            foreach ($indexes as $index) {
                $begin = hrtime(true);
                $s->service->register(new EntityId($people[$i]["student"]), $sections[$index]->id, true);
                $times[] = (hrtime(true) - $begin) / 1e6;
            }
            if (($i + 1) % 1000 === 0) {
                self::report("registered", ["students" => $i + 1, "seconds" => round(microtime(true) - $phase)]);
            }
        }
        $built["registrations"] = round(microtime(true) - $phase, 1);
        $built["total"] = round(microtime(true) - $start, 1);
        $totals = $this->totals($s);
        self::report("cohort", ["engine" => $this->engine($s), "students" => $students, "sections" => $sectionCount,
            "near_full_sections" => $nearFull, "registrations" => $students * $per, "seconds" => $built,
            "registration_ms" => self::percentiles($times), "peak_mib" => round(memory_get_peak_usage() / 1048576)]);
        self::assertSame($students * $per, $totals["active"]);
        self::assertSame(0, $totals["duplicates"]);
        self::assertSame(0, $totals["oversold"]);
        self::assertSame($totals["expected_minor"], $totals["balance_minor"], "Charges must equal section fees.");

        $this->reports($s, $students, $students * $per, $totals["balance_minor"]);
        $this->taxForms($s, $students);
        $this->termRuns($s, $people, $students);
        if (getenv("ETSIS_REFERENCE_WEB") === "1") {
            $this->web($s, $people, $sections, $plan);
        }
    }

    private function export(SisFixture $s, string $dataset, array $fields): array
    {
        $source = new SqlRelationalReportSource($s->sql);
        $capture = new SqlReportExportCapture(
            new SqlReportResultReader($s->connection->queryBuilder(), $source),
            new ReportSnapshotReader(new SqlReportLifecycleRepository($s->sql), $s->dropCipher),
            $s->dropCipher,
        );
        $definition = ["dataset" => $dataset, "columns" => array_map(
            static fn(string $field): array => ["field" => $field, "label" => $field, "aggregate" => "none"],
            $fields,
        ), "joins" => [], "filters" => null, "having" => null, "sort" => [], "distinct" => false];
        $begin = microtime(true);
        memory_reset_peak_usage();
        try {
            $artifact = $capture->capture(
                EntityId::generate(),
                EntityId::generate(),
                new ReportQuery($definition, $source->datasets()[$dataset]),
                null,
            );
            $result = ["rows" => $artifact->rows, "bytes" => $artifact->bytes];
        } catch (ValidationException $error) {
            $result = ["refused" => $error->errors[0]["message"] ?? "refused"];
        }
        return $result + ["seconds" => round(microtime(true) - $begin, 2),
            "peak_mib" => round(memory_get_peak_usage() / 1048576)];
    }

    private function reports(SisFixture $s, int $students, int $registrations, int $balance): void
    {
        $s->access->staff = true;
        $results = [
            "students" => $this->export($s, "students", ["institutional_id", "full_name"]),
            "accounts" => $this->export($s, "accounts", ["account_id", "term_code", "currency", "balance"]),
            "sections" => $this->export($s, "sections", ["section_code"]),
            "credits" => $this->export($s, "credits", ["credit_id"]),
        ];
        self::report("exports", $results);
        self::assertSame($students, $results["students"]["rows"] ?? null);
        // Credits exceed the 25,000-row complete-export ceiling at this size. The bounded reader refuses on the
        // row count before the capture's own check; one short credit id per row stays far below 16 MiB.
        if ($registrations > ReportExportArtifact::MAX_ROWS) {
            self::assertSame(
                "This complete report exceeds its row or size limit. Narrow its filters; no partial result was saved.",
                $results["credits"]["refused"] ?? null,
            );
        } else {
            self::assertSame($registrations, $results["credits"]["rows"] ?? null);
        }
        self::assertGreaterThan(0, $balance);
    }

    private function taxForms(SisFixture $s, int $students): void
    {
        $service = new TaxFormFiguresService(
            new SqlTaxFormFigureRepository($s->sql, $s->dropCipher),
            new SqlAddressBookRepository($s->sql, $s->dropCipher),
            new PersonSsnReader(
                new SqlPersonSsnRepository($s->sql),
                EventStoreFixture::history($s->connection->queryBuilder()),
                $s->dropCipher,
            ),
            new class implements \Domain\Shared\Service\InstitutionIdentity {
                public function name(): ?string
                {
                    return "Fictional Reference College";
                }
            },
            $s->access,
            $s->audit,
            $s->transactions,
            $s->clock,
        );
        $year = (int) $s->clock->now()->format("Y");
        $begin = microtime(true);
        $after = null;
        $pages = $items = 0;
        $pageTimes = [];
        do {
            $started = microtime(true);
            $page = $service->page($year, $after);
            $pageTimes[] = (microtime(true) - $started) * 1000;
            ++$pages;
            $items += count($page["items"]);
            $after = $page["next_after"] === null ? null : new EntityId($page["next_after"]);
        } while ($after !== null && $pages < 1000);
        self::report("tax_form_figures", ["year" => $year, "pages" => $pages, "students" => $items,
            "seconds" => round(microtime(true) - $begin, 1), "page_ms" => self::percentiles($pageTimes)]);
        self::assertLessThanOrEqual($students, $items);
    }

    /**
     * The term-wide background runs at cohort size: census (which records each student's enrollment load at the
     * census moment; there is no separate term-wide load job), the standing recheck run that registrations queue,
     * and a sequential batch of unofficial transcripts. Each must finish exactly or refuse cleanly.
     */
    private function termRuns(SisFixture $s, array $people, int $students): void
    {
        $s->access->staff = true;
        $census = new \Domain\Student\Service\TermCensusService(
            new \Infrastructure\Persistence\Repository\SqlTermCensusRepository($s->sql),
            new \Infrastructure\Persistence\Repository\SqlEnrollmentLoadRepository($s->sql),
            $s->loadPolicies(),
            $s->registration,
            $s->enrollmentLedger(),
            $s->academicCredits(),
            $s->access,
            $s->transactions,
            $s->audit,
            $s->clock,
        );
        // Two days after registration: the census day (the day after registration) has ended, so it may be recorded.
        $s->clock->time = $s->clock->now()->modify("+2 days");
        $census->saveDate($s->term, $s->clock->now()->modify("-1 day")->format("Y-m-d"), 0);
        $begin = microtime(true);
        $batches = [];
        $examined = 0;
        $published = 0;
        do {
            $started = microtime(true);
            $result = $census->run(500);
            $batches[] = (microtime(true) - $started) * 1000;
            $examined += $result["examined"];
            $published += $result["published"];
        } while ($published === 0 && $result["examined"] > 0 && count($batches) < 1000);
        $snapshot = $s->sql->rows("sis_term_census_snapshots", ["term_id" => $s->term->value])[0] ?? [];
        $statuses = [];
        foreach (
            $s->connection->pdo->query("SELECT status, COUNT(*) AS n FROM sis_term_census_enrollments "
            . "GROUP BY status")->fetchAll(PDO::FETCH_ASSOC) as $row
        ) {
            $statuses[$row["status"]] = (int) $row["n"];
        }
        // The fictional students have no primary program, so each census row awaits review rather than counting.
        self::report("census", ["students" => $examined, "batches" => count($batches),
            "seconds" => round(microtime(true) - $begin, 1), "batch_ms" => self::percentiles($batches),
            "status" => $snapshot["status"] ?? null, "rows" => $statuses]);
        self::assertSame(1, $published);
        self::assertSame("complete", $snapshot["status"] ?? null);
        self::assertSame($students, $examined);
        self::assertSame($students, array_sum($statuses));
        self::assertSame($statuses["counted"] ?? 0, (int) $snapshot["headcount"]);

        $history = EventStoreFixture::history($s->connection->queryBuilder());
        $standing = new \Domain\Student\Service\StandingCorrectionReviewService(
            new \Infrastructure\Persistence\Repository\SqlStandingCorrectionReviewRepository($s->sql),
            $s->standingLedger(),
            new \Infrastructure\Persistence\Repository\SqlStudentStandingRepository($s->sql),
            $s->academicInputs($s->requirementsReader()),
            new \Domain\DegreeAudit\Service\RetainedAttemptReader(
                new \Domain\Registration\Service\RetainedSectionReader($history)
            ),
            new \Domain\DegreeAudit\Service\AcademicPolicyEvaluator(),
            new \Infrastructure\Persistence\Repository\SqlStudentRecordRepository($s->sql),
            $s->access,
            $s->transactions,
            $s->audit,
            $s->clock,
            $s->standingService(),
            $s->dropCipher,
            $s->admissions,
        );
        $queued = (int) $s->connection->pdo->query("SELECT COUNT(DISTINCT student_id) FROM sis_standing_rechecks")
            ->fetchColumn();
        $begin = microtime(true);
        $batches = [];
        $totals = ["students" => 0, "opened" => 0, "refreshed" => 0, "closed" => 0, "failed" => 0];
        do {
            $started = microtime(true);
            $result = $standing->run(500);
            $batches[] = (microtime(true) - $started) * 1000;
            foreach ($result as $key => $count) {
                $totals[$key] += $count;
            }
        } while ($result["students"] > 0 && $result["failed"] === 0 && count($batches) < 1000);
        $left = (int) $s->connection->pdo->query("SELECT COUNT(*) FROM sis_standing_rechecks")->fetchColumn();
        self::report("standing_rechecks", ["queued_students" => $queued, "batches" => count($batches),
            "seconds" => round(microtime(true) - $begin, 1), "batch_ms" => self::percentiles($batches),
            "result" => $totals, "left" => $left]);
        self::assertSame(0, $totals["failed"]);
        self::assertSame($queued, $totals["students"]);
        self::assertSame(0, $left);

        // Unofficial transcripts one after another, as a registrar printing a batch would request them.
        require_once dirname(__DIR__) . "/Support/CampusFixture.php";
        require_once dirname(__DIR__) . "/Support/TranscriptFixture.php";
        $transcripts = new \TranscriptFixture(new \CampusFixture($s))->service();
        $count = min(count($people), self::setting("TRANSCRIPTS", 500, 1, 50000));
        $begin = microtime(true);
        $times = [];
        $bytes = 0;
        foreach (array_slice($people, 0, $count) as $person) {
            $started = microtime(true);
            $bytes += strlen($transcripts->unofficial(new EntityId($person["student"]), true, false));
            $times[] = (microtime(true) - $started) * 1000;
        }
        self::report("transcripts", ["students" => $count, "seconds" => round(microtime(true) - $begin, 1),
            "transcript_ms" => self::percentiles($times), "kib" => round($bytes / 1024),
            "peak_mib" => round(memory_get_peak_usage() / 1048576)]);
        self::assertGreaterThan(0, $bytes);
    }

    /** Serve the reference database through the real router and drive concurrent signed-in readers. */
    private function web(SisFixture $s, array $people, array $sections, array $plan): void
    {
        $root = dirname(__DIR__, 2);
        // Signed-in layouts read the public website's page routes; the empty tables are ordinary install state.
        require_once $root . "/tests/Support/WebsiteFixture.php";
        \Tests\Support\WebsiteFixture::schema($s);
        $directory = $this->fixture->directory() . "/web";
        mkdir($directory . "/config", 0700, true);
        mkdir($directory . "/sessions", 0700);
        mkdir($directory . "/storage/framework/cache", 0700, true);
        mkdir($directory . "/storage/app", 0700, true);
        foreach (glob($root . "/config/*.php") as $file) {
            copy($file, $directory . "/config/" . basename($file));
        }
        foreach (["bootstrap", "database", "resources", "public"] as $name) {
            symlink($root . "/" . $name, $directory . "/" . $name);
        }
        $this->cleanup[] = static function () use ($directory): void {
            $items = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST,
            );
            foreach ($items as $item) {
                $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
            }
            rmdir($directory);
        };
        $port = self::setting("WEB_PORT", 8139, 1025, 65535);
        // Roomy extra sections for the measured web registrations, so writes are not limited by seats. Each
        // concurrency level gets its own sections, so a repeat of an earlier level's held seat cannot occur.
        $targets = [];
        foreach ([25, 50] as $level) {
            for ($t = 0; $t < 40; $t++) {
                $targets[$level][] = $this->section($s, 90000 + $level * 100 + $t, 5000, 10000)->id->value;
            }
        }
        $sample = [];
        foreach (array_slice(array_keys($people), 0, 2000) as $i) {
            $sample[] = ["index" => $i, "student" => $people[$i]["student"],
                "section" => $sections[$plan[$i][0]]->id->value];
        }
        $csrf = bin2hex(random_bytes(16));
        // The fictional staff reader holds the system administrator role (not super, so every permission check
        // still runs its query) plus every permission directly, as a registrar administrator would.
        $staff = $s->user();
        $access = new \Infrastructure\Persistence\Repository\SqlAccessRepository($s->sql);
        $admin = $s->sql->one("sis_access_roles", ["name" => "admin"]);
        self::assertNotNull($admin, "The reference install needs its system administrator role.");
        $access->assign(\Domain\Access\Enum\GrantKind::UserRole, $staff, new EntityId($admin["id"]), true);
        foreach ($s->sql->rows("sis_access_permissions") as $permission) {
            $access->assign(
                \Domain\Access\Enum\GrantKind::UserPermission,
                $staff,
                new EntityId($permission["id"]),
                true,
            );
        }
        self::assertTrue($access->allows($staff->value, "admin:dashboard"), "The staff reader needs workspace access.");
        $frame = $this->fixture->workerFrame(99);
        $state = $directory . "/state.json";
        file_put_contents($state, json_encode([
            "directory" => $directory, "base_url" => "http://127.0.0.1:" . $port,
            "native" => $frame["native"], "path" => $frame["path"], "history" => $frame["history"],
            "cipher_key" => $frame["cipher_key"], "now" => $frame["now"], "term" => $s->term->value,
            "staff" => $staff->value, "csrf" => $csrf,
            "people" => array_map(static fn(array $p): array => ["owner" => $p["owner"]], $people),
        ], JSON_THROW_ON_ERROR));
        chmod($state, 0600);
        $workers = self::setting("WEB_WORKERS", 8, 1, 32);
        $server = new Process(
            // OPcache on, as under PHP-FPM in production; the CLI default would recompile every file per request.
            [PHP_BINARY, "-d", "memory_limit=128M", "-d", "zend.exception_ignore_args=1", "-d", "opcache.enable_cli=1",
                "-d", "opcache.validate_timestamps=0", "-S",
                "127.0.0.1:" . $port, "-t", $root . "/public", $root . "/tests/Load/reference-router.php"],
            $root,
            ["ETSIS_REFERENCE_LOAD_STATE" => $state, "PHP_CLI_SERVER_WORKERS" => (string) $workers,
                "ETSIS_REFERENCE_DEBUG" => getenv("ETSIS_REFERENCE_DEBUG") === "1" ? "1" : "0",
                "ETSIS_REFERENCE_PROFILE" => getenv("ETSIS_REFERENCE_PROFILE") === "1" ? "1" : "0"],
        );
        $server->setTimeout(null);
        // The built-in server logs every request; an unread pipe would fill and block its workers.
        $server->disableOutput();
        $server->start();
        $this->cleanup[] = static function () use ($server): void {
            $server->stop(1, 15);
        };
        $deadline = microtime(true) + 15;
        do {
            usleep(100000);
            $ready = @file_get_contents("http://127.0.0.1:" . $port . "/fixture/health/") === "ready";
        } while (!$ready && microtime(true) < $deadline);
        self::assertTrue($ready, "The reference web server did not start.");
        $routes = [
            ["name" => "student_registration_page", "path" => "/portal/student/registration/", "accept" => "text/html"],
            ["name" => "student_registration_context", "path" => "/portal/api/registration-context/"],
            ["name" => "student_account_context", "path" => "/portal/api/accounts/context/"],
            ["name" => "student_timetable", "path" => "/portal/api/timetable/view/", "body" => ["term_id" => "{term}"]],
            ["name" => "student_transcript_view", "path" => "/portal/api/students/{student}/transcript/view/"],
            ["name" => "staff_student_search", "path" => "/sis/ui/data/students/", "staff" => true,
                "body" => ["search" => "Fictional", "after" => ""]],
            ["name" => "staff_roster", "path" => "/sis/ui/context/roster/{section}/", "staff" => true,
                "body" => ["after" => ""]],
            ["name" => "staff_report_catalog", "path" => "/sis/report-studio/catalog/", "staff" => true],
            ["name" => "student_register_write", "flow" => "register"],
        ];
        $writes = getenv("ETSIS_REFERENCE_WEB_WRITES") !== "0";
        if (!$writes) {
            array_pop($routes);
        }
        $seconds = self::setting("WEB_SECONDS", 60, 5, 600);
        foreach ([25, 50] as $concurrency) {
            $planFile = $directory . "/plan-" . $concurrency . ".json";
            $before = $this->totals($s);
            $level = $targets[$concurrency];
            file_put_contents($planFile, json_encode(
                ["base_url" => "http://127.0.0.1:" . $port,
                "concurrency" => $concurrency, "seconds" => $seconds, "routes" => $routes,
                "people" => array_map(static fn(array $p): array => $p + ["targets" => $level], $sample),
                "csrf" => $csrf, "term" => $s->term->value],
                JSON_THROW_ON_ERROR
            ));
            $driver = new Process(["node", $root . "/tests/Load/drive.mjs", $planFile], $root);
            $driver->setEnv(["ETSIS_REFERENCE_DEBUG" => getenv("ETSIS_REFERENCE_DEBUG") === "1" ? "1" : "0"]);
            $driver->setTimeout($seconds + 120);
            $driver->run();
            if (getenv("ETSIS_REFERENCE_DEBUG") === "1") {
                fwrite(STDERR, substr($driver->getErrorOutput(), 0, 4000));
            }
            self::assertSame(0, $driver->getExitCode(), "The web driver failed.");
            $result = json_decode(trim($driver->getOutput()), true, 16, JSON_THROW_ON_ERROR);
            if (is_file($directory . "/profile.jsonl")) {
                $this->profile($directory . "/profile.jsonl", $concurrency);
            }
            $after = $this->totals($s);
            self::report("web", $result + ["server_workers" => $workers,
                "registrations_added" => $after["active"] - $before["active"]]);
            self::assertSame(0, $after["duplicates"]);
            self::assertSame($after["expected_minor"], $after["balance_minor"], "Web charges must equal fees.");
            if ($s->connection->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== "sqlite" && $writes) {
                // Every distinct confirmed web registration, and only those, is recorded and billed.
                self::assertSame($result["distinct_registrations"], $after["active"] - $before["active"]);
            }
        }
    }

    /** Debug runs only: per-route server time, connection time and statement counts from the private profile. */
    private function profile(string $file, int $concurrency): void
    {
        $routes = [];
        foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
            $row = json_decode($line, true, 8, JSON_THROW_ON_ERROR);
            $routes[$row["route"]][] = $row;
        }
        unlink($file);
        foreach ($routes as $route => $rows) {
            $mean = static fn(string $key): int => (int) round(array_sum(array_column($rows, $key)) / count($rows));
            self::report("profile", ["concurrency" => $concurrency, "route" => $route, "requests" => count($rows),
                "connect_ms" => $mean("connect_ms"), "queries" => $mean("queries"), "query_ms" => $mean("query_ms"),
                "server_ms" => $mean("total_ms"), "top" => end($rows)["top"]]);
        }
    }

    public function testARegistrationRushOnFinalSeatsNeverOversellsAndRefusesCleanly(): void
    {
        $s = $this->fixture->sis;
        if ($s->connection->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === "sqlite") {
            self::markTestSkipped("The concurrent rush needs a supported server engine; SQLite is single-writer.");
        }
        $workers = self::setting("RUSH_WORKERS", 16, 2, 100);
        $operations = self::setting("RUSH_OPERATIONS", 25, 1, 500);
        $hot = self::setting("RUSH_SECTIONS", 200, 10, 2000);
        $pool = self::setting("RUSH_STUDENTS", 2000, 50, 20000);
        mt_srand(self::setting("SEED", 20261230, 1, PHP_INT_MAX));
        // Hot sections with one or two final seats, and one roomy section per student for drops.
        // Each final-seat section accepts a FIFO waitlist, so a full section can take a waitlist join instead.
        $hotSections = [];
        $waitlists = $s->waitlists();
        for ($i = 0; $i < $hot; $i++) {
            $hotSections[] = $section = $this->section($s, $i, $i % 2 === 0 ? 1 : 2, 10000);
            $review = $waitlists->reviewPolicy(
                $section->id,
                new \Domain\Registration\Waitlist\WaitlistPolicy(true, 100)->describe(),
                $waitlists->policy($section->id)["version"],
                "Fictional rush waitlist.",
            );
            $waitlists->confirmPolicy(
                $section->id,
                new EntityId($review["operation_id"]),
                $review["policy"],
                $review["version"],
                $review["reason"],
                $review["review_token"],
            );
        }
        $students = [];
        $roomy = [];
        for ($i = 0; $i < $pool; $i++) {
            $students[] = $student = $s->student($s->user());
            if ($i % 50 === 0) {
                $roomy[] = $this->section($s, 10000 + $i, 60, 10000);
            }
            $section = end($roomy);
            $s->service->register($student->id, $section->id, true);
            $students[$i] = ["id" => $student->id->value, "roomy" => $section->id->value];
        }
        $before = $this->totals($s);
        $directory = $this->fixture->directory() . "/rush";
        mkdir($directory, 0700);
        $this->cleanup[] = static function () use ($directory): void {
            array_map("unlink", glob($directory . "/*"));
            rmdir($directory);
        };
        $processes = [];
        $dropped = [];
        for ($w = 0; $w < $workers; $w++) {
            $ops = [];
            for ($k = 0; $k < $operations; $k++) {
                $student = $students[mt_rand(0, $pool - 1)];
                $roll = mt_rand(1, 10);
                if ($roll === 1 && !isset($dropped[$student["id"]])) {
                    $dropped[$student["id"]] = true;
                    $ops[] = ["kind" => "drop", "student" => $student["id"], "section" => $student["roomy"]];
                } else {
                    $ops[] = ["kind" => $roll === 2 ? "waitlist" : "register", "student" => $student["id"],
                        "section" => $hotSections[mt_rand(0, $hot - 1)]->id->value];
                }
            }
            $input = new InputStream();
            $input->write(json_encode($this->fixture->workerFrame($w) + ["operations" => $ops,
                "ready" => $directory . "/ready-" . $w, "start" => $directory . "/start"], JSON_THROW_ON_ERROR) . "\n");
            $process = new Process([PHP_BINARY, "-d", "memory_limit=128M", "-d", "zend.exception_ignore_args=1",
                dirname(__DIR__) . "/Support/RegistrationRushWorker.php"], $directory);
            $process->setInput($input);
            $process->setTimeout(600);
            $process->start();
            $processes[] = [$process, $input];
        }
        $deadline = microtime(true) + 120;
        while (count(glob($directory . "/ready-*")) < $workers) {
            self::assertLessThan($deadline, microtime(true), "The rush workers did not get ready.");
            usleep(20000);
        }
        $begin = microtime(true);
        touch($directory . "/start");
        $summary = ["accepted" => 0, "rejected" => 0, "retried" => 0, "storage_conflict" => 0, "unexpected" => 0];
        $latency = [];
        $pairs = [];
        $refusals = [];
        $byKind = [];
        foreach ($processes as [$process, $input]) {
            $input->close();
            $process->wait();
            $lines = array_values(array_filter(explode("\n", trim($process->getOutput()))));
            $result = json_decode((string) end($lines), true, 16, JSON_THROW_ON_ERROR);
            self::assertArrayNotHasKey("failure", $result, "A rush worker failed: " . ($result["failure"] ?? ""));
            foreach (array_keys($summary) as $key) {
                $summary[$key] += $result[$key];
            }
            foreach ($result["registered_pairs"] as $pair) {
                $pairs[$pair] = true;
            }
            foreach ($result["refusals"] as $name => $count) {
                $refusals[$name] = ($refusals[$name] ?? 0) + $count;
            }
            foreach ($result["by_kind"] as $kind => $outcomes) {
                foreach ($outcomes as $outcome => $count) {
                    $byKind[$kind][$outcome] = ($byKind[$kind][$outcome] ?? 0) + $count;
                }
            }
            foreach ($result["latency_ms"] as [$kind, $outcome, $ms]) {
                $latency[$kind . "_" . $outcome][] = $ms;
                $latency["all"][] = $ms;
            }
        }
        $wall = microtime(true) - $begin;
        $after = $this->totals($s);
        $statuses = $s->connection->pdo->query("SELECT CASE WHEN s.capacity <= 2 THEN 'final_seat' ELSE 'roomy' END "
            . "AS kind, e.status, COUNT(*) AS n FROM sis_enrollments e JOIN sis_sections s ON s.id = e.section_id "
            . "GROUP BY CASE WHEN s.capacity <= 2 THEN 'final_seat' ELSE 'roomy' END, e.status")
            ->fetchAll(PDO::FETCH_ASSOC);
        self::report("rush", ["engine" => $this->engine($s), "workers" => $workers,
            "operations" => $workers * $operations,
            "hot_sections" => $hot, "wall_seconds" => round($wall, 1),
            "operations_per_second" => round($workers * $operations / $wall, 1),
            "accepted_registrations_per_second" => round(($byKind["register"]["accepted"] ?? 0) / $wall, 1),
            "summary" => $summary, "by_kind" => $byKind, "refusals" => $refusals,
            "distinct_registrations" => count($pairs), "active_before" => $before["active"],
            "active_after" => $after["active"], "enrollments" => $statuses,
            "latency_ms" => array_map(self::percentiles(...), $latency)]);
        self::assertSame(0, $summary["storage_conflict"], "A deadlock or lock timeout reached a person.");
        self::assertSame(0, $summary["unexpected"]);
        self::assertSame(0, $after["oversold"]);
        self::assertSame(0, $after["duplicates"]);
        // Distinct seats: an accepted repeat of a held seat returns the original registration without a second one.
        $registered = count($pairs);
        $drops = $byKind["drop"]["accepted"] ?? 0;
        self::assertSame($before["active"] + $registered - $drops, $after["active"]);
        self::assertSame($after["expected_minor"], $after["balance_minor"], "Charges must equal section fees.");
        $filled = (int) $s->connection->pdo->query("SELECT COUNT(*) FROM sis_enrollments e JOIN sis_sections s "
            . "ON s.id = e.section_id WHERE e.status IN ('A', 'N') AND s.capacity <= 2")->fetchColumn();
        self::assertSame($registered, $filled);
        self::assertLessThanOrEqual(intdiv($hot, 2) * 3, $filled);
    }
}
