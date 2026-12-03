<?php

declare(strict_types=1);

namespace Tests\Integration;

use ArrayObject;
use Domain\Communications\Service\MessageCipher;
use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Migration\Adapter\DbalMigrationAdapter;
use Tests\Support\InstitutionalBindingFixture;

final class InstitutionalBindingMigrationTest extends TestCase
{
    public function testEncryptedConnectionConversionPreservesOriginalFactsAndReceipts(): void
    {
        require_once dirname(__DIR__) . '/Support/InstitutionalBindingFixture.php';
        $f = new InstitutionalBindingFixture();
        $f->configure();
        $row = $f->settings->settings('google');
        $old = $f->data->configuration($row);
        unset($old['connection']['trust_id']);
        $sealed = $f->data->seal($row, $old);
        $f->people->sis->sql->update('sis_sso_settings', ['protected_data' => $sealed], ['id' => $row['id']]);
        $tables = [
            'sis_sso_setting_receipts', 'sis_history_events',
            'sis_access_role_permissions', 'sis_access_user_permissions',
        ];
        $before = array_map($f->people->sis->sql->rows(...), $tables);
        $m = new \AddSisInstitutionalIdentityBindings('20261202000005');
        $m->setObjectMap(new ArrayObject([
            'phpmig.adapter' => new DbalMigrationAdapter($f->people->sis->connection, 'migration'),
            MessageCipher::class => $f->people->sis->dropCipher]));
        $m->up();
        $converted = $f->settings->settings('google');
        $actual = $f->data->configuration($converted);
        self::assertSame($row['version'], $converted['version']);
        self::assertNotEmpty($actual['connection']['trust_id']);
        unset($actual['connection']['trust_id']);
        self::assertSame($old, $actual);
        $m->up();
        self::assertSame($converted, $f->settings->settings('google'));
        self::assertSame($before, array_map($f->people->sis->sql->rows(...), $tables));
    }

    public function testMissingDecryptionAuthorityStopsBeforeAnyProtectedConfigurationConversion(): void
    {
        require_once dirname(__DIR__) . '/Support/InstitutionalBindingFixture.php';
        $f = new InstitutionalBindingFixture();
        $f->configure();
        $before = $f->settings->settings('google');
        $m = new \AddSisInstitutionalIdentityBindings('20261202000005');
        $m->setObjectMap(new ArrayObject([
            'phpmig.adapter' => new DbalMigrationAdapter($f->people->sis->connection, 'migration'),
        ]));
        try {
            $m->up();
            self::fail('Migration opened protected configuration without its cipher.');
        } catch (\LogicException) {
            self::assertSame($before, $f->settings->settings('google'));
        }
    }
}
