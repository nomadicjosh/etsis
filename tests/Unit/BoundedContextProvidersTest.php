<?php

declare(strict_types=1);

namespace Tests\Unit;

use Application\Provider\Context\BoundedContexts;
use Application\Provider\Context\ContextServiceProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class BoundedContextProvidersTest extends TestCase
{
    /** Ports outside Domain\ that a context owns: framework-facing adapters and an infrastructure seam. */
    private const array OWNED_OUTSIDE_DOMAIN = [
        \Application\Http\Security\MoodleSessionChannel::class => 'Lms',
        \Application\Http\Security\LoginCookieReader::class => 'User',
        \Infrastructure\Communications\TwilioSmsHttp::class => 'Communications',
        \Codefy\Domain\EventSourcing\TransactionalEventStore::class => 'Shared',
    ];

    /** @return iterable<string, array{class-string<ContextServiceProvider>}> */
    public static function providers(): iterable
    {
        foreach (BoundedContexts::PROVIDERS as $provider) {
            yield new ReflectionClass($provider)->getShortName() => [$provider];
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('providers')]
    public function testEachContextBindsOnlyItsOwnPortsToExistingAdapters(string $provider): void
    {
        $context = substr(new ReflectionClass($provider)->getShortName(), 0, -strlen('ServiceProvider'));
        self::assertDirectoryExists(dirname(__DIR__, 2) . '/src/Domain/' . $context, 'Each provider names a context.');
        $ports = new ReflectionClass($provider)->newInstanceWithoutConstructor()->ports();
        foreach ($ports as $port => $adapter) {
            $owner = self::OWNED_OUTSIDE_DOMAIN[$port] ?? null;
            if ($owner === null && preg_match('/^Domain\\\\(\w+)\\\\/', $port, $m) === 1) {
                $owner = $m[1];
            }
            self::assertSame($context, $owner, $port . ' belongs to another context.');
            self::assertTrue(interface_exists($port) || class_exists($port), $port);
            self::assertTrue(class_exists($adapter), $adapter);
            self::assertTrue(is_a($adapter, $port, true), $adapter . ' does not implement ' . $port);
        }
    }

    public function testEveryContextProviderIsRegisteredOnceAndNoPortIsBoundTwice(): void
    {
        $files = glob(dirname(__DIR__, 2) . '/src/Application/Provider/Context/*ServiceProvider.php');
        $declared = array_map(
            static fn(string $f): string => 'Application\\Provider\\Context\\' . basename($f, '.php'),
            array_filter($files, static fn(string $f): bool => !str_ends_with($f, '/ContextServiceProvider.php')),
        );
        sort($declared);
        $registered = BoundedContexts::PROVIDERS;
        sort($registered);
        self::assertSame($declared, $registered);
        $seen = [];
        foreach (BoundedContexts::PROVIDERS as $provider) {
            foreach (array_keys(new ReflectionClass($provider)->newInstanceWithoutConstructor()->ports()) as $port) {
                self::assertArrayNotHasKey($port, $seen, $port . ' is bound by ' . ($seen[$port] ?? '') . ' too.');
                $seen[$port] = $provider;
            }
        }
        self::assertStringContainsString(
            'BoundedContexts::PROVIDERS',
            (string) file_get_contents(dirname(__DIR__, 2) . '/bootstrap/app.php'),
        );
    }
}
