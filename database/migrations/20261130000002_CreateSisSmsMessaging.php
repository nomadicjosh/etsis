<?php

declare(strict_types=1);

use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\PortableTransactions;
use Infrastructure\Persistence\SqlRecords;
use Qubus\Expressive\Migration\Adapter\ConnectionAwareMigrationAdapter;
use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

final class CreateSisSmsMessaging extends Migration
{
    public const string SETTINGS_ID = '00000000000000000000000001';

    public static function settings(CreateTable $t): void
    {
        $t->string('id', 26)->primary()->notNull();
        $t->integer('version')->notNull();
        $t->text('protected_data');
        $t->integer('verify_window')->notNull();
        $t->integer('verify_count')->notNull();
    }

    public static function preferences(CreateTable $t): void
    {
        $t->string('id', 26)->primary()->notNull();
        $t->foreign('id', 'sms_person_fk')->references('sis_persons', 'id');
        $t->string('owner_user_id', 26)->notNull();
        $t->integer('version')->notNull();
        $t->string('state', 16)->notNull();
        $t->string('phone_key', 64)->unique()->notNull();
        $t->string('consent_id', 26);
        $t->integer('blocked')->notNull();
        $t->integer('verify_window')->notNull();
        $t->integer('verify_count')->notNull();
        $t->string('last_request', 20)->notNull();
        $t->integer('check_count')->notNull();
        $t->text('protected_data');
    }

    public static function deliveries(CreateTable $t): void
    {
        $t->string('id', 26)->primary()->notNull();
        $t->foreign('id', 'sms_delivery_fk')->references('sis_deliveries', 'id');
        $t->string('consent_id', 26)->notNull();
        $t->string('phone_key', 64)->notNull();
        $t->string('context_hash', 64)->notNull();
        $t->integer('version')->notNull();
        $t->string('state', 16)->notNull();
        $t->text('protected_data');
    }

    public function up(): void
    {
        foreach (
            [
            'sis_sms_settings' => self::settings(...),
            'sis_sms_preferences' => self::preferences(...),
            'sis_sms_deliveries' => self::deliveries(...),
            ] as $name => $definition
        ) {
            if (!$this->schema()->hasTable($name, clear: true)) {
                $this->schema()->create($name, $definition);
            }
        }
        $adapter = $this->getAdapter();
        if (!$adapter instanceof ConnectionAwareMigrationAdapter) {
            throw new LogicException('SMS setup requires a database connection.');
        }
        $db = $adapter->connection()->queryBuilder();
        $sql = new SqlRecords($db);
        PortableTransactions::run($db, static function () use ($sql): void {
            if ($sql->rows('sis_sms_settings', ['id' => self::SETTINGS_ID], 1) === []) {
                $sql->insert('sis_sms_settings', ['id' => self::SETTINGS_ID, 'version' => 0,
                    'protected_data' => null, 'verify_window' => 0, 'verify_count' => 0]);
            }
            foreach (
                [
                'sis:communications:sms:manage' => 'Configure optional institutional text messaging.',
                'sis:communications:sms:send' => 'Send reviewed text messages to consenting verified recipients.',
                ] as $name => $description
            ) {
                $row = $sql->rows('sis_access_permissions', ['name' => $name], 1)[0] ?? null;
                if ($row !== null && (int) $row['is_system'] !== 1) {
                    throw new LogicException('SMS permission conflicts with a custom definition.');
                }
                $id = $row['id'] ?? EntityId::generate()->value;
                if ($row === null) {
                    $sql->insert('sis_access_permissions', ['id' => $id, 'name' => $name,
                        'description' => $description, 'is_system' => 1]);
                }
                if ($sql->rows('sis_access_implications', ['ancestor_id' => $id, 'descendant_id' => $id], 1) === []) {
                    $sql->insert('sis_access_implications', ['id' => EntityId::generate()->value,
                        'ancestor_id' => $id, 'descendant_id' => $id]);
                }
            }
        });
    }

    public function down(): void
    {
        throw new LogicException('Preserve consent suppression and uncertain text-message receipts.');
    }
}
