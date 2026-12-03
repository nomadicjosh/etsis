<?php

declare(strict_types=1);

namespace Tests\Integration;

use Application\Console\Commands\PruneInstitutionalAttemptsCommand;
use ArrayObject;
use Codefy\Framework\Application;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Service\{InstitutionalLoginAttempts, InstitutionalSignInException};
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\{PreserveGlobalState, RunInSeparateProcess};
use Qubus\Expressive\Migration\Adapter\DbalMigrationAdapter;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\Support\InstitutionalAttemptFixture;

final class InstitutionalAttemptOperationsTest extends TestCase
{
    private function fixture(): InstitutionalAttemptFixture
    {
        require_once dirname(__DIR__) . '/Support/InstitutionalAttemptFixture.php';
        return new InstitutionalAttemptFixture();
    }

    public function testBoundedPreviewAndCleanupPreserveActiveCorruptAndAuthoritativeSources(): void
    {
        $f = $this->fixture();
        $s = $f->bindings->people->sis;
        $service = $f->service();
        $service->begin('google');
        $consumed = $service->begin('google');
        $f->providerFailure = true;
        try {
            $service->exchange(
                'google',
                $f->state($consumed),
                'fictional-code',
                $consumed->browserSecret,
                static fn() => true
            );
            self::fail('Fictional provider failure did not occur.');
        } catch (InstitutionalSignInException) {
            self::assertSame(1, $f->exchanges);
        }
        $service->begin('google');
        $row = $s->sql->rows('sis_sso_attempts')[2];
        $s->sql->update('sis_sso_attempts', ['protected_data' => 'fictional-corrupt'], ['id' => $row['id']]);
        $s->clock->time = $s->clock->time->modify('+10 minutes');
        $active = $service->begin('google'); // Opportunistic cleanup removes two valid expired rows only.
        self::assertCount(2, $s->sql->rows('sis_sso_attempts'));
        $s->clock->time = $s->clock->time->modify('+10 minutes');
        $before = $s->sql->rows('sis_sso_attempts');
        $protected = array_map($s->sql->rows(...), [
            'sis_history_events', 'sis_sso_settings', 'sis_sso_setting_receipts',
            'users', 'sis_access_user_roles', 'sis_access_role_permissions']);
        $preview = $service->prune();
        self::assertSame(['applied' => false, 'examined' => 2, 'eligible' => 1, 'removed' => 0,
            'invalid' => 1, 'batch_full' => false], $preview);
        self::assertSame($before, $s->sql->rows('sis_sso_attempts'));
        $limited = $service->prune(apply: true, limit: 1);
        self::assertSame(1, $limited['examined']);
        self::assertTrue($limited['batch_full']);
        $applied = $service->prune(apply: true);
        self::assertSame(1, $applied['removed']);
        self::assertSame(1, $applied['invalid']);
        self::assertSame($protected, array_map($s->sql->rows(...), ['sis_history_events', 'sis_sso_settings',
            'sis_sso_setting_receipts', 'users', 'sis_access_user_roles', 'sis_access_role_permissions']));
        self::assertSame('fictional-corrupt', $s->sql->rows('sis_sso_attempts')[0]['protected_data']);
        $service->cancel($active->browserSecret);
    }

    public function testTheGlobalAttemptBudgetStopsUnboundedAnonymousStorage(): void
    {
        $f = $this->fixture();
        $s = $f->bindings->people->sis;
        $service = $f->service();
        $service->begin('google');
        $template = $s->sql->rows('sis_sso_attempts')[0];
        $s->transactions->run(function () use ($s, $template): void {
            for ($i = 1; $i < 10000; ++$i) {
                $row = $template;
                $row['id'] = EntityId::generate()->value;
                $row['state_hash'] = hash('sha256', 'fictional-state-' . $i);
                $row['browser_hash'] = hash('sha256', 'fictional-browser-' . $i);
                $s->sql->insert('sis_sso_attempts', $row);
            }
        });
        $this->expectException(InstitutionalSignInException::class);
        $service->begin('google');
    }

    public function testMigrationRerunPreservesPendingAttemptsSettingsAndEvents(): void
    {
        $f = $this->fixture();
        $s = $f->bindings->people->sis;
        $f->service()->begin('google');
        $tables = ['sis_sso_attempts', 'sis_sso_settings', 'sis_sso_setting_receipts', 'sis_history_events'];
        $before = array_map($s->sql->rows(...), $tables);
        $migration = new \CreateSisInstitutionalLoginAttempts('20261202000006');
        $migration->setObjectMap(new ArrayObject([
            'phpmig.adapter' => new DbalMigrationAdapter($s->connection, 'migration'),
        ]));
        $migration->up();
        self::assertSame($before, array_map($s->sql->rows(...), $tables));
        $this->expectException(\LogicException::class);
        $migration->down();
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testOperatorCommandDefaultsToPreviewAndRequiresExplicitApply(): void
    {
        $f = $this->fixture();
        $f->service()->begin('google');
        $f->bindings->people->sis->clock->time = $f->bindings->people->sis->clock->time->modify('+10 minutes');
        $app = new Application(['basePath' => dirname(__DIR__, 2)]);
        $app->delegate(InstitutionalLoginAttempts::class, fn() => $f->service());
        $test = new CommandTester(new PruneInstitutionalAttemptsCommand($app));
        self::assertSame(0, $test->execute([]));
        self::assertStringContainsString('Preview only; no records changed', $test->getDisplay());
        self::assertCount(1, $f->bindings->people->sis->sql->rows('sis_sso_attempts'));
        self::assertSame(2, $test->execute(['--limit' => '501']));
        self::assertCount(1, $f->bindings->people->sis->sql->rows('sis_sso_attempts'));
        self::assertSame(0, $test->execute(['--apply' => true, '--limit' => '1']));
        self::assertStringContainsString('removed: 1', $test->getDisplay());
        self::assertSame([], $f->bindings->people->sis->sql->rows('sis_sso_attempts'));
    }
}
