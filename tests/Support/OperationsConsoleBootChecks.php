<?php

declare(strict_types=1);

$app->delegate(
    \Domain\Shared\Operations\ConsolePolicy::class,
    static fn() => new \Domain\Shared\Operations\ConsolePolicy(true)
);
$app->delegate(
    \Domain\Shared\Operations\ConsoleLauncher::class,
    static fn() => new class ($kernel) implements \Domain\Shared\Operations\ConsoleLauncher {
        public function __construct(private object $kernel)
        {
        }
        public function ready(): bool
        {
            return true;
        }
        public function launch(\Domain\Shared\ValueObject\EntityId $operation): void
        {
            $command = $this->kernel->all()['sis:operations:run'];
            if (!($command instanceof \Codefy\Framework\Console\ConsoleCommand)) {
                throw new RuntimeException('Operations must use ConsoleCommand.');
            }
            $test = new \Symfony\Component\Console\Tester\CommandTester($command);
            if (
                $test->execute(['--operation' => $operation->value, '--apply' => true]) !== 0
                || trim($test->getDisplay()) !== ''
            ) {
                throw new RuntimeException('The private operation command failed or emitted output.');
            }
        }
    }
);
$consoleGet = static fn(string $path) => $app->router->match($get->withUri(
    new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $path)
));
$consoleDecode = static function ($response): array {
    if (
        $response->getStatusCode() !== 200
        || !str_contains($response->getHeaderLine('Cache-Control'), 'no-store')
        || $response->hasHeader('phpdebugbar-id')
    ) {
        throw new RuntimeException('The operations console lost authorization, bindings or privacy.');
    }
    return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
};
$consoleBase = '/sis/operations-console/';
$consoleDecode($consoleGet($consoleBase));
$original = \EventStoreFixture::historyDigest($sis->sql);
$logPath = tempnam(sys_get_temp_dir(), 'etsis-web-log-probe-');
if ($logPath === false) {
    throw new RuntimeException('Could not create the fictional web probe log.');
}
$previousLog = ini_set('error_log', $logPath);
$sis->connection->pdo->exec('PRAGMA query_only = ON');
try {
    $beforeProbe = $consoleDecode($consoleGet($consoleBase));
    $probe = $consoleDecode($teachingPost($consoleBase . 'php-log/', ['unused' => 'fictional-private-body']));
    if (
        $probe['status'] !== 'submitted' || $probe['delivery_confirmed'] !== false ||
        $probe['records_changed'] !== false || !preg_match('/^[0-9a-f]{32}$/D', $probe['reference']) ||
        $beforeProbe !== $consoleDecode($consoleGet($consoleBase)) ||
        \EventStoreFixture::historyDigest($sis->sql) !== $original
    ) {
        throw new RuntimeException('The web log probe changed records or claimed delivery.');
    }
    $log = (string) file_get_contents($logPath);
    if (
        substr_count($log, 'etsis.php_log_probe') !== 1 ||
        !str_contains($log, 'etsis.php_log_probe reference=' . $probe['reference'] . ' runtime=web') ||
        str_contains($log, 'fictional-private-body') || str_contains($log, $sis->access->actor->value) ||
        str_contains(json_encode($probe), $logPath)
    ) {
        throw new RuntimeException('The web probe logged private data or skipped its runtime destination.');
    }
} finally {
    $sis->connection->pdo->exec('PRAGMA query_only = OFF');
    if (is_string($previousLog)) {
        ini_set('error_log', $previousLog);
    }
    unlink($logPath);
}
foreach (['maintenance_down', 'maintenance_up', 'history_verify', 'documents_verify'] as $action) {
    $review = $consoleDecode($teachingPost($consoleBase . 'review/', [
        'action' => $action, 'reason' => 'Fictional HTTP operation.', 'retry_after' => 300,
    ]));
    $saved = $consoleDecode($teachingPost($consoleBase . 'execute/', ['review_token' => $review['review_token']]));
    if ($saved['status'] !== 'completed' || isset($saved['result']['next_cursor'])) {
        throw new RuntimeException('The real configured operation did not produce a minimized receipt.');
    }
    if (
        $consoleDecode($consoleGet($consoleBase . $saved['id'] . '/')) !== $saved
        || $consoleDecode($teachingPost(
            $consoleBase . 'execute/',
            ['review_token' => $review['review_token']]
        )) !== $saved
    ) {
        throw new RuntimeException('Original operation retry or private receipt read changed the outcome.');
    }
}
if (\EventStoreFixture::historyDigest($sis->sql) !== $original) {
    throw new RuntimeException('Operational checks changed protected facts.');
}
$command = new \Symfony\Component\Console\Tester\CommandTester($kernel->all()['sis:operations:run']);
if ($command->execute([]) !== 0 || $command->execute(['--apply' => true, '--operation' => 'invalid']) !== 1) {
    throw new RuntimeException('The internal operation command did not enforce explicit work and a valid ID.');
}
$role = $sis->sql->one('sis_access_roles', ['name' => 'super', 'is_system' => 1]);
new \Infrastructure\Persistence\Repository\SqlAccessRepository($sis->sql)->assign(
    \Domain\Access\Enum\GrantKind::UserRole,
    $sis->access->actor,
    new \Domain\Shared\ValueObject\EntityId($role['id']),
    false,
);
if (
    $consoleGet($consoleBase)->getStatusCode() !== 403
    || $teachingPost($consoleBase . 'php-log/', [])->getStatusCode() !== 403
    || $teachingPost($consoleBase . 'review/', ['action' => 'maintenance_down',
        'reason' => 'Fictional revoked request.', 'retry_after' => 300])->getStatusCode() !== 403
) {
    throw new RuntimeException('Current SQL super-role revocation did not close the console.');
}
