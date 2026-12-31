<?php

declare(strict_types=1);

// Opt-in load measurement only: one bounded worker of a fictional registration rush. Private frame through stdin.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit();
}
require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once __DIR__ . '/SisFixture.php';
\Gettext\TranslatorFunctions::register(new \Gettext\Translator());

use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Communications\DefuseMessageCipher;
use Qubus\Config\Collection;
use Qubus\Expressive\Connection\Pdo\Sqlite;

stream_set_timeout(STDIN, 30);
$summary = ['accepted' => 0, 'rejected' => 0, 'retried' => 0, 'storage_conflict' => 0, 'unexpected' => 0,
    'refusals' => [], 'latency_ms' => [], 'by_kind' => [], 'registered_pairs' => []];
try {
    $input = json_decode((string) fgets(STDIN, 4194304), true, 16, JSON_THROW_ON_ERROR);
    if (($input['native'] ?? null) !== null) {
        require_once __DIR__ . '/NativeQualificationDatabase.php';
        $connection = \Tests\Support\NativeQualificationDatabase::workerConnection($input['native']);
        if ($connection->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql') {
            $connection->pdo->prepare("SELECT set_config('application_name', ?, false)")
                ->execute(['etsis_rush_' . (int) $input['worker']]);
            // A rush waits on section locks; allow longer than the harness's five-second statement default.
            $connection->pdo->exec("SET statement_timeout = '30s'");
            $connection->pdo->exec("SET lock_timeout = '20s'");
        } else {
            $connection->pdo->exec('SET SESSION innodb_lock_wait_timeout = 20');
            $connection->pdo->exec('SET SESSION lock_wait_timeout = 20');
        }
    } else {
        $connection = new Sqlite(['driver' => 'pdo_sqlite', 'dsn' => 'sqlite:' . $input['path']]);
        $connection->pdo->exec('PRAGMA busy_timeout = 20000');
    }
    $config = Collection::factory([]);
    $config->setConfigKey('event_history', $input['history']);
    $config->setConfigKey('app', ['crypto_key' => $input['cipher_key']]);
    EventStoreFixture::shareConfig($connection->queryBuilder(), $config);
    $fixture = new SisFixture(
        $connection,
        initialize: false,
        actor: new EntityId($input['actor']),
        cipher: new DefuseMessageCipher($config)
    );
    $fixture->clock->time = new DateTimeImmutable($input['now'])->setTimezone(new DateTimeZone($input['timezone']));
    $waitlists = $fixture->waitlists();
    file_put_contents($input['ready'], 'ready');
    $deadline = microtime(true) + 60;
    while (!is_file($input['start'])) {
        if (microtime(true) >= $deadline) {
            throw new RuntimeException('The rush did not start in time.');
        }
        usleep(2000);
    }
    foreach ($input['operations'] as $operation) {
        $student = new EntityId($operation['student']);
        $section = new EntityId($operation['section']);
        $kind = $operation['kind'];
        $started = hrtime(true);
        $outcome = 'unexpected';
        for ($attempt = 0; $attempt < 3; $attempt++) {
            try {
                if ($kind === 'register') {
                    $fixture->service->register($student, $section, true);
                } elseif ($kind === 'drop') {
                    $review = $fixture->drops->review($student, $section);
                    $fixture->drops->commit(
                        $student,
                        $section,
                        new EntityId($review['enrollment_id']),
                        $review['version'],
                        new EntityId($review['operation_id']),
                        $review['revision'],
                        $review['effective_on'],
                    );
                } else {
                    $review = $waitlists->review($student, $section, 'requested', true, null);
                    $waitlists->confirm(
                        $student,
                        $section,
                        new EntityId($review['operation_id']),
                        $review['action'],
                        true,
                        $review['revision'],
                        $review['review_token'],
                        $review['reason'],
                    );
                }
                $outcome = 'accepted';
                break;
            } catch (ConcurrentModificationException) {
                // A stale reviewed version is refused cleanly; a person would review and submit again.
                ++$summary['retried'];
                $outcome = 'rejected';
                $summary['refusals']['ConcurrentModificationException'] =
                ($summary['refusals']['ConcurrentModificationException'] ?? 0) + 1;
                continue;
            } catch (DomainException | ValidationException $error) {
                $outcome = 'rejected';
                $name = new ReflectionClass($error)->getShortName();
                $summary['refusals'][$name] = ($summary['refusals'][$name] ?? 0) + 1;
                break;
            } catch (PDOException $error) {
                // Deadlocks, serialization failures and lock timeouts must never reach a person.
                $outcome = 'storage_conflict';
                $code = (string) ($error->errorInfo[0] ?? $error->getCode());
                $summary['refusals']['storage_' . $code] = ($summary['refusals']['storage_' . $code] ?? 0) + 1;
                break;
            }
        }
        if ($kind === 'register' && $outcome === 'accepted') {
            // A repeated request for a seat the student already holds returns that registration; count it once.
            $summary['registered_pairs'][] = $operation['student'] . ':' . $operation['section'];
        }
        $summary[$outcome]++;
        $summary['by_kind'][$kind][$outcome] = ($summary['by_kind'][$kind][$outcome] ?? 0) + 1;
        $summary['latency_ms'][] = [$kind, $outcome, round((hrtime(true) - $started) / 1e6, 1)];
    }
    fwrite(STDOUT, json_encode($summary, JSON_THROW_ON_ERROR) . "\n");
} catch (Throwable $error) {
    // Never print provider exceptions, keys or payloads; only a fixed class name for diagnosis.
    $summary['failure'] = new ReflectionClass($error)->getShortName();
    fwrite(STDOUT, json_encode($summary, JSON_THROW_ON_ERROR) . "\n");
    exit(2);
}
