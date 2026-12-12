<?php

declare(strict_types=1);

$costDecode = static function ($response): array {
    if (
        $response->getStatusCode() !== 200 || !str_contains($response->getHeaderLine('Cache-Control'), 'no-store') ||
        $response->hasHeader('phpdebugbar-id')
    ) {
        throw new RuntimeException('Cost HTTP privacy or provider binding failed.');
    }
    return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
};
$costRead = static function (string $path) use ($app, $get) {
    $uri = new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $path);
    parse_str($uri->getQuery(), $query);
    return $app->router->match($get->withUri($uri)->withQueryParams($query));
};
$base = '/sis/attendance-budgets/';
$costDecode($costRead($base));
$costDecode($costRead($base . 'terms/'));
$input = $costFixture->assignment() + ['id' => null, 'version' => 0,
    'account_id' => $costFixture->aid->account->value, 'reason' => 'FICTIONAL.PRIVATE.HTTP.REASON'];
$input['costs'] = array_map(
    static fn(string $key, int $minor): array => ['component' => $key, 'minor' => $minor],
    array_keys($input['costs']),
    array_values($input['costs'])
);
$without = $get->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $base . 'review/'))
    ->withMethod('POST')->withParsedBody($input);
if ($app->router->match($without)->getStatusCode() !== 403) {
    throw new RuntimeException('Attendance budget mutations lost CSRF.');
}
$review = $costDecode($teachingPost($base . 'review/', $input));
$saved = $costDecode($teachingPost($base . 'confirm/', array_replace($input, [
    'id' => $review['proposal']['id'], 'operation_id' => $review['operation_id'],
        'review_token' => $review['review_token']])));
$costDecode($costRead($base . $saved['id'] . '/'));
$costFixture->aid->asOwner();
$owner = $costDecode($costRead('/portal/api/attendance-budgets/' . $saved['id'] . '/'));
if (str_contains(json_encode($owner, JSON_THROW_ON_ERROR), 'PRIVATE') || isset($owner['definition'])) {
    throw new RuntimeException('An owner cost estimate exposed staff facts.');
}
$costDecode($costRead('/portal/api/attendance-budgets/?account_id=' . $costFixture->aid->account->value));
$costFixture->aid->g->sis->access->actor = \Domain\Shared\ValueObject\EntityId::generate();
if ($costRead('/portal/api/attendance-budgets/' . $saved['id'] . '/')->getStatusCode() !== 403) {
    throw new RuntimeException('A different owner read a student cost budget.');
}
$costFixture->aid->asStaff();
$permission = $sis->sql->one('sis_access_permissions', ['name' => \Domain\Aid\Service\AttendanceBudgetService::READ]);
$costFixture->aid->g->roles->assign(
    \Domain\Access\Enum\GrantKind::UserPermission,
    $sis->access->actor,
    new \Domain\Shared\ValueObject\EntityId($permission['id']),
    false
);
if ($costRead($base)->getStatusCode() !== 403) {
    throw new RuntimeException('Cost reads ignored current SQL authority.');
}

$command = 'sis:projections:attendance-budget';
$console = $kernel->all()[$command]->getApplication();
$autoExit = $console->isAutoExitEnabled();
$console->setAutoExit(false);
$mode = \Application\Provider\MaintenanceServiceProvider::mode($app);
$key = ['id' => $saved['id']];
$original = $sis->sql->one('sis_attendance_budgets', $key);
$sis->sql->execute('DELETE FROM sis_attendance_budgets WHERE id = ?', [$saved['id']]);
$recover = static function (array $args, int $exit, string $status) use ($kernel, $command): void {
    $output = new \Symfony\Component\Console\Output\BufferedOutput();
    $input = new \Symfony\Component\Console\Input\ArrayInput($args + ['command' => $command, '--json' => true]);
    if (
        $kernel->handle($input, $output) !== $exit ||
        json_decode($output->fetch(), true, flags: JSON_THROW_ON_ERROR) !== ['status' => $status]
    ) {
        throw new RuntimeException('Attendance budget recovery returned an unexpected status.');
    }
};
try {
    $recover(['--preset' => $costFixture->preset->value], 0, 'ready');
    $recover(['--estimate' => $saved['id']], 3, 'needs_reconciliation');
    $recover(['--estimate' => $saved['id'], '--apply' => true], 1, 'maintenance_required');
    $mode->down();
    $recover(['--estimate' => $saved['id'], '--apply' => true], 0, 'applied');
    $recover(['--estimate' => $saved['id']], 0, 'ready');
} finally {
    $mode->up();
    $console->setAutoExit($autoExit);
}
if ($original !== $sis->sql->one('sis_attendance_budgets', $key)) {
    throw new RuntimeException('Attendance budget recovery changed the recorded estimate.');
}
