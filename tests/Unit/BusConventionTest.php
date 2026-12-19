<?php

declare(strict_types=1);

namespace Tests\Unit;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\Process\Process;

final class BusConventionTest extends TestCase
{
    /** Domain types a controller may build or catch: messages, request validators, values, enums and exceptions. */
    private const string CONTROLLER_MAY_USE =
    '#^Domain\\\\(\w+\\\\)*(Command|Query|Validator|ValueObject|Enum|Exception)\\\\#';

    public function testEveryCommandAndQueryHasItsConventionalHandler(): void
    {
        $found = 0;
        $root = dirname(__DIR__, 2) . '/src/Domain';
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root)) as $file) {
            if (!preg_match('#/src/Domain/(\w+)/(Command|Query)/(\w+)\.php$#', $file->getPathname(), $m)) {
                continue;
            }
            $class = 'Domain\\' . $m[1] . '\\' . $m[2] . '\\' . $m[3];
            if (str_ends_with($class, 'Handler')) {
                $message = substr($class, 0, -strlen('Handler'));
                self::assertTrue(class_exists($message), $class . ' handles no message.');
                continue;
            }
            $found++;
            $isQuery = is_a($class, Query::class, true);
            self::assertTrue(
                $isQuery || is_a($class, Command::class, true),
                $class . ' is neither a command nor a query.',
            );
            self::assertStringEndsWith($isQuery ? 'Query' : 'Command', $class);
            self::assertTrue(
                is_a($class . 'Handler', $isQuery ? QueryHandler::class : CommandHandler::class, true),
                $class . ' needs ' . $class . 'Handler beside it.',
            );
        }
        self::assertGreaterThan(0, $found);
    }

    /** New controllers dispatch through the buses; the baseline only shrinks as older ones are retrofitted. */
    public function testControllersUseTheBusesExceptTheShrinkingBaseline(): void
    {
        $baseline = array_values(array_filter(
            array_map('trim', file(dirname(__DIR__) . '/Support/controller-bus-baseline.txt')),
            static fn(string $line): bool => $line !== '' && !str_starts_with($line, '#'),
        ));
        $direct = [];
        foreach (glob(dirname(__DIR__, 2) . '/src/Application/Http/Controller/*.php') as $file) {
            preg_match_all('#\b(Domain(?:\\\\\w+)+)#', (string) file_get_contents($file), $m);
            $domain = array_filter(
                array_unique($m[1]),
                static fn(string $c): bool => preg_match(self::CONTROLLER_MAY_USE, $c . '\\') !== 1,
            );
            if ($domain !== []) {
                $direct[] = basename($file, '.php');
            }
        }
        sort($direct);
        sort($baseline);
        self::assertSame([], array_values(array_diff($direct, $baseline)), 'Dispatch these through the buses.');
        self::assertSame(
            [],
            array_values(array_diff($baseline, $direct)),
            'Retrofitted: remove these from the baseline.',
        );
    }

    /** Boots the real application: every handler resolves through the shared buses and their container. */
    public function testTheApplicationBusesResolveEveryHandler(): void
    {
        $process = new Process(
            [PHP_BINARY, '-d', 'xdebug.mode=off', dirname(__DIR__) . '/Support/BusResolutionChecks.php'],
            dirname(__DIR__, 2),
            ['XDEBUG_MODE' => 'off'],
        );
        $process->setTimeout(60);
        $process->run();
        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());
    }
}
