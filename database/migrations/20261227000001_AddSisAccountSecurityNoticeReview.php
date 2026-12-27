<?php

declare(strict_types=1);

use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\PortableTransactions;
use Infrastructure\Persistence\SqlRecords;
use Qubus\Expressive\Migration\Adapter\ConnectionAwareMigrationAdapter;
use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\AlterTable;
use Qubus\Expressive\Schema\CreateTable;

final class AddSisAccountSecurityNoticeReview extends Migration
{
    private const string PERMISSION = 'admin:security-notices:review';

    public function up(): void
    {
        $schema = $this->schema();
        if (!$schema->hasTable('sis_account_security_notices', clear: true)) {
            throw new LogicException('Create the account security notice queue first.');
        }
        if (!in_array('resends', $schema->getColumns('sis_account_security_notices', clear: true), true)) {
            $schema->alter('sis_account_security_notices', self::uncertainty(...));
        }
        if (!$schema->hasTable('sis_account_security_notice_reviews', clear: true)) {
            $schema->create('sis_account_security_notice_reviews', self::reviews(...));
        }
        $adapter = $this->getAdapter();
        if (!$adapter instanceof ConnectionAwareMigrationAdapter) {
            throw new LogicException('The security notice review authority requires a database connection.');
        }
        $db = $adapter->connection()->queryBuilder();
        $sql = new SqlRecords($db);
        PortableTransactions::run($db, static function () use ($sql): void {
            $sql->lock('sis_access_state', '00000000000000000000000000', 'id');
            $permission = $sql->rows('sis_access_permissions', ['name' => self::PERMISSION], 1)[0] ?? null;
            if ($permission !== null && (int) $permission['is_system'] !== 1) {
                throw new LogicException('Security notice review authority conflicts with a custom permission.');
            }
            if ($permission === null) {
                $permission = ['id' => EntityId::generate()->value];
                $sql->insert('sis_access_permissions', ['id' => $permission['id'], 'name' => self::PERMISSION,
                    'description' => 'Review account security notices whose delivery was uncertain.',
                    'is_system' => 1]);
                $sql->insert('sis_access_implications', ['id' => EntityId::generate()->value,
                    'ancestor_id' => $permission['id'], 'descendant_id' => $permission['id']]);
            }
            $role = $sql->rows('sis_access_roles', ['name' => 'admin'], 1)[0] ?? null;
            if ($role === null || (int) $role['is_system'] !== 1) {
                // No system administrator role to extend; custom roles are never changed here.
                return;
            }
            $pair = ['role_id' => $role['id'], 'permission_id' => $permission['id']];
            if ($sql->rows('sis_access_role_permissions', $pair, 1) === []) {
                $sql->insert('sis_access_role_permissions', ['id' => EntityId::generate()->value, ...$pair]);
            }
        });
    }

    /** When delivery became uncertain, a non-sensitive reason category and how often an operator resent it. */
    public static function uncertainty(AlterTable $t): void
    {
        $t->integer('uncertain_at')->notNull()->defaultValue(0);
        $t->string('uncertain_reason', 24);
        $t->integer('resends')->notNull()->defaultValue(0);
    }

    /** One row per accepted operator decision; the reason is sealed. Support data, not account history. */
    public static function reviews(CreateTable $t): void
    {
        $t->string('id', 26)->primary()->notNull();
        $t->string('notice_id', 26)->notNull();
        $t->string('user_id', 36)->notNull();
        $t->string('kind', 24)->notNull();
        $t->string('action', 16)->notNull();
        $t->string('actor_id', 36)->notNull();
        $t->integer('notice_version')->notNull();
        $t->integer('resend_number')->notNull();
        $t->integer('created_at')->notNull();
        $t->text('sealed_reason')->notNull();
        $t->index(['notice_id', 'id'], 'asnr_notice');
        $t->index(['created_at', 'id'], 'asnr_age');
    }

    public function down(): void
    {
        throw new LogicException('Keep uncertain notice review records and their authority.');
    }
}
