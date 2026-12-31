<?php

declare(strict_types=1);

namespace Infrastructure\Persistence;

use PDO;
use Qubus\Expressive\Connection\Pdo\Mysql;

/**
 * MariaDB and MySQL sessions read committed data, as PostgreSQL does by default. Decisions take explicit row locks.
 * Under REPEATABLE READ, a locking read of a row that does not exist yet, such as a new event stream or operation
 * receipt, also locks the index gap after it, so concurrent appends to different streams deadlock on insert.
 * Readers that need one snapshot set their own isolation for that transaction.
 */
final class MysqlConnection extends Mysql
{
    protected function createPdo(array $config): PDO
    {
        $pdo = parent::createPdo($config);
        $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
        return $pdo;
    }
}
