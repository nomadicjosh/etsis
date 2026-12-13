<?php

declare(strict_types=1);

namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class PhpLogProbeCommandTest extends TestCase
{
    public function testConfiguredCliLogReceivesTheExactMarkerWithoutRevealingTheDestination(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'etsis-php-log-probe-');
        self::assertIsString($path);
        try {
            $command = $this->runProbe($path, ['--json']);
            $command->mustRun();
            $result = json_decode($command->getOutput(), true, flags: JSON_THROW_ON_ERROR);
            self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/D', $result['reference']);
            self::assertSame([
                'status' => 'submitted',
                'reference' => $result['reference'],
                'delivery_confirmed' => false,
                'records_changed' => false,
            ], $result);
            self::assertStringNotContainsString($path, $command->getOutput());
            $log = (string) file_get_contents($path);
            self::assertSame(1, substr_count($log, 'etsis.php_log_probe'));
            self::assertStringContainsString('etsis.php_log_probe reference=' . $result['reference'], $log);

            $human = $this->runProbe($path);
            $human->mustRun();
            self::assertStringContainsString('Delivery is not confirmed.', $human->getOutput());
            self::assertMatchesRegularExpression('/Probe reference: [0-9a-f]{32}/', $human->getOutput());
            self::assertStringNotContainsString($result['reference'], $human->getOutput());
        } finally {
            unlink($path);
        }
    }

    public function testHelpDoesNotSendAMarkerAndMissingDestinationIsNeverReportedAsDelivered(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'etsis-php-log-probe-');
        self::assertIsString($path);
        try {
            $this->runProbe($path, ['--help'])->mustRun();
            self::assertSame('', file_get_contents($path));

            $command = $this->runProbe($path . '/missing.log', ['--json']);
            $command->run();
            $result = json_decode($command->getOutput(), true, flags: JSON_THROW_ON_ERROR);
            self::assertFalse($result['delivery_confirmed']);
            self::assertFalse($result['records_changed']);
            self::assertContains($result['status'], ['submitted', 'unavailable']);
            self::assertStringNotContainsString($path, $command->getOutput());
            self::assertSame('', file_get_contents($path));
        } finally {
            unlink($path);
        }
    }

    private function runProbe(string $logPath, array $options = []): Process
    {
        $root = dirname(__DIR__, 2);
        return new Process([
            PHP_BINARY, '-d', 'display_errors=0', '-d', 'error_log=' . $logPath,
            'codex', 'sis:diagnostics:php-log', ...$options,
        ], $root, ['APP_BASE_PATH' => $root]);
    }
}
