<?php

declare(strict_types=1);

use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\PortableTransactions;
use Infrastructure\Persistence\SqlRecords;
use Qubus\Expressive\Migration\Adapter\ConnectionAwareMigrationAdapter;
use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

final class CreateSisInstitutionalSignInSettings extends Migration
{
    public function up(): void
    {
        if (!$this->schema()->hasTable('sis_sso_settings', true)) {
            $this->schema()->create('sis_sso_settings', self::settings(...));
        }
        if (!$this->schema()->hasTable('sis_sso_setting_receipts', true)) {
            $this->schema()->create('sis_sso_setting_receipts', self::receipts(...));
        }
        $adapter = $this->getAdapter();
        if (!$adapter instanceof ConnectionAwareMigrationAdapter) {
            throw new LogicException('Institutional sign-in setup requires a database connection.');
        }
        $db = $adapter->connection()->queryBuilder();
        $sql = new SqlRecords($db);
        PortableTransactions::run($db, static function () use ($sql): void {
            $sql->lock('sis_access_state', '00000000000000000000000000', 'id');
            foreach (['google', 'microsoft'] as $provider) {
                if ($sql->rows('sis_sso_settings', ['provider' => $provider], 1) === []) {
                    $sql->insert('sis_sso_settings', ['id' => EntityId::generate()->value,
                        'provider' => $provider, 'version' => 0, 'protected_data' => null]);
                }
            }
            if ($sql->rows('sis_access_permissions', ['name' => 'admin:sso:configure'], 1) === []) {
                $permission = EntityId::generate()->value;
                $sql->insert('sis_access_permissions', ['id' => $permission, 'name' => 'admin:sso:configure',
                    'description' => 'Configure institutional Google and Microsoft sign-in.', 'is_system' => 1]);
                $sql->insert('sis_access_implications', ['id' => EntityId::generate()->value,
                    'ancestor_id' => $permission, 'descendant_id' => $permission]);
            }
        });
    }

    public static function settings(CreateTable $t): void
    {
        $t->string('id', 26)->primary()->notNull();
        $t->string('provider', 16)->notNull()->unique('sso_settings_provider');
        $t->integer('version')->notNull();
        $t->text('protected_data');
    }

    public static function receipts(CreateTable $t): void
    {
        $t->string('id', 26)->primary()->notNull();
        $t->string('settings_id', 26)->notNull();
        $t->string('actor_id', 36)->notNull();
        $t->text('protected_data')->notNull();
        $t->foreign('settings_id', 'sso_receipt_settings_fk')->references('sis_sso_settings', 'id');
        $t->foreign('actor_id', 'sso_receipt_actor_fk')->references('users', 'user_id');
    }

    public function down(): void
    {
        throw new LogicException('Preserve institutional sign-in settings and accepted administrative receipts.');
    }
}
