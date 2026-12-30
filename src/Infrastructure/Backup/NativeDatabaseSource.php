<?php

declare(strict_types=1);

namespace Infrastructure\Backup;

use RuntimeException;

/** Native consistent logical exports, streamed directly into Restic without a plaintext dump file. */
final readonly class NativeDatabaseSource
{
    public function __construct(
        #[\SensitiveParameter] private array $connection,
        private array $tools,
    ) {
    }

    public function driver(): string
    {
        $dsn = $this->connection["dsn"] ?? "";
        return match (true) {
            is_string($dsn) && str_starts_with($dsn, "pgsql:") => "pgsql",
            is_string($dsn) && str_starts_with($dsn, "sqlite:") => "sqlite",
            is_string($dsn) && str_starts_with($dsn, "mysql:") => "mysql",
            default => throw new RuntimeException(
                "This database driver requires a separately qualified backup adapter.",
            ),
        };
    }

    /**
     * The MySQL-family client reads credentials from a private option file that the engine writes into the
     * private work directory for the export only, never from arguments or the environment.
     *
     * @return array{command:list<string>,environment:array<string,string>,option_file?:array{path:string,bytes:string}}
     */
    public function export(?string $workDirectory = null): array
    {
        $driver = $this->driver();
        $binary = $this->tools[$driver] ?? null;
        if (!is_string($binary) || !is_executable($binary)) {
            throw new RuntimeException(
                "The native database export tool is unavailable.",
            );
        }
        if ($driver === "sqlite") {
            $path = substr($this->connection["dsn"], 7);
            if (
                !str_starts_with($path, "/") ||
                realpath($path) !== $path ||
                !is_file($path)
            ) {
                throw new RuntimeException(
                    "Use an existing local SQLite database.",
                );
            }
            return [
                "command" => [$binary, "-batch", "-readonly", $path, ".dump"],
                "environment" => [],
            ];
        }
        if ($driver === "mysql") {
            return $this->mysql($binary, $workDirectory);
        }
        $parts = [];
        foreach (explode(";", substr($this->connection["dsn"], 6)) as $part) {
            if ($part === "") {
                continue;
            }
            $pair = explode("=", $part, 2);
            if (
                count($pair) !== 2 ||
                isset($parts[$pair[0]]) ||
                !in_array(
                    $pair[0],
                    ["host", "port", "dbname", "sslmode"],
                    true,
                ) ||
                $pair[1] === "" ||
                preg_match('/[\x00-\x20\x7f]/', $pair[1]) === 1
            ) {
                throw new RuntimeException(
                    "Use the supported explicit PostgreSQL DSN fields.",
                );
            }
            $parts[$pair[0]] = $pair[1];
        }
        if (
            !isset($parts["host"], $parts["dbname"]) ||
            (isset($parts["port"]) &&
                (preg_match('/^[0-9]{1,5}$/D', $parts["port"]) !== 1 ||
                    (int) $parts["port"] < 1 ||
                    (int) $parts["port"] > 65535)) ||
            (isset($parts["sslmode"]) &&
                !in_array(
                    $parts["sslmode"],
                    [
                        "disable",
                        "allow",
                        "prefer",
                        "require",
                        "verify-ca",
                        "verify-full",
                    ],
                    true,
                ))
        ) {
            throw new RuntimeException(
                "Use an explicit supported PostgreSQL connection.",
            );
        }
        return [
            "command" => [
                $binary,
                "--format=custom",
                "--no-password",
                "--no-owner",
                "--no-acl",
                "--lock-wait-timeout=1500ms",
            ],
            "environment" => [
                "PGHOST" => $parts["host"],
                "PGPORT" => $parts["port"] ?? "5432",
                "PGDATABASE" => $parts["dbname"],
                "PGUSER" => $this->connection["username"] ?? "",
                "PGPASSWORD" => $this->connection["password"] ?? "",
                "PGCONNECT_TIMEOUT" => "5",
                "PGAPPNAME" => "etsis-backup",
                "PGSSLMODE" => $parts["sslmode"] ?? "prefer",
                "PGOPTIONS" =>
                    "-c statement_timeout=60000 -c lock_timeout=1500 -c default_transaction_read_only=on",
            ],
        ];
    }

    /**
     * @return array{host?:string,port?:string,dbname:string,charset?:string,unix_socket?:string}
     */
    public static function mysqlParts(string $dsn): array
    {
        $parts = [];
        foreach (explode(";", substr($dsn, 6)) as $part) {
            if ($part === "") {
                continue;
            }
            $pair = explode("=", $part, 2);
            if (
                count($pair) !== 2 ||
                isset($parts[$pair[0]]) ||
                !in_array($pair[0], ["host", "port", "dbname", "charset", "unix_socket"], true) ||
                $pair[1] === "" ||
                preg_match('/[\x00-\x20\x7f"\\\\]/', $pair[1]) === 1
            ) {
                throw new RuntimeException("Use the supported explicit MySQL DSN fields.");
            }
            $parts[$pair[0]] = $pair[1];
        }
        if (
            !str_starts_with($dsn, "mysql:") ||
            !isset($parts["dbname"]) ||
            preg_match('/^[A-Za-z0-9_]{1,64}$/D', $parts["dbname"]) !== 1 ||
            (!isset($parts["host"]) && !isset($parts["unix_socket"])) ||
            (isset($parts["port"]) &&
                (preg_match('/^[0-9]{1,5}$/D', $parts["port"]) !== 1 ||
                    (int) $parts["port"] < 1 || (int) $parts["port"] > 65535)) ||
            (isset($parts["charset"]) && preg_match('/^[a-z0-9]{1,32}$/D', $parts["charset"]) !== 1)
        ) {
            throw new RuntimeException("Use an explicit supported MySQL connection.");
        }
        return $parts;
    }

    /** Private [client] option text; values are quoted with backslash escapes. */
    public static function mysqlOptions(
        array $parts,
        #[\SensitiveParameter] string $username,
        #[\SensitiveParameter] string $password,
    ): string {
        $quote = static fn(string $value): string => '"' . addcslashes($value, "\\\"") . '"';
        if (preg_match('/[\x00-\x1f\x7f]/', $username . $password) === 1) {
            throw new RuntimeException("Use printable MySQL credentials.");
        }
        $lines = ["[client]", "user=" . $quote($username), "password=" . $quote($password)];
        if (isset($parts["unix_socket"])) {
            $lines[] = "socket=" . $quote($parts["unix_socket"]);
        } else {
            $lines[] = "host=" . $quote($parts["host"]);
            $lines[] = "port=" . ($parts["port"] ?? "3306");
            $lines[] = "protocol=TCP";
        }
        return implode("\n", $lines) . "\n";
    }

    private function mysql(string $binary, ?string $workDirectory): array
    {
        if ($workDirectory === null || !str_starts_with($workDirectory, "/")) {
            throw new RuntimeException("The MySQL export needs the private work directory.");
        }
        $parts = self::mysqlParts($this->connection["dsn"]);
        $path = $workDirectory . "/export-" . bin2hex(random_bytes(8)) . ".cnf";
        return [
            "command" => [
                $binary,
                "--defaults-extra-file=" . $path,
                "--single-transaction",
                "--quick",
                "--routines",
                "--triggers",
                "--hex-blob",
                "--no-tablespaces",
                "--skip-dump-date",
                "--default-character-set=" . ($parts["charset"] ?? "utf8mb4"),
                $parts["dbname"],
            ],
            "environment" => [],
            "option_file" => [
                "path" => $path,
                "bytes" => self::mysqlOptions(
                    $parts,
                    (string) ($this->connection["username"] ?? ""),
                    (string) ($this->connection["password"] ?? ""),
                ),
            ],
        ];
    }

    public function __debugInfo(): array
    {
        return ["database_source" => "[private configured database]"];
    }

    public function __serialize(): array
    {
        return $this->__debugInfo();
    }
}
