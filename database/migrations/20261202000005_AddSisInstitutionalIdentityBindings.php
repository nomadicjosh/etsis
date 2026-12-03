<?php

declare(strict_types=1);

use Domain\Communications\Service\MessageCipher;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\PortableTransactions;
use Infrastructure\Persistence\SqlRecords;
use Qubus\Expressive\Migration\Adapter\ConnectionAwareMigrationAdapter;
use Qubus\Expressive\Migration\Migration;

final class AddSisInstitutionalIdentityBindings extends Migration
{
    public function up(): void
    {
        $adapter = $this->getAdapter();
        if (!$adapter instanceof ConnectionAwareMigrationAdapter) {
            throw new LogicException('Institutional identity setup requires a database connection.');
        }
        $db = $adapter->connection()->queryBuilder();
        $sql = new SqlRecords($db);
        PortableTransactions::run($db, function () use ($sql): void {
            $sql->lock('sis_access_state', '00000000000000000000000000', 'id');
            foreach (['google', 'microsoft'] as $provider) {
                $row = $sql->one('sis_sso_settings', ['provider' => $provider]);
                if ($row['protected_data'] !== null) {
                    $this->convert($sql, $row);
                }
            }
            if ($sql->rows('sis_access_permissions', ['name' => 'admin:sso:link'], 1) === []) {
                $id = EntityId::generate()->value;
                $sql->insert('sis_access_permissions', [
                    'id' => $id, 'name' => 'admin:sso:link',
                    'description' => 'Review provider identity links for existing institutional accounts.',
                    'is_system' => 1,
                ]);
                $sql->insert('sis_access_implications', ['id' => EntityId::generate()->value,
                    'ancestor_id' => $id, 'descendant_id' => $id]);
            }
        });
    }

    private function convert(SqlRecords $sql, array $row): void
    {
        try {
            $cipher = $this->getObjectMap()[MessageCipher::class] ?? null;
            if (
                !$cipher instanceof MessageCipher || !is_string($row['protected_data'])
                || strlen($row['protected_data']) > 32768
            ) {
                throw new LogicException();
            }
            $value = json_decode($cipher->open($row['protected_data']), true, 12, JSON_THROW_ON_ERROR);
            $header = $row;
            unset($header['protected_data']);
            $header['version'] = (int) $header['version'];
            ksort($header);
            if (
                !is_array($value) || count($value) !== 2 || ($value['header'] ?? null) !== $header
                || !is_array($value['data'] ?? null)
                || array_keys($value['data']) !== [
                    'enabled', 'students_enabled', 'connection', 'actor_id', 'recorded_at', 'reason',
                ]
            ) {
                throw new LogicException();
            }
            $connection = $value['data']['connection'];
            if ($connection === null) {
                return;
            }
            if (!is_array($connection)) {
                throw new LogicException();
            }
            if (array_keys($connection) === ['client_id', 'client_secret', 'authority', 'email_domains', 'trust_id']) {
                new EntityId($connection['trust_id']);
                return;
            }
            if (array_keys($connection) !== ['client_id', 'client_secret', 'authority', 'email_domains']) {
                throw new LogicException();
            }
            // Introduce a current trust reference, preserving every original configuration value/version.
            $value['data']['connection']['trust_id'] = EntityId::generate()->value;
            if (
                $sql->update(
                    'sis_sso_settings',
                    ['protected_data' => $cipher->seal(json_encode($value, JSON_THROW_ON_ERROR))],
                    ['id' => $row['id'], 'version' => $row['version']]
                ) !== 1
            ) {
                throw new LogicException();
            }
        } catch (Throwable) {
            throw new LogicException(
                'Authenticate and explicitly convert the protected institutional settings before continuing.'
            );
        }
    }

    public function down(): void
    {
        throw new LogicException('Preserve provider trust identities, account links and recorded decisions.');
    }
}
