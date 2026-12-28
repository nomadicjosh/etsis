<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Catalog\Course;
use Domain\Finance\ValueObject\Money;
use Domain\Registration\Section;
use Domain\Registration\Waitlist\WaitlistLedger;
use Domain\Registration\Waitlist\WaitlistPolicy;
use Domain\Shared\ValueObject\EntityId;
use PDO;
use PHPUnit\Framework\TestCase;
use SisFixture;
use Tests\Support\QueryStatistics;
use Tests\Support\TimedUnitOfWork;
use Tests\Support\WorkflowRecoveryFixture;

/**
 * Measures the scheduled waitlist offer run against an institution-sized term. Opt-in only: it builds tens of
 * thousands of fictional waitlist requests through the ordinary domain write paths, so it never runs in the
 * ordinary suite. Set ETSIS_WAITLIST_TERM_MEASUREMENT=1, normally together with native qualification, and size
 * the term with the ETSIS_WAITLIST_TERM_* variables. Results go to standard error; no student, person or section
 * identifier is printed.
 */
final class WaitlistTermScaleMeasurementTest extends TestCase
{
    private ?WorkflowRecoveryFixture $native = null;

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . "/Support/SisFixture.php";
        require_once dirname(__DIR__) . "/Support/QueryStatistics.php";
        require_once dirname(__DIR__) . "/Support/TimedUnitOfWork.php";
    }

    protected function tearDown(): void
    {
        $this->native?->close();
        $this->native = null;
    }

    private static function setting(string $name, int $default, int $minimum, int $maximum): int
    {
        $value = getenv("ETSIS_WAITLIST_TERM_" . $name);
        $value = $value === false || $value === "" ? $default : filter_var($value, FILTER_VALIDATE_INT);
        if (!is_int($value) || $value < $minimum || $value > $maximum) {
            self::fail("ETSIS_WAITLIST_TERM_" . $name . " must be " . $minimum . ".." . $maximum . ".");
        }
        return $value;
    }

    private function fixture(): SisFixture
    {
        if (getenv("ETSIS_WORKFLOW_NATIVE_QUALIFICATION") !== "1") {
            return new SisFixture();
        }
        require_once dirname(__DIR__) . "/Support/WorkflowRecoveryFixture.php";
        $this->native = new WorkflowRecoveryFixture();
        return $this->native->sis;
    }

    private static function report(string $line): void
    {
        fwrite(STDERR, $line . "\n");
    }

    public function testTheScheduledOfferRunOverAnInstitutionSizedTerm(): void
    {
        if (getenv("ETSIS_WAITLIST_TERM_MEASUREMENT") !== "1") {
            self::markTestSkipped("Set ETSIS_WAITLIST_TERM_MEASUREMENT=1 to build and measure a full term.");
        }
        $sections = self::setting("SECTIONS", 3000, 10, 20000);
        $full = self::setting("FULL", 1000, 1, $sections);
        $least = self::setting("MIN_WAITING", 5, 1, 100);
        $most = self::setting("MAX_WAITING", 40, $least, 100);
        $per = self::setting("REQUESTS_PER_STUDENT", 3, 1, 10);
        mt_srand(self::setting("SEED", 20261227, 1, PHP_INT_MAX));

        $s = $this->fixture();
        QueryStatistics::install($s->connection->pdo);
        $driver = $s->connection->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $version = $s->connection->pdo->getAttribute(PDO::ATTR_SERVER_VERSION);
        self::report("engine " . $driver . " " . $version);
        $start = microtime(true);

        // Sections that never fill: catalog breadth only.
        for ($i = $full; $i < $sections; $i++) {
            $this->section($s, 30, $i);
        }
        $built = ["empty_sections" => round(microtime(true) - $start, 1)];

        // Full sections with a mix of policies, their waiting queues and the students they draw on.
        $program = EntityId::generate()->value;
        $now = $s->clock->now();
        $drawSoon = $now->modify("+1 hour")->setTimezone(new \DateTimeZone("UTC"))->format('Y-m-d\TH:i:s\Z');
        $drawLater = $now->modify("+30 days")->setTimezone(new \DateTimeZone("UTC"))->format('Y-m-d\TH:i:s\Z');
        $plan = [];
        $requests = 0;
        for ($i = 0; $i < $full; $i++) {
            $waiting = mt_rand($least, $most);
            $requests += $waiting;
            $plan[] = ["capacity" => mt_rand(1, 3), "waiting" => $waiting, "kind" => match (true) {
                $i % 20 < 10 => "fifo",
                $i % 20 < 13 => "priority",
                $i % 20 < 15 => "lottery_due",
                $i % 20 < 16 => "lottery_later",
                $i % 20 < 18 => "fifo_expiring",
                default => "oldest",
            }];
        }
        $pool = [];
        $students = max($most, (int) ceil($requests / $per));
        $phase = microtime(true);
        for ($i = 0; $i < $students; $i++) {
            $pool[] = $student = $s->student($s->user());
            $s->waitlistFacts[$student->id->value] = match ($i % 3) {
                0 => ["program_id" => $program],
                1 => ["earned_credits_milli" => 75000],
                default => [],
            };
        }
        $built["students"] = round(microtime(true) - $phase, 1);

        $waitlists = $s->waitlists();
        $built["fillers"] = $built["policies"] = $built["joins"] = 0.0;
        $rows = [];
        $cursor = 0;
        foreach ($plan as $index => $row) {
            $section = $this->section($s, $row["capacity"], $index);
            $phase = microtime(true);
            $fillers = [];
            for ($k = 0; $k < $row["capacity"]; $k++) {
                $fillers[] = $filler = $s->student($s->user());
                $s->service->register($filler->id, $section->id, true);
            }
            $built["fillers"] += microtime(true) - $phase;
            $phase = microtime(true);
            $policy = match ($row["kind"]) {
                "fifo" => new WaitlistPolicy(true, 100, WaitlistPolicy::TIMED_OFFER, 48),
                "fifo_expiring" => new WaitlistPolicy(true, 100, WaitlistPolicy::TIMED_OFFER, 1),
                "oldest" => new WaitlistPolicy(true, 100),
                "priority" => new WaitlistPolicy(
                    true,
                    100,
                    WaitlistPolicy::TIMED_OFFER,
                    48,
                    WaitlistPolicy::RANKED,
                    [
                        ["label" => "Fictional majors", "program_ids" => [$program]],
                        ["label" => "Sixty credits", "minimum_earned_credits_milli" => 60000],
                    ],
                    WaitlistPolicy::WITHIN_FIFO,
                ),
                default => new WaitlistPolicy(
                    true,
                    100,
                    WaitlistPolicy::TIMED_OFFER,
                    48,
                    WaitlistPolicy::RANKED,
                    [["label" => "Fictional majors", "program_ids" => [$program]]],
                    WaitlistPolicy::WITHIN_LOTTERY,
                    $row["kind"] === "lottery_due" ? $drawSoon : $drawLater,
                ),
            };
            $review = $waitlists->reviewPolicy(
                $section->id,
                $policy->describe(),
                $waitlists->policy($section->id)["version"],
                "Fictional term policy.",
            );
            $waitlists->confirmPolicy(
                $section->id,
                new EntityId($review["operation_id"]),
                $review["policy"],
                $review["version"],
                $review["reason"],
                $review["review_token"],
            );
            $built["policies"] += microtime(true) - $phase;
            $phase = microtime(true);
            for ($k = 0; $k < $row["waiting"]; $k++) {
                $student = $pool[$cursor++ % count($pool)];
                $r = $waitlists->review($student->id, $section->id, "requested", true, null);
                $waitlists->confirm(
                    $student->id,
                    $section->id,
                    new EntityId($r["operation_id"]),
                    $r["action"],
                    true,
                    $r["revision"],
                    $r["review_token"],
                    $r["reason"],
                );
            }
            $built["joins"] += microtime(true) - $phase;
            $rows[] = ["section" => $section, "fillers" => $fillers, "kind" => $row["kind"], "index" => $index];
            if (($index + 1) % 100 === 0) {
                self::report("built " . ($index + 1) . "/" . $full . " full sections in "
                    . round(microtime(true) - $start) . " s");
            }
        }

        // Offers made earlier in the term that will have lapsed by the measured run.
        $phase = microtime(true);
        foreach ($rows as $row) {
            if ($row["kind"] === "fifo_expiring") {
                $this->drop($s, $row["fillers"][0]->id, $row["section"]->id);
            }
        }
        $earlier = $s->waitlistOffers()->sweep(100);
        $built["earlier_run"] = round(microtime(true) - $phase, 1);
        $s->clock->time = $s->clock->time->modify("+2 hours");
        // Seats freed by drops since the earlier run.
        $phase = microtime(true);
        $freed = 0;
        foreach ($rows as $row) {
            if ($row["index"] % 10 === 3) {
                $this->drop($s, $row["fillers"][0]->id, $row["section"]->id);
                ++$freed;
            }
        }
        $built["drops"] = round(microtime(true) - $phase, 1);
        foreach (["fillers", "policies", "joins"] as $key) {
            $built[$key] = round($built[$key], 1);
        }
        $built["total"] = round(microtime(true) - $start, 1);
        self::report("fixture " . json_encode([
            "sections" => $sections,
            "full_sections" => $full,
            "waitlist_requests" => $requests,
            "students" => $students,
            "freed_before_run" => $freed,
            "earlier_run" => array_intersect_key($earlier, array_flip(["sections", "offered", "drawn"])),
            "seconds" => $built,
        ]));
        $this->explain($s);

        $busy = $this->measure($s, "busy");
        self::assertSame(0, $busy["result"]["unavailable"]);
        self::assertFalse($busy["result"]["more"]);
        self::assertGreaterThan(0, $busy["result"]["offered"]);
        self::assertGreaterThan(0, $busy["result"]["expired"]);
        self::assertGreaterThan(0, $busy["result"]["drawn"]);
        $history = \EventStoreFixture::historyDigest($s->sql);
        $idle = $this->measure($s, "idle");
        self::assertSame(0, $idle["result"]["offered"] + $idle["result"]["expired"] + $idle["result"]["drawn"]);
        self::assertSame($history, \EventStoreFixture::historyDigest($s->sql));
        // The hourly pass that verifies every section with waiting requests.
        $every = $this->measure($s, "every_section", true);
        self::assertSame(0, $every["result"]["offered"] + $every["result"]["expired"] + $every["result"]["drawn"]);
        self::assertSame($full, $every["result"]["sections"]);
        self::assertSame($history, \EventStoreFixture::historyDigest($s->sql));

        // Every open offer went to the earliest waiting requests, and never beyond the open seats.
        foreach ($rows as $row) {
            $root = $s->waitlistLedger()->load($row["section"]->id, WaitlistLedger::budget());
            $open = array_keys(array_filter(
                $root->offers(),
                static fn(string $entry): bool => $root->offerOpen($entry, $s->clock->now()),
                ARRAY_FILTER_USE_KEY,
            ));
            $seats = $row["section"]->capacity - $s->registration->sectionCount($row["section"]->id);
            self::assertLessThanOrEqual(max(0, $seats), count($open));
            $order = array_column($root->active(), "id");
            sort($open);
            $first = array_slice($order, 0, count($open));
            sort($first);
            self::assertSame($first, $open);
        }
    }

    /** A fictional section with its own course; numbered codes, so thousands never collide. */
    private function section(SisFixture $s, int $capacity, int $number): Section
    {
        $course = new Course(EntityId::generate(), sprintf("TS-%05d", $number), "Fictional term course", 3000);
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
            new Money(10000, "USD"),
        );
        $s->registration->addSection($section);
        return $section;
    }

    private function drop(SisFixture $s, EntityId $student, EntityId $section): void
    {
        $r = $s->drops->review($student, $section);
        $s->drops->commit(
            $student,
            $section,
            new EntityId($r["enrollment_id"]),
            $r["version"],
            new EntityId($r["operation_id"]),
            $r["revision"],
            $r["effective_on"],
        );
    }

    /** @return array{result:array<string, int|bool>} */
    private function measure(SisFixture $s, string $label, bool $everySection = false): array
    {
        $timed = new TimedUnitOfWork($s->transactions);
        QueryStatistics::reset();
        gc_collect_cycles();
        memory_reset_peak_usage();
        $memory = memory_get_usage();
        $usage = getrusage();
        $start = hrtime(true);
        $offers = $s->waitlistOffers(transactions: $timed);
        $result = $everySection ? $offers->sweep(100, everySection: true) : $offers->sweep(100);
        $wall = (hrtime(true) - $start) / 1e9;
        $after = getrusage();
        $cpu = ($after["ru_utime.tv_sec"] - $usage["ru_utime.tv_sec"]) + ($after["ru_stime.tv_sec"]
            - $usage["ru_stime.tv_sec"]) + (($after["ru_utime.tv_usec"] - $usage["ru_utime.tv_usec"])
            + ($after["ru_stime.tv_usec"] - $usage["ru_stime.tv_usec"])) / 1e6;
        $durations = $timed->durations;
        sort($durations);
        $queries = $timed->queries;
        sort($queries);
        $pick = static function (array $sorted, float $share): float {
            return $sorted === [] ? 0.0 : $sorted[min(count($sorted) - 1, (int) floor($share * count($sorted)))];
        };
        self::report($label . " " . json_encode([
            "result" => $result,
            "wall_seconds" => round($wall, 2),
            "php_cpu_seconds" => round($cpu, 2),
            "statement_seconds" => round(QueryStatistics::seconds(), 2),
            "section_ms" => [
                "p50" => round($pick($durations, 0.5) * 1000, 1),
                "p95" => round($pick($durations, 0.95) * 1000, 1),
                "max" => round(($durations === [] ? 0 : end($durations)) * 1000, 1),
                "mean" => round($durations === [] ? 0 : array_sum($durations) / count($durations) * 1000, 1),
            ],
            "queries_per_section" => [
                "p50" => $pick($queries, 0.5),
                "p95" => $pick($queries, 0.95),
                "max" => $queries === [] ? 0 : end($queries),
            ],
            "statements" => QueryStatistics::$count,
            "outside_sections" => QueryStatistics::$count - array_sum($queries),
            "peak_mib_above_start" => round((memory_get_peak_usage() - $memory) / 1048576, 1),
            "peak_mib" => round(memory_get_peak_usage() / 1048576, 1),
        ]));
        foreach (QueryStatistics::top(8) as $line) {
            self::report("  " . $line);
        }
        return ["result" => $result];
    }

    /** Query plans for the statements the scheduled run repeats, on PostgreSQL only. */
    private function explain(SisFixture $s): void
    {
        $pdo = $s->connection->pdo;
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== "pgsql") {
            return;
        }
        // Refresh statistics for the tables the run reads; a whole-database pass can outlast the statement limit.
        foreach (
            ["sis_waitlist_entries", "sis_waitlist_state", "sis_sections", "sis_enrollments", "sis_history_streams",
                "sis_history_events"] as $table
        ) {
            $pdo->exec("ANALYZE " . $table);
        }
        $section = $pdo->query(
            "SELECT section_id FROM sis_waitlist_entries WHERE status = 'active' ORDER BY section_id "
            . "LIMIT 1 OFFSET 500",
        )->fetchColumn();
        $now = $s->clock->now()->setTimezone(new \DateTimeZone("UTC"))->format('Y-m-d\TH:i:s\Z');
        $plans = [
            "every_section_page" => ["SELECT DISTINCT section_id FROM sis_waitlist_entries WHERE status = ? "
                . "AND section_id > ? ORDER BY section_id LIMIT 101", ["active", $section]],
            "due_section_page" => ["SELECT DISTINCT e.section_id FROM sis_waitlist_entries e LEFT JOIN "
                . "sis_waitlist_state w ON w.section_id = e.section_id LEFT JOIN sis_sections s ON s.id = e.section_id "
                . "WHERE e.status = ? AND e.section_id > ? AND (w.section_id IS NULL OR w.next_due_at IS NULL OR "
                . "w.timed_offers IS NULL OR w.held_offers IS NULL OR w.next_due_at <= ? OR s.id IS NULL OR "
                . "(w.timed_offers = 1 AND s.capacity > w.held_offers + (SELECT COUNT(*) FROM sis_enrollments n "
                . "WHERE n.section_id = s.id AND n.status IN (?, ?)))) ORDER BY e.section_id LIMIT 101",
                ["active", "0", $now, "A", "N"]],
        ];

        foreach ($plans as $name => [$sql, $params]) {
            $statement = $pdo->prepare("EXPLAIN (ANALYZE, BUFFERS) " . $sql);
            $statement->execute($params);
            self::report("plan " . $name);
            foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $line) {
                self::report("  " . $line);
            }
        }
    }
}
