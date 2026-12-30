<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Migration;

use Qubus\Expressive\Connection;
use PDO;
use LogicException;

final class PortableView
{
    public static function exists(Connection $connection, string $name): bool
    {
        if (preg_match('/^sis_[a-z_]+$/D', $name) !== 1) {
            throw new LogicException("Use a known view identifier.");
        }
        $query = match ($connection->pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) {
            "sqlite"
            => "SELECT name FROM sqlite_master WHERE type='view' AND name=?",
            "pgsql"
            => "SELECT table_name FROM information_schema.views WHERE table_schema=current_schema() AND table_name=?",
            "mysql"
            => "SELECT table_name FROM information_schema.views WHERE table_schema=DATABASE() AND table_name=?",
            "sqlsrv",
            "dblib"
            => "SELECT table_name FROM information_schema.views WHERE table_schema=SCHEMA_NAME() AND table_name=?",
            "oci" => "SELECT VIEW_NAME FROM USER_VIEWS WHERE VIEW_NAME=?",
            default => throw new LogicException(
                "This database requires an explicit view metadata dialect.",
            ),
        };
        $statement = $connection->pdo->prepare($query);
        $statement->execute([$name]);
        $found = $statement->fetchColumn() !== false;
        $statement->closeCursor();
        return $found;
    }

    /**
     * A NULL string column for a later branch of a view's UNION. MySQL rejects VARCHAR as a cast target and gives a
     * cast the connection's collation, which can clash with the tables' collation; a bare NULL takes the first
     * branch's column type there. MariaDB accepts the same bare NULL. The other dialects keep the explicit cast.
     */
    public static function nullString(Connection $connection, int $length): string
    {
        if ($connection->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === "mysql") {
            return "NULL";
        }
        return "CAST(NULL AS VARCHAR(" . $length . "))";
    }
}
