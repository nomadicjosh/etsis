<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\AlterTable;
use Qubus\Expressive\Migration\Adapter\ConnectionAwareMigrationAdapter;
use Domain\Communications\Service\MessageCipher;
use Domain\User\Service\InstitutionalSessionData;
use Infrastructure\Persistence\{PortableTransactions, SqlRecords};

final class AddSisInstitutionalLoginSessions extends Migration
{
    public function up(): void
    {
        $columns = $this->schema()->getColumns('sis_login_sessions', clear: true);
        if (!in_array('auth_method', $columns, true)) {
            $this->schema()->alter('sis_login_sessions', self::method(...));
        }
        if (!in_array('protected_auth', $columns, true)) {
            $this->schema()->alter('sis_login_sessions', self::protection(...));
        }
        $adapter = $this->getAdapter();
        if (!$adapter instanceof ConnectionAwareMigrationAdapter) {
            throw new LogicException('Institutional session migration requires a database connection.');
        }
        $db = $adapter->connection()->queryBuilder();
        $sql = new SqlRecords($db);
        PortableTransactions::run($db, function () use ($sql): void {
            $sql->lock('sis_access_state', '00000000000000000000000000', 'id');
            $after = null;
            $examined = 0;
            do {
                $q = $sql->quote(...);
                $rows = $sql->fetch(
                    'SELECT * FROM ' . $q('sis_login_sessions')
                    . ($after === null ? '' : ' WHERE ' . $q('id') . ' > ?') . ' ORDER BY ' . $q('id'),
                    $after === null ? [] : [$after],
                    20
                );
                foreach ($rows as $row) {
                    if (++$examined > 2000) {
                        throw new LogicException('Qualify bounded conversion of the larger sign-in inventory first.');
                    }
                    $cipher = $this->getObjectMap()[MessageCipher::class] ?? null;
                    if (!$cipher instanceof MessageCipher) {
                        throw new LogicException('Protected sign-in conversion requires the existing application key.');
                    }
                    $data = new InstitutionalSessionData($cipher);
                    if ($row['protected_auth'] !== null) {
                        $data->open($row);
                    } elseif ($row['auth_method'] === 'password') {
                        // Authenticate the actually recorded header; infer no earlier provider login or person event.
                        $sealed = $data->seal($row, null);
                        if (
                            $sql->execute('UPDATE ' . $q('sis_login_sessions') . ' SET ' . $q('protected_auth')
                            . ' = ? WHERE ' . $q('id') . ' = ? AND ' . $q('protected_auth') . ' IS NULL AND '
                            . $q('auth_method') . ' = ?', [$sealed, $row['id'], 'password']) !== 1
                        ) {
                            throw new LogicException('The sign-in inventory changed during conversion.');
                        }
                    } else {
                        throw new LogicException('An institutional session needs its original protected context.');
                    }
                    $after = $row['id'];
                }
            } while (count($rows) === 20);
        });
    }

    public function down(): void
    {
        throw new LogicException('Preserve institutional sign-in bindings and revocation evidence.');
    }

    public static function method(AlterTable $table): void
    {
        $table->string('auth_method', 16)->notNull()->defaultValue('password');
    }

    public static function protection(AlterTable $table): void
    {
        $table->text('protected_auth');
    }
}
