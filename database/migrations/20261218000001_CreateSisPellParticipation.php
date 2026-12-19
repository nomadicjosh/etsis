<?php

declare(strict_types=1);

use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\PortableTransactions;
use Infrastructure\Persistence\SqlRecords;
use Qubus\Expressive\Migration\Adapter\ConnectionAwareMigrationAdapter;
use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

/**
 * Pell is optional. Institutions turn it on in the staff workspace; once it has recorded history it stays on.
 * An installation that already recorded Pell history starts with Pell on, so existing work keeps its routes.
 */
final class CreateSisPellParticipation extends Migration
{
    /** Pell and its federal exchanges; recorded settings alone do not count as use. */
    private const array PELL_STREAMS = ['pell_award', 'pell_cash_payment', 'pell_overpayment', 'federal_exchange'];

    public function up(): void
    {
        $adapter = $this->getAdapter();
        if (!$adapter instanceof ConnectionAwareMigrationAdapter) {
            throw new LogicException('Pell participation requires a database connection.');
        }
        if (!$this->schema()->hasTable('sis_pell_participation', clear: true)) {
            $this->schema()->create('sis_pell_participation', static function (CreateTable $t): void {
                $t->string('id', 26)->primary()->notNull();
                $t->string('program', 16)->notNull()->unique('spp_program');
                $t->integer('enabled')->notNull();
                $t->integer('version')->notNull();
            });
        }
        if (!$this->schema()->hasTable('sis_pell_participation_changes', clear: true)) {
            $this->schema()->create('sis_pell_participation_changes', static function (CreateTable $t): void {
                $t->string('id', 26)->primary()->notNull();
                $t->string('participation_id', 26)->notNull();
                $t->integer('version')->notNull();
                $t->integer('enabled')->notNull();
                $t->string('actor_id', 36)->notNull();
                $t->string('changed_at', 32)->notNull();
                $t->text('reason')->notNull();
                $t->unique(['participation_id', 'version'], 'sppc_version');
                $t->foreign('participation_id', 'sppc_participation')->references('sis_pell_participation', 'id');
                $t->foreign('actor_id', 'sppc_actor')->references('users', 'user_id');
            });
        }
        $db = $adapter->connection()->queryBuilder();
        PortableTransactions::run($db, static function () use ($db): void {
            $sql = new SqlRecords($db);
            if ($sql->rows('sis_pell_participation', ['program' => 'pell'], 1) === []) {
                $placeholders = implode(', ', array_fill(0, count(self::PELL_STREAMS), '?'));
                $used = $sql->fetch(
                    'SELECT ' . $sql->quote('id') . ' FROM ' . $sql->quote('sis_history_streams')
                    . ' WHERE ' . $sql->quote('stream_type') . ' IN (' . $placeholders . ')',
                    self::PELL_STREAMS,
                    1,
                ) !== [];
                $sql->insert('sis_pell_participation', ['id' => EntityId::generate()->value, 'program' => 'pell',
                    'enabled' => $used ? 1 : 0, 'version' => 0]);
            }
            $name = 'admin:pell:configure';
            $permission = $sql->rows('sis_access_permissions', ['name' => $name], 1)[0] ?? null;
            if ($permission !== null && (int) $permission['is_system'] !== 1) {
                throw new LogicException('Conflicting Pell participation authority.');
            }
            $id = $permission['id'] ?? EntityId::generate()->value;
            if ($permission === null) {
                $sql->insert('sis_access_permissions', ['id' => $id, 'name' => $name,
                    'description' => 'Turn Pell grants on or off for the institution.', 'is_system' => 1]);
            }
            $edge = ['ancestor_id' => $id, 'descendant_id' => $id];
            if ($sql->rows('sis_access_implications', $edge, 1) === []) {
                $sql->insert('sis_access_implications', ['id' => EntityId::generate()->value] + $edge);
            }
        });
    }

    public function down(): void
    {
        throw new LogicException('Preserve the Pell participation decision and its attributed changes.');
    }
}
