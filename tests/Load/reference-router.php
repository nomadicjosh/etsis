<?php

declare(strict_types=1);

// Opt-in loopback entry point for the reference-institution web measurement. Never part of the application.
$stateFile = getenv('ETSIS_REFERENCE_LOAD_STATE');
if (
    PHP_SAPI !== 'cli-server' || !is_string($stateFile) || !is_file($stateFile)
    || (fileperms($stateFile) & 0077) !== 0 || ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1'
) {
    http_response_code(404);
    return;
}
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/fixture/health/') {
    echo 'ready';
    return;
}
$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';
require_once $root . '/tests/Support/EventStoreFixture.php';

use Codefy\Framework\Auth\Gate;
use Qubus\Config\Collection;
use Qubus\Expressive\Connection\Pdo\Sqlite;

try {
    $state = json_decode((string) file_get_contents($stateFile), true, 16, JSON_THROW_ON_ERROR);
    $directory = $state['directory'];
    foreach (
        [
        'APP_BASE_PATH' => $directory, 'APP_ENV' => 'testing', 'APP_TIMEZONE' => 'UTC',
        'DB_CONNECTION' => 'sqlite', 'DB_DSN' => 'sqlite::memory:', 'APP_BASE_URL' => $state['base_url'],
        ] as $name => $value
    ) {
        $_ENV[$name] = $_SERVER[$name] = $value;
    }
    ini_set('session.save_path', $directory . '/sessions');
    $_SERVER['DOCUMENT_ROOT'] = $directory . '/public';
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    $_SERVER['PHP_SELF'] = '/index.php';
    $profile = getenv('ETSIS_REFERENCE_PROFILE') === '1';
    $connectStarted = hrtime(true);
    if ($state['native'] !== null) {
        require_once $root . '/tests/Support/NativeQualificationDatabase.php';
        $connection = Tests\Support\NativeQualificationDatabase::workerConnection($state['native']);
    } else {
        $connection = new Sqlite(['driver' => 'pdo_sqlite', 'dsn' => 'sqlite:' . $state['path']]);
        $connection->pdo->exec('PRAGMA busy_timeout = 10000');
    }
    $connectMs = (hrtime(true) - $connectStarted) / 1e6;
    if ($profile) {
        require_once $root . '/tests/Support/QueryStatistics.php';
        \Tests\Support\QueryStatistics::install($connection->pdo);
    }
    $config = Collection::factory([]);
    $config->setConfigKey('event_history', $state['history']);
    $config->setConfigKey('app', ['crypto_key' => $state['cipher_key']]);
    EventStoreFixture::shareConfig($connection->queryBuilder(), $config);
    // Each simulated person is chosen by a bounded index into the private state, never by a raw identifier.
    $index = (string) ($_SERVER['HTTP_X_FICTIONAL_PERSON'] ?? '');
    $staff = $index === 'staff';
    if (!$staff && (preg_match('/^\d{1,6}$/D', $index) !== 1 || !isset($state['people'][(int) $index]))) {
        http_response_code(404);
        return;
    }
    $actor = $staff ? $state['staff'] : $state['people'][(int) $index]['owner'];
    $timing = [hrtime(true), hrtime(true)];
    // The real container and providers serve the request; only sign-in is replaced by the selected person.
    $app = Codefy\Framework\Helpers\get_fresh_bootstrap();
    $app->make(Application\Console\Kernel::class)->bootstrap();
    $app->configContainer->setConfigKey('app', ['crypto_key' => $state['cipher_key']]);
    $app->configContainer->setConfigKey('event_history', $state['history']);
    $app->configContainer->setConfigKey('transcript', [
        'issuer_name' => 'Fictional University', 'issuer_address' => 'Fictional campus',
    ]);
    $sql = new Infrastructure\Persistence\SqlRecords($connection->queryBuilder());
    $app->delegate(Qubus\Expressive\Connection::class, static fn() => $connection);
    $app->delegate(Qubus\Expressive\Database::class, static fn() => $connection->queryBuilder());
    $app->delegate(Infrastructure\Persistence\SqlRecords::class, static fn() => $sql);
    $debug = getenv('ETSIS_REFERENCE_DEBUG') === '1';
    $app->router->baseMiddleware = [
        // Pages render the token; a mutation is checked against the per-run token set below instead.
        ...($debug ? [] : ['sis.privacy']), 'sis.json', 'firewall',
        ...($_SERVER['REQUEST_METHOD'] === 'GET' ? ['csrf.token'] : []), 'csrf.protection', 'bind.request',
        'php.debugbar',
    ];
    $gate = new class ($sql, $actor) implements Gate {
        public function __construct(private Infrastructure\Persistence\SqlRecords $sql, private string $actor)
        {
        }
        public function can(string $permissionName, array $ruleParams = []): bool
        {
            return new Infrastructure\Persistence\Repository\SqlAccessRepository($this->sql)->allows(
                $this->actor,
                $permissionName
            );
        }
        public function current(): object|bool|null
        {
            return (object) ['user_id' => $this->actor];
        }
        public function guest(): bool
        {
            return false;
        }
        public function isLoggedIn(): bool
        {
            return true;
        }
    };
    $app->delegate(Gate::class, static fn() => $gate);
    // The reference term is dated around the build's fixed clock, so requests see the same registration window.
    $now = new DateTimeImmutable($state['now']);
    $app->delegate(Domain\Shared\Service\Clock::class, static fn() => new class ($now) implements
        Domain\Shared\Service\Clock
    {
        public function __construct(private DateTimeImmutable $now)
        {
        }
        public function now(): DateTimeImmutable
        {
            return $this->now;
        }
    });
    $app->delegate(
        Domain\Shared\Security\StudentAccess::class,
        static fn() => new Infrastructure\Security\GateStudentAccess($gate),
    );
    $request = new Qubus\Http\ServerRequest(
        $_SERVER,
        [],
        $state['base_url'] . $_SERVER['REQUEST_URI'],
        $_SERVER['REQUEST_METHOD'],
        'php://input',
        getallheaders(),
    )->withQueryParams($_GET)->withParsedBody($_POST)->withCookieParams($_COOKIE)
        // The per-run token stands in for the signed-in session's; CSRF protection still compares the header.
        ->withAttribute(
            Codefy\Framework\Http\Middleware\Csrf\CsrfTokenMiddleware::CSRF_SESSION_ATTRIBUTE,
            $state['csrf'],
        );
    $timing[] = hrtime(true);
    $response = $app->router->match($request);
    $timing[] = hrtime(true);
    if ($profile) {
        // Statement shapes only (parameterized SQL, no values) for a private local diagnosis.
        file_put_contents($directory . '/profile.jsonl', json_encode([
            'route' => preg_replace('/[0-9A-HJKMNP-TV-Z]{26}/', '{id}', $path), 'connect_ms' => round($connectMs),
            'queries' => \Tests\Support\QueryStatistics::$count,
            'query_ms' => round(\Tests\Support\QueryStatistics::seconds() * 1000),
            'total_ms' => round(($timing[3] - $timing[0]) / 1e6 + $connectMs),
            'top' => \Tests\Support\QueryStatistics::top(4),
        ]) . "\n", FILE_APPEND | LOCK_EX);
    }
    if ($debug) {
        $response = $response->withHeader('X-Reference-Timing', implode(',', array_map(
            static fn(int $i): string => (string) round(($timing[$i + 1] - $timing[$i]) / 1e6),
            [0, 1, 2],
        )));
    }
    http_response_code($response->getStatusCode());
    foreach ($response->getHeaders() as $name => $values) {
        foreach ($values as $value) {
            header($name . ': ' . $value, false);
        }
    }
    echo $response->getBody();
} catch (Throwable $error) {
    // Never dump keys, requests or fictional student payloads; a local debug run may name the failing class.
    http_response_code(500);
    header('Content-Type: application/json');
    echo getenv('ETSIS_REFERENCE_DEBUG') === '1'
    ? json_encode(['error' => get_class($error), 'at' => basename($error->getFile()) . ':' . $error->getLine(),
            'code' => $error instanceof PDOException ? (string) $error->getCode() : null,
            'relation' => preg_match('/relation "([a-z0-9_]+)"/', $error->getMessage(), $m) === 1 ? $m[1] : null])
    : '{"error":"The reference load fixture failed."}';
}
