<?php

declare(strict_types=1);

use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\PortableTransactions;
use Infrastructure\Persistence\SqlRecords;
use Qubus\Expressive\Migration\Adapter\ConnectionAwareMigrationAdapter;
use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

final class CreateSisInstitutionProfile extends Migration
{
    private const string PROFILE = '00000000000000000000000001';

    public function up(): void
    {
        if (!$this->schema()->hasTable('sis_institution_profile', true)) {
            $this->schema()->create('sis_institution_profile', self::profile(...));
        }
        $adapter = $this->getAdapter();
        if (!$adapter instanceof ConnectionAwareMigrationAdapter) {
            throw new LogicException('The institution profile requires a database connection.');
        }
        $db = $adapter->connection()->queryBuilder();
        $sql = new SqlRecords($db);
        PortableTransactions::run($db, static function () use ($sql): void {
            if ($sql->rows('sis_institution_profile', ['id' => self::PROFILE], 1) === []) {
                $sql->insert('sis_institution_profile', ['id' => self::PROFILE, 'name' => null, 'version' => 0,
                    'updated_at' => null, 'updated_by' => null]);
            }
            $name = 'admin:institution:configure';
            $old = $sql->rows('sis_access_permissions', ['name' => $name], 1)[0] ?? null;
            if ($old !== null && (int) $old['is_system'] !== 1) {
                throw new LogicException('Institution profile authority conflicts with a custom permission.');
            }
            if ($old === null) {
                $permission = EntityId::generate()->value;
                $sql->insert('sis_access_permissions', ['id' => $permission, 'name' => $name,
                    'description' => 'Maintain the institution name shown in messages and pages.', 'is_system' => 1]);
                $sql->insert('sis_access_implications', ['id' => EntityId::generate()->value,
                    'ancestor_id' => $permission, 'descendant_id' => $permission]);
            }
        });
    }

    public static function profile(CreateTable $t): void
    {
        $t->string('id', 26)->primary()->notNull();
        $t->string('name', 120);
        $t->integer('version')->notNull();
        $t->string('updated_at', 32);
        $t->string('updated_by', 36);
    }

    public function down(): void
    {
        throw new LogicException('Preserve the institution profile and its configuration authority.');
    }
}
