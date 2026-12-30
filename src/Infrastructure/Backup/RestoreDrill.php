<?php

declare(strict_types=1);

namespace Infrastructure\Backup;

use Domain\Shared\Backup\BackupBudget;
use Domain\Shared\Backup\BackupService;
use Domain\Shared\EventSourcing\HistoryAnchorService;
use Domain\Shared\EventSourcing\HistoryAnchorStorage;
use Infrastructure\EventSourcing\HistoricalSchemaRegistry;
use Infrastructure\EventSourcing\ProtectedEventCodec;
use Infrastructure\EventSourcing\SqlHistoricalEventStore;
use Infrastructure\EventSourcing\SqlHistoricalIntegrityVerifier;
use Infrastructure\EventSourcing\SqlHistoryInventory;
use Infrastructure\Persistence\DatabaseUnitOfWork;
use Infrastructure\Persistence\PostgresConnection;
use Infrastructure\Persistence\SqlRecords;
use Infrastructure\SystemClock;
use Qubus\Config\Collection;
use Qubus\Expressive\Connection\DriverConnection;
use Qubus\Expressive\Connection\PdoConnection;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Restore a bundle into a new private directory and an empty disposable database, then check it read-only with
 * the recovered keys. It never touches the live database, starts workers, contacts integrations or replays
 * business side effects. The disposable database is left in place for the operator to inspect and drop.
 */
