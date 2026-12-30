<?php

declare(strict_types=1);

require_once __DIR__ . "/BackupFixture.php";
$binary = getenv("ETSIS_TEST_RESTIC");
if (!is_string($binary) || !is_executable($binary)) {
    throw new RuntimeException(
        "The bounded backup command fixture requires an explicit Restic test executable.",
    );
}
$f = new \Tests\Support\BackupFixture($binary);
try {
    $app->delegate(\Qubus\Expressive\Connection::class, static function () {
        throw new RuntimeException(
            "Operator recovery must not connect to the active application database.",
        );
    });
    $kernel->bootstrap();
    $command = $kernel->all()["sis:backup"];
    if (!($command instanceof \Codefy\Framework\Console\ConsoleCommand)) {
        throw new RuntimeException(
            "Backup operators must use the framework ConsoleCommand.",
        );
    }
    $test = new \Symfony\Component\Console\Tester\CommandTester($command);
    $invalid = [
        [],
        ["--action" => "capture"],
        [
            "--action" => "restore",
            "--snapshot" => "latest",
            "--destination" => "/private/new",
        ],
        ["--action" => "list", "--quiesced" => true],
        ["--action" => "init", "--snapshot" => str_repeat("a", 64)],
        ["--action" => "capture", "--quiesced" => true, "--online" => true],
        ["--action" => "list", "--online" => true],
        ["--action" => "hold", "--snapshot" => str_repeat("a", 64)],
        ["--action" => "hold", "--reason" => "Fictional."],
        ["--action" => "retention", "--apply" => true],
        ["--action" => "retention", "--reason" => "Fictional preview."],
        ["--action" => "list", "--apply" => true],
        ["--action" => "status", "--scheduled" => true],
        ["--action" => "retention", "--apply" => true, "--scheduled" => true, "--reason" => "Fictional."],
        ["--action" => "restore-check"],
        ["--action" => "status", "--restored" => "/private/restore"],
        ["--action" => "rotate-password", "--new-password-file" => "/private/next"],
        ["--action" => "rotate-password", "--reason" => "Fictional."],
        ["--action" => "drill", "--snapshot" => str_repeat("a", 64)],
        ["--action" => "drill", "--snapshot" => str_repeat("a", 64), "--destination" => "/private/d", "--apply" => true],
        ["--action" => "cutover-check", "--snapshot" => str_repeat("a", 64), "--destination" => "/private/d"],
        ["--action" => "list", "--cutover-file" => "/private/cutover.anchor"],
    ];
    foreach ($invalid as $options) {
        if (
            $test->execute(["--json" => true] + $options) !== 2 ||
            json_decode($test->getDisplay(), true)["status"] !== "invalid_input"
        ) {
            throw new RuntimeException(
                "Invalid backup options reached operational storage.",
            );
        }
    }
    $options = ["--config-file" => $f->configurationFile, "--json" => true];
    if ($test->execute(["--action" => "init"] + $options) !== 0) {
        throw new RuntimeException(
            "The real backup command failed private repository initialization.",
        );
    }
    $result = $f->service->capture(
        $f->config->plan,
        $f->config->budget(),
        true,
    );
    if (
        $test->execute($options) !== 0 ||
        count(json_decode($test->getDisplay(), true)["items"]) !== 1
    ) {
        throw new RuntimeException(
            "The real backup command did not list the complete bundle.",
        );
    }
    $f->settings["tools"] = ["pgsql" => "/lost/native/tool"];
    $f->settings["includes"] = ["/lost/original/installation"];
    $f->saveSettings();
    if (
        $test->execute(
            [
                "--action" => "restore",
                "--snapshot" => $result["snapshot"],
                "--destination" => $f->root . "/cold-restore",
            ] + $options,
        ) !== 0
    ) {
        throw new RuntimeException(
            "Cold recovery tried to resolve the live database or original source files.",
        );
    }
    $restored = json_decode($test->getDisplay(), true);
    if (
        $restored["status"] !== "restored" ||
        $restored["activated"] ||
        $restored["database_changed"] ||
        str_contains($test->getDisplay(), "fictional-never-log-this") ||
        str_contains($test->getDisplay(), $f->root)
    ) {
        throw new RuntimeException(
            "The operator command lost its private isolated-output boundary.",
        );
    }
    $snapshot = $result["snapshot"];
    $hold = ["--action" => "hold", "--snapshot" => $snapshot, "--reason" => "Fictional records request."];
    if (
        $test->execute($hold + $options) !== 0 ||
        json_decode($test->getDisplay(), true)["status"] !== "held" ||
        $test->execute(["--action" => "retention"] + $options) !== 0 ||
        json_decode($test->getDisplay(), true)["status"] !== "retention_preview"
    ) {
        throw new RuntimeException("The real backup command did not hold a bundle or preview retention.");
    }
    if (
        $test->execute(["--action" => "status"] + $options) !== 0
    ) {
        throw new RuntimeException("The backup status command failed.");
    }
    $status = json_decode($test->getDisplay(), true);
    if (
        $status["status"] !== "status" || $status["holds"] !== 1 || $status["complete_bundles"] !== 1 ||
        $status["scheduled"] !== false || $status["stale"] !== false ||
        str_contains($test->getDisplay(), $f->root) || str_contains($test->getDisplay(), "fictional-never-log-this") ||
        str_contains($test->getDisplay(), "password")
    ) {
        throw new RuntimeException("Backup status lost its counts or exposed private paths or secrets.");
    }
    // Scheduled online capture and retention exist only when an operator sets their daily times.
    $scheduled = static function () use ($app, $kernel): array {
        $services = $app->make(\Codefy\Framework\Scheduler\Schedule::class);
        $schedule = new \Codefy\Framework\Scheduler\Schedule(
            $services->dispatcher,
            $services->timeZone,
            $services->mutex,
        );
        new ReflectionMethod($kernel, "schedule")->invoke($kernel, $schedule);
        $found = [];
        foreach ($schedule->allProcessors() as $processor) {
            if (str_contains((string) $processor, "sis:backup")) {
                $found[] = $processor->getExpression() . " " . $processor;
            }
        }
        return $found;
    };
    if ($scheduled() !== []) {
        throw new RuntimeException("Backups were scheduled without an operator-set time.");
    }
    // The config collection merges arrays for an existing key, so set the group as a whole.
    $times = static function (string $capture, string $retention) use ($app): void {
        $app->configContainer->setConfigKey("backups", ["schedule" => $capture, "retention_at" => $retention]);
    };
    $times("02:30", "04:15");
    $tasks = $scheduled();
    if (
        count($tasks) !== 2 ||
        !str_starts_with($tasks[0], "30 2 * * *") || !str_contains($tasks[0], "--action=capture --online") ||
        !str_starts_with($tasks[1], "15 4 * * *") || !str_contains($tasks[1], "--action=retention --apply --scheduled")
    ) {
        throw new RuntimeException("Scheduled backup times were not registered: " . implode("; ", $tasks));
    }
    $times("25:99", "");
    if ($scheduled() !== []) {
        throw new RuntimeException("An invalid backup time was scheduled.");
    }
    $times("02:30", "");
    if (
        $test->execute(["--action" => "status"] + $options) !== 0 ||
        json_decode($test->getDisplay(), true)["scheduled"] !== true ||
        json_decode($test->getDisplay(), true)["next_scheduled_at"] === null
    ) {
        throw new RuntimeException("Backup status did not report the schedule.");
    }
    $times("", "");
} finally {
    $f->dispose();
}
