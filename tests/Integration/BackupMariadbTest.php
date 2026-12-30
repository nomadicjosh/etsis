<?php

declare(strict_types=1);

namespace Tests\Integration;

use Infrastructure\Backup\BackupConfiguration;
use Infrastructure\Backup\NativeDatabaseSource;
use Infrastructure\Backup\PrivateBackupPaths;
use Infrastructure\Backup\ResticBackupEngine;
use Infrastructure\Backup\ResticProcess;
use Infrastructure\Backup\RestoreDrill;
use Domain\Shared\Backup\BackupService;
use Infrastructure\Backup\LazyBackupHistory;
use PHPUnit\Framework\TestCase;
use Tests\Support\BackupFixture;

/**
 * Opt-in MariaDB/MySQL round trip in owned disposable databases with fictional rows. Set ETSIS_TEST_RESTIC,
 * ETSIS_TEST_MARIADB (a DSN without dbname), ETSIS_TEST_MARIADB_USER/PASSWORD, ETSIS_TEST_MARIADB_DUMP and
 * ETSIS_TEST_MARIADB_CLIENT. The configured application database is never selected.
 */
final class BackupMariadbTest extends TestCase
{
    private ?BackupFixture $fixture = null;
    private ?\PDO $server = null;
    private array $databases = [];

    protected function setUp(): void
    {
        require_once dirname(__DIR__) . "/Support/BackupFixture.php";
        foreach (["ETSIS_TEST_RESTIC", "ETSIS_TEST_MARIADB", "ETSIS_TEST_MARIADB_DUMP", "ETSIS_TEST_MARIADB_CLIENT"] as $name) {
            if (!is_string(getenv($name)) || getenv($name) === "") {
                self::markTestSkipped("Set " . $name . " to run the opt-in MariaDB backup round trip.");
            }
        }
        $this->server = new \PDO(
            (string) getenv("ETSIS_TEST_MARIADB"),
            (string) getenv("ETSIS_TEST_MARIADB_USER"),
            (string) getenv("ETSIS_TEST_MARIADB_PASSWORD"),
            [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION],
        );
        $this->fixture = new BackupFixture((string) getenv("ETSIS_TEST_RESTIC"));
        $this->fixture->engine->initialize($this->fixture->config->budget());
    }

    protected function tearDown(): void
    {
        foreach ($this->databases as $name) {
            $this->server?->exec("DROP DATABASE IF EXISTS `" . $name . "`");
        }
        $this->fixture?->dispose();
    }

    private function database(string $suffix): string
    {
        $name = "etsis_backup_" . bin2hex(random_bytes(6)) . "_" . $suffix;
        $this->server->exec("CREATE DATABASE `" . $name . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $this->databases[] = $name;
        return $name;
    }

    public function testNativeExportRestoresIntoAnEmptyDisposableDatabaseAndRefusesANonEmptyOne(): void
    {
        $f = $this->fixture;
        $base = (string) getenv("ETSIS_TEST_MARIADB");
        $user = (string) getenv("ETSIS_TEST_MARIADB_USER");
        $source = $this->database("source");
        $drill = $this->database("drill");
        $this->server->exec("CREATE TABLE `" . $source . "`.fictional_records (id CHAR(26) PRIMARY KEY, " .
            "label VARCHAR(80) NOT NULL, payload VARBINARY(64) NOT NULL)");
        $insert = $this->server->prepare("INSERT INTO `" . $source . "`.fictional_records VALUES (?, ?, ?)");
        $rows = [
            ["01JFICTIONAL0000000000001", "Fictional Zoë Ångström", random_bytes(32)],
            ["01JFICTIONAL0000000000002", "Fictional \"quoted\" O'Brien", "\x00\x01\xff"],
        ];
        foreach ($rows as $row) {
            $insert->execute($row);
        }
        $password = $f->root . "/operator/drill.password";
        file_put_contents($password, (string) getenv("ETSIS_TEST_MARIADB_PASSWORD"));
        chmod($password, 0600);
        $f->settings["tools"]["mysql"] = (string) getenv("ETSIS_TEST_MARIADB_DUMP");
        $f->settings["drill"] = [
            "client" => (string) getenv("ETSIS_TEST_MARIADB_CLIENT"),
            "dsn" => $base . ";dbname=" . $drill,
            "username" => $user,
            "password_file" => $password,
        ];
        $f->saveSettings();
        $config = BackupConfiguration::load($f->configurationFile, $f->project, $f->project . "/event-keys.json", true);
        $paths = new PrivateBackupPaths($f->project . "/public");
        $engine = new ResticBackupEngine(
            $config,
            new ResticProcess($config),
            new NativeDatabaseSource(
                ["dsn" => $base . ";dbname=" . $source, "username" => $user,
                    "password" => (string) getenv("ETSIS_TEST_MARIADB_PASSWORD")],
                $config->tools,
            ),
            $paths,
        );
        $service = new BackupService(
            $engine,
            $f->files,
            new LazyBackupHistory(fn() => $f->anchors, $f->storage),
            $f->maintenance,
        );
        $budget = $config->budget();
        $bundle = $service->capture($config->plan, $budget, true);
        self::assertSame("mysql", $engine->read($bundle["snapshot"], $budget)->data["driver"]);
        self::assertSame([], glob($f->root . "/work/*.cnf"), "The private option file must be removed after export.");
        mkdir($f->root . "/drills", 0700);
        $restoreDrill = new RestoreDrill(
            $service,
            $engine,
            $config,
            $paths,
            ["dsn" => $base . ";dbname=" . $source],
            $f->project,
            $f->project . "/event-keys.json",
            $f->storage,
        );
        $result = $restoreDrill->drill($bundle["snapshot"], $f->root . "/drills/first", $budget);
        self::assertSame("passed", $result["checks"]["database_imported"]);
        self::assertSame(2, $result["rows"]);
        $copied = $this->server->query("SELECT id, label, payload FROM `" . $drill . "`.fictional_records ORDER BY id")
            ->fetchAll(\PDO::FETCH_NUM);
        self::assertSame($rows, $copied);
        self::assertSame([], glob($f->root . "/work/*.cnf"));
        try {
            $restoreDrill->drill($bundle["snapshot"], $f->root . "/drills/second", $budget);
            self::fail("A non-empty drill database was accepted.");
        } catch (\RuntimeException $error) {
            self::assertStringContainsString("empty disposable database", $error->getMessage());
        }
        $f->settings["drill"]["dsn"] = $base . ";dbname=" . $source;
        $f->saveSettings();
        $live = BackupConfiguration::load($f->configurationFile, $f->project, $f->project . "/event-keys.json", true);
        $this->expectException(\RuntimeException::class);
        new RestoreDrill(
            $service,
            $engine,
            $live,
            $paths,
            ["dsn" => $base . ";dbname=" . $source],
            $f->project,
            $f->project . "/event-keys.json",
            $f->storage
        )->drill($bundle["snapshot"], $f->root . "/drills/live", $budget);
    }
}