final readonly class RestoreDrill
{
    public function __construct(
        private BackupService $service,
        private ResticBackupEngine $engine,
        private BackupConfiguration $config,
        private PrivateBackupPaths $paths,
        #[\SensitiveParameter] private array $live,
        private string $project,
        private ?string $keyring,
        private HistoryAnchorStorage $anchors,
        private ?RestoreDispositionCheck $dispositions = null,
    ) {
    }

    public function drill(
        string $snapshot,
        string $destination,
        BackupBudget $budget,
        ?string $cutoverFile = null,
    ): array {
        $scope = $this->config->plan->scope;
        $manifest = $this->engine->read($snapshot, $budget);
        if ($cutoverFile !== null && $manifest->mode() !== "quiesced") {
            return ["status" => "online_bundle_not_a_cutover_boundary"];
        }
        $restored = $this->service->restore($snapshot, $destination, $scope, $budget);
        $target = $this->target($manifest->data["driver"], $destination);
        $connection = $this->connect($target);
        if ($connection->listTables() !== []) {
            throw new RuntimeException("Use an empty disposable database for the drill.");
        }
        $this->import($target, $destination . "/database.dump", $budget);
        $checks = ["bundle_verified" => "passed", "database_imported" => "passed"];
        $history = $this->history($connection, $destination);
        $rows = $this->config->plan->historyRows;
        try {
            $anchor = $this->anchors->read(
                $this->config->plan->checkpointDirectory . "/" . $manifest->data["id"] . ".anchor",
                $this->config->plan->checkpointKey,
            );
            $checks["journal_checkpoint"] = $history->compare($anchor, $scope, $rows) ? "passed" : "failed";
        } catch (\Throwable) {
            $checks["journal_checkpoint"] = "failed";
        }
        $cutover = null;
        if ($cutoverFile !== null) {
            try {
                $cutover = $history->compareCutover(
                    $anchor ?? throw new RuntimeException(),
                    $this->anchors->read($cutoverFile, $this->config->plan->checkpointKey),
                    $scope,
                    $rows,
                );
            } catch (\Throwable) {
                $cutover = "not_verified";
            }
            $checks["cutover_checkpoint"] = $cutover === "both_checkpoints_match" ? "passed" : "failed";
        }
        if ($this->dispositions !== null) {
            try {
                $found = $this->dispositions->check($destination, $scope, false, $budget);
                $checks["removed_records"] =
                $found["documents_found"] === 0 && $found["advising_after_backup"] === 0 ? "passed" : "review";
            } catch (\Throwable) {
                // A cold drill on a recovery host may have no live database to compare with.
                $checks["removed_records"] = "not_checked";
            }
        }
        $counts = $this->counts($connection);
        $failed = in_array("failed", $checks, true);
        $result = [
            "status" => $cutoverFile !== null
                ? ($failed ? "cutover_refused" : "cutover_ready")
                : ($failed ? "drill_failed" : "drill_passed"),
            "bundle" => $restored["bundle"],
            "mode" => $manifest->mode(),
            "checks" => $checks,
            "cutover" => $cutover,
            "tables" => $counts["tables"],
            "rows" => $counts["rows"],
            "database_changed" => false,
            "activated" => false,
        ];
        $this->paths->newFile(
            $destination . "/drill-report.json",
            json_encode([...$result, "checked_at" => gmdate("Y-m-d\\TH:i:s\\Z")], JSON_THROW_ON_ERROR),
        );
        return $result;
    }

    /** @return array{driver:string,dsn:string,username:string,password:string,client:string,file?:string} */
    private function target(string $driver, string $destination): array
    {
        $drill = $this->config->drill;
        if ($driver === "sqlite") {
            $client = $drill["client"] ?? $this->config->tools["sqlite"] ?? null;
            if (isset($drill["dsn"]) || !is_string($client) || !is_executable($client)) {
                throw new RuntimeException("Configure the SQLite drill client.");
            }
            $file = $destination . "/drill.sqlite";
            return ["driver" => "pdo_sqlite", "dsn" => "sqlite:" . $file, "username" => "", "password" => "",
                "client" => $client, "file" => $file];
        }
        if (!isset($drill["dsn"], $drill["client"]) || !str_starts_with($drill["dsn"], $driver . ":")) {
            throw new RuntimeException("Configure a disposable drill database for this engine.");
        }
        $password = isset($drill["password_file"]) ? trim($this->paths->secret($drill["password_file"], 4096)) : "";
        $target = ["driver" => "pdo_" . $driver, "dsn" => $drill["dsn"], "username" => $drill["username"],
            "password" => $password, "client" => $drill["client"]];
        if (self::sameDatabase($target["dsn"], (string) ($this->live["dsn"] ?? ""))) {
            throw new RuntimeException("The drill database must not be the live application database.");
        }
        return $target;
    }

    /** Same engine, host or socket, port and database name, compared case-insensitively. */
    public static function sameDatabase(string $first, string $second): bool
    {
        return self::endpoint($first) === self::endpoint($second);
    }

    private static function endpoint(string $dsn): string
    {
        if (!preg_match('/^(pgsql|mysql):(.*)$/D', $dsn, $match)) {
            return $dsn;
        }
        $parts = [];
        foreach (explode(";", $match[2]) as $part) {
            $pair = explode("=", $part, 2);
            if (count($pair) === 2) {
                $parts[strtolower($pair[0])] = strtolower($pair[1]);
            }
        }
        $port = $parts["port"] ?? ($match[1] === "pgsql" ? "5432" : "3306");
        return $match[1] . "|" . ($parts["host"] ?? $parts["unix_socket"] ?? "") . "|" . $port . "|" .
        ($parts["dbname"] ?? "");
    }

    private function connect(#[\SensitiveParameter] array $target): PdoConnection
    {
        if (isset($target["file"])) {
            $this->paths->newFile($target["file"], "");
        }
        $settings = ["driver" => $target["driver"], "dsn" => $target["dsn"],
            "username" => $target["username"], "password" => $target["password"]];
        $connection = $target["driver"] === "pdo_pgsql"
        ? new PostgresConnection($settings)
        : DriverConnection::make($settings);
        if (!$connection instanceof PdoConnection) {
            throw new RuntimeException("The drill database requires PDO.");
        }
        return $connection;
    }

    private function import(#[\SensitiveParameter] array $target, string $dump, BackupBudget $budget): void
    {
        $input = fopen($dump, "rb");
        $option = null;
        $environment = ["PATH" => "/usr/bin:/bin", "LANG" => "C"];
        try {
            if ($target["driver"] === "pdo_sqlite") {
                $command = [$target["client"], "-batch", "-bail", $target["file"]];
            } elseif ($target["driver"] === "pdo_pgsql") {
                $parts = [];
                foreach (explode(";", substr($target["dsn"], 6)) as $part) {
                    $pair = explode("=", $part, 2);
                    if (count($pair) === 2) {
                        $parts[$pair[0]] = $pair[1];
                    }
                }
                $command = [$target["client"], "--no-owner", "--no-privileges", "--single-transaction",
                    "--exit-on-error", "--no-password", "--dbname=" . ($parts["dbname"] ?? ""), $dump];
                $environment += ["PGHOST" => $parts["host"] ?? "", "PGPORT" => $parts["port"] ?? "5432",
                    "PGUSER" => $target["username"], "PGPASSWORD" => $target["password"],
                    "PGSSLMODE" => $parts["sslmode"] ?? "prefer", "PGCONNECT_TIMEOUT" => "5"];
                fclose($input);
                $input = null;
            } else {
                $parts = NativeDatabaseSource::mysqlParts($target["dsn"]);
                $option = $this->config->workDirectory . "/drill-" . bin2hex(random_bytes(8)) . ".cnf";
                $this->paths->newFile(
                    $option,
                    NativeDatabaseSource::mysqlOptions($parts, $target["username"], $target["password"]),
                );
                $command = [$target["client"], "--defaults-extra-file=" . $option, "--batch",
                    "--default-character-set=" . ($parts["charset"] ?? "utf8mb4"), $parts["dbname"]];
            }
            $env = [];
            foreach (array_keys(getenv() + $_ENV + $_SERVER) as $name) {
                $env[$name] = false;
            }
            $process = new Process(
                $command,
                env: array_replace($env, $environment),
                input: $input,
                timeout: $budget->remaining()
            );
            $process->disableOutput();
            $process->run();
            if (!$process->isSuccessful()) {
                throw new RuntimeException("The drill database import did not complete.");
            }
        } finally {
            if (is_resource($input)) {
                fclose($input);
            }
            if ($option !== null && is_file($option)) {
                unlink($option);
            }
        }
    }

    private function history(PdoConnection $connection, string $destination): HistoryAnchorService
    {
        $config = Collection::factory([]);
        $appKey = $destination . "/files" . $this->project . "/.enc.key";
        $config->setConfigKey("app", ["crypto_key" => is_file($appKey) ? trim((string) file_get_contents($appKey)) : ""]);
        $keys = [];
        if ($this->keyring !== null && $this->keyring !== "") {
            $ring = $destination . "/files" . $this->keyring;
            $keys = json_decode((string) file_get_contents($ring, false, null, 0, 65537), true, 8, JSON_THROW_ON_ERROR);
            if (!is_array($keys) || $keys === [] || array_is_list($keys)) {
                throw new RuntimeException("The recovered event keyring is incomplete.");
            }
        }
        $config->setConfigKey("event_history", ["active_key_id" => array_key_first($keys) ?? "app-v1", "keys" => $keys]);
        $sql = new SqlRecords($connection->queryBuilder());
        $codec = new ProtectedEventCodec($config);
        $schemas = new HistoricalSchemaRegistry();
        $clock = new SystemClock();
        $store = new SqlHistoricalEventStore(
            $sql,
            new DatabaseUnitOfWork($connection->queryBuilder()),
            $clock,
            $codec,
            $schemas,
        );
        return new HistoryAnchorService(
            new SqlHistoryInventory($sql),
            new SqlHistoricalIntegrityVerifier($sql, $store, $codec, $schemas),
            $clock,
        );
    }

    /** @return array{tables:int,rows:int} */
    private function counts(PdoConnection $connection): array
    {
        $tables = $connection->listTables();
        if (count($tables) > 1000) {
            throw new RuntimeException("The drill database exceeds its table allowance.");
        }
        $quote = $connection->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === "mysql" ? "`" : '"';
        $rows = 0;
        foreach ($tables as $table) {
            if (preg_match('/^[A-Za-z0-9_]{1,64}$/D', (string) $table) !== 1) {
                continue;
            }
            $rows += (int) $connection->pdo->query("SELECT COUNT(*) FROM " . $quote . $table . $quote)->fetchColumn();
        }
        return ["tables" => count($tables), "rows" => $rows];
    }

    public function __debugInfo(): array
    {
        return ["restore_drill" => "[private isolated recovery check]"];
    }
}
