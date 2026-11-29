<?php

declare(strict_types=1);

namespace Tests\Unit;

use Defuse\Crypto\Key;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Communications\DefuseMessageCipher;
use Infrastructure\Operations\PrivateConsoleReceipts;
use Infrastructure\Operations\PhpConsoleLauncher;
use PHPUnit\Framework\TestCase;
use Qubus\Config\Collection;

final class OperationsConsoleStorageTest extends TestCase
{
    private string $root;
    private DefuseMessageCipher $cipher;
    private PrivateConsoleReceipts $store;
    protected function setUp(): void
    {
        $this->root = '/tmp/etsis-operation-storage-' . bin2hex(random_bytes(8));
        mkdir($this->root, 0700);
        $config = Collection::factory([]);
        $config->setConfigKey('app', ['crypto_key' => Key::createNewRandomKey()->saveToAsciiSafeString()]);
        $this->cipher = new DefuseMessageCipher($config);
        $this->store = new PrivateConsoleReceipts($this->cipher, $this->root . '/receipts');
    }
    protected function tearDown(): void
    {
        foreach (
            new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(
                $this->root,
                \FilesystemIterator::SKIP_DOTS
            ), \RecursiveIteratorIterator::CHILD_FIRST) as $f
        ) {
            if ($f->isLink() || !$f->isDir()) {
                unlink($f->getPathname());
            } else {
                rmdir($f->getPathname());
            }
        }
        rmdir($this->root);
    }
    private function receipt(?EntityId $actor = null): array
    {
        return ['id' => EntityId::generate()->value, 'actor' => ($actor ?? EntityId::generate())->value,
            'status' => 'completed', 'action' => 'documents_verify', 'reason' => 'FICTIONAL.PRIVATE.REASON',
            'created_at' => 10000000, 'result' => ['status' => 'ready'], 'token_hash' => str_repeat('a', 64)];
    }
    public function testOwnerPagesAreBoundedAndCiphertextCannotBeSubstitutedForAnotherReceipt(): void
    {
        $owner = EntityId::generate();
        $ids = [];
        $this->store->exclusively(function () use ($owner, &$ids): void {
            for ($n = 0; $n < 24; $n++) {
                $r = $this->receipt($n === 0 ? null : $owner);
                $this->store->save($r);
                if ($n !== 0) {
                    $ids[] = $r['id'];
                }
            }
        });
        rsort($ids, SORT_STRING);
        $page = $this->store->page($owner);
        self::assertCount(20, $page['items']);
        self::assertSame($ids[19], $page['next_after']);
        self::assertCount(3, $this->store->page($owner, new EntityId($page['next_after']))['items']);
        $file = $this->root . '/receipts/' . $ids[0] . '.protected';
        self::assertStringNotContainsString('PRIVATE.REASON', file_get_contents($file));
        $other = EntityId::generate();
        copy($file, $this->root . '/receipts/' . $other->value . '.protected');
        chmod($this->root . '/receipts/' . $other->value . '.protected', 0600);
        $this->expectException(\RuntimeException::class);
        $this->store->find($other);
    }
    public function testBoundedInventoryRefusesFurtherWorkRatherThanDiscardingRecentReceipts(): void
    {
        mkdir($this->root . '/receipts', 0700);
        $this->store->exclusively(function (): void {
            for ($n = 0; $n < 200; $n++) {
                $r = $this->receipt();
                $path = $this->root . '/receipts/' . $r['id'] . '.protected';
                file_put_contents($path, $this->cipher->seal(json_encode($r, JSON_THROW_ON_ERROR)));
                chmod($path, 0600);
            }
            $this->expectException(\RuntimeException::class);
            $this->store->save($this->receipt());
        });
    }
    public function testRetentionPrunesOldTerminalResultsButPreservesUnresolvedRunningWork(): void
    {
        $old = $this->receipt();
        $running = $this->receipt();
        $running['status'] = 'running';
        $new = $this->receipt();
        $new['created_at'] += 2592001;
        $this->store->exclusively(function () use ($old, $running, $new): void {
            $this->store->save($old);
            $this->store->save($running);
            $this->store->save($new);
        });
        self::assertNull($this->store->find(new EntityId($old['id'])));
        self::assertSame($running, $this->store->find(new EntityId($running['id'])));
    }
    public function testSymlinkSpecialControlAndConcurrentLockFailClosed(): void
    {
        mkdir($this->root . '/receipts', 0700);
        $lock = fopen($this->root . '/receipts/operation.lock', 'c+b');
        chmod($this->root . '/receipts/operation.lock', 0600);
        flock($lock, LOCK_EX | LOCK_NB);
        try {
            $this->store->exclusively(static fn() => self::fail('A competing operation obtained the lock.'));
        } catch (\RuntimeException) {
            self::assertTrue(true);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        unlink($this->root . '/receipts/operation.lock');
        mkdir($this->root . '/receipts/operation.lock', 0700);
        try {
            $this->store->exclusively(static fn() => self::fail('A directory became an operations lock.'));
        } catch (\RuntimeException) {
            self::assertTrue(true);
        }
        symlink($this->root . '/receipts', $this->root . '/linked');
        $this->expectException(\RuntimeException::class);
        new PrivateConsoleReceipts($this->cipher, $this->root . '/linked')->page(EntityId::generate());
    }
    public function testRunnerKillsAnOvertimeProcessWithoutCollectingItsOutput(): void
    {
        mkdir($this->root . '/project', 0700);
        mkdir($this->root . '/receipts', 0700);
        file_put_contents($this->root . '/project/codex', <<<'PHP'
<?php
file_put_contents(__DIR__ . '/pid', (string) getmypid());
while (true) {
    usleep(100000);
}
PHP);
        $runner = new PhpConsoleLauncher(PHP_BINARY, $this->root . '/project', $this->root . '/receipts');
        try {
            $runner->launch(EntityId::generate());
            self::fail('An overtime operation escaped its process limit.');
        } catch (\Symfony\Component\Process\Exception\ProcessTimedOutException) {
            $pid = (int) file_get_contents($this->root . '/project/pid');
            self::assertGreaterThan(0, $pid);
            self::assertDirectoryDoesNotExist('/proc/' . $pid);
        }
    }

    public function testRunnerUsesOnlyFixedArgumentsAndSuppressesEveryOutputByte(): void
    {
        mkdir($this->root . '/project', 0700);
        mkdir($this->root . '/receipts', 0700);
        file_put_contents($this->root . '/project/codex', <<<'PHP'
<?php
file_put_contents(__DIR__ . '/arguments.json', json_encode(array_slice($argv, 1)));
echo 'FICTIONAL.PRIVATE.PROCESS.OUTPUT';
fwrite(STDERR, 'FICTIONAL.PRIVATE.PROCESS.ERROR');
PHP);
        $runner = new PhpConsoleLauncher(PHP_BINARY, $this->root . '/project', $this->root . '/receipts');
        $id = EntityId::generate();
        self::assertTrue($runner->ready());
        ob_start();
        try {
            $runner->launch($id);
            self::assertSame('', ob_get_contents());
        } finally {
            ob_end_clean();
        }
        self::assertSame(
            ['sis:operations:run', '--apply', '--operation=' . $id->value],
            json_decode(file_get_contents($this->root . '/project/arguments.json'), true)
        );
        $lock = fopen($this->root . '/receipts/launch.lock', 'c+b');
        flock($lock, LOCK_EX | LOCK_NB);
        try {
            $runner->launch(EntityId::generate());
            self::fail('A competing browser request launched a process.');
        } catch (\RuntimeException) {
            self::assertTrue(true);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
