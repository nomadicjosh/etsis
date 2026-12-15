<?php

declare(strict_types=1);

namespace Tests\Integration;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\Process\Process;

final class RegistrationCounterConcurrencyTest extends TestCase
{
    public function testPublicRegistrationGuardUsesProvidersCsrfPrivateResponsesAndBusyRecovery(): void
    {
        $process = new Process([PHP_BINARY, '-d', 'memory_limit=96M',
            dirname(__DIR__) . '/Support/ConsoleStatusSmoke.php', 'check-registration-throttle']);
        $process->setTimeout(10);
        $process->run();
        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());
    }

    public static function scopes(): iterable
    {
        yield 'same network peer' => ['peer'];
        yield 'same email across peers' => ['email'];
        yield 'global budget across peers' => ['global'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('scopes')]
    public function testSeparateProcessesShareTheAllowanceWithoutLostCounterUpdates(string $scope): void
    {
        $root = sys_get_temp_dir() . '/etsis-registration-workers-' . bin2hex(random_bytes(8));
        mkdir($root, 0700);
        // Translation helpers bootstrap only this empty fictional application when a request is blocked.
        mkdir($root . '/bootstrap', 0700);
        mkdir($root . '/config', 0700);
        file_put_contents(
            $root . '/bootstrap/app.php',
            '<?php return new \\Codefy\\Framework\\Application(["basePath" => dirname(__DIR__)]);',
        );
        file_put_contents($root . '/config/app.php', '<?php return ["locale_domain" => "etsis"];');
        $workers = [];
        try {
            foreach (['one', 'two'] as $worker) {
                $process = new Process([
                    PHP_BINARY, '-d', 'memory_limit=64M',
                    __DIR__ . '/../Support/RegistrationCounterWorker.php', $root, $worker, $scope,
                ], $root, ['APP_BASE_PATH' => $root, 'XDEBUG_MODE' => 'off']);
                $process->setTimeout(6);
                $process->start();
                $workers[] = $process;
            }
            $deadline = microtime(true) + 4;
            while (!is_file($root . '/ready-one') || !is_file($root . '/ready-two')) {
                if (microtime(true) >= $deadline) {
                    self::fail('The bounded registration workers did not become ready.');
                }
                usleep(10000);
            }
            file_put_contents($root . '/start', 'start');
            $statuses = [];
            foreach ($workers as $index => $process) {
                $process->wait();
                self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());
                $results = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
                self::assertCount(20, $results);
                if ($index === 0) {
                    $serial = array_splice($results, 14);
                    self::assertNotContains(503, $serial);
                    self::assertSame(429, $serial[5]);
                }
                $statuses = array_merge($statuses, $results);
            }
            self::assertCount(34, $statuses);
            self::assertContains(200, $statuses);
            $statuses = array_merge($statuses, $serial);
            self::assertCount(40, $statuses);
            $accepted = count(array_filter($statuses, static fn (int $status): bool => $status === 200));
            self::assertGreaterThanOrEqual(1, $accepted);
            self::assertLessThanOrEqual(5, $accepted);
            self::assertContains(429, $statuses);
            self::assertSame([], array_diff($statuses, [200, 429, 503]));
            $maximum = match ($scope) {
                'peer' => 2, 'email' => 4, default => 41
            };
            self::assertGreaterThanOrEqual(1, count(glob($root . '/locks/*')));
            self::assertLessThanOrEqual($maximum, count(glob($root . '/locks/*')));
            self::assertLessThanOrEqual($maximum, count(glob($root . '/cache/*')));
            $target = match ($scope) {
                'peer' => inet_pton('192.0.2.10'),
                'email' => 'email:applicant@example.invalid',
                default => 'global:prospect-account-creation',
            };
            $identifier = hash_hmac('sha256', 'public-registration:' . $target, str_repeat('fictional-key-', 4));
            foreach (glob($root . '/cache/*') as $path) {
                $content = file_get_contents($path);
                self::assertStringNotContainsString('192.0.2.10', $content);
                self::assertStringNotContainsString('fictional-key', $content);
                self::assertStringNotContainsString('applicant@example.invalid', $content);
            }
            $cache = new \Qubus\Cache\Psr6\ItemPool(new \Qubus\Cache\Adapter\FileSystemCacheAdapter(
                new \League\Flysystem\Filesystem(new \League\Flysystem\Local\LocalFilesystemAdapter($root . '/cache'))
            ));
            $limiter = new \Codefy\Framework\Http\Throttle\RateLimiter($cache);
            $limiter->add(new \Codefy\Framework\Http\Throttle\Condition(600, 5));
            $observed = $limiter->getIntervals('public-registration:' . $identifier)[0]->count;
            $counted = count(array_filter($statuses, static fn (int $status): bool => $status !== 503));
            // A later scope may fail busy after this counter advances; conservative counting is retained.
            self::assertGreaterThanOrEqual($counted, $observed);
            self::assertLessThanOrEqual(40, $observed);
        } finally {
            foreach ($workers as $process) {
                if ($process->isRunning()) {
                    $process->stop(0);
                }
            }
            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST,
            );
            foreach ($files as $file) {
                $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }
            rmdir($root);
        }
    }
}
