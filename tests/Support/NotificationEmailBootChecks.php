<?php

declare(strict_types=1);

// Real private providers/CSRF and worker; fictional accounts, SQLite and injected mail only.
$email = $notificationFixture->email;
$app->delegate(\Domain\User\Repository\UserAggregateRepository::class, static fn () => $email->users);
$app->delegate(\Domain\Communications\Service\MailTransport::class, static fn () => $email);
$app->configContainer->setConfigKey('sis', array_replace(
    $app->configContainer->getConfigKey('sis', []),
    ['mail_enabled' => true],
));
$app->configContainer->setConfigKey('app', array_replace(
    $app->configContainer->getConfigKey('app', []),
    ['url' => 'https://campus.example.invalid'],
));
$portal = '/portal/api/notification-preferences/email/';
$workspace = '/sis/people/' . $email->person->value . '/notification-preferences/email/';
$read = static function (string $path) use ($app, $get): array {
    $response = $app->router->match($get->withUri(
        new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $path),
    ));
    if (
        $response->getStatusCode() !== 200 || !str_contains($response->getHeaderLine('Cache-Control'), 'no-store')
        || $response->hasHeader('phpdebugbar-id')
    ) {
        throw new RuntimeException('Notification email lost private transport or provider resolution.');
    }
    $data = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
    if (str_contains(json_encode($data), 'proof@example.invalid')) {
        throw new RuntimeException('Email settings exposed an address.');
    }
    return $data;
};
if (!$read($portal)['verified'] || $read($workspace)['enabled']) {
    throw new RuntimeException('Initial consent did not use genuine verification.');
}
$noCsrf = $app->router->match($post->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $portal))
    ->withParsedBody(['_workspace_json' => json_encode(['action' => 'save', 'version' => 0, 'enabled' => true])]));
if ($noCsrf->getStatusCode() !== 403 || $read($portal)['enabled']) {
    throw new RuntimeException('Notification email consent bypassed CSRF.');
}
if ($teachingPost($portal, ['action' => 'save', 'version' => 0, 'enabled' => true])->getStatusCode() !== 200) {
    throw new RuntimeException('Owner consent could not be saved.');
}
$notificationFixture->notice();
$command = new \Symfony\Component\Console\Tester\CommandTester(
    new \Application\Console\Commands\SendNotificationEmailsCommand($app),
);
foreach ([[], ['--apply' => true, '--limit' => '0'], ['--apply' => true, '--limit' => '6']] as $options) {
    if ($command->execute($options) !== (isset($options['--apply']) ? 2 : 0) || $email->sent !== []) {
        throw new RuntimeException('Notification email usage or invalid limits sent mail.');
    }
}
if ($command->execute(['--apply' => true, '--limit' => '1']) !== 0 || count($email->sent) !== 1) {
    throw new RuntimeException('Notification worker did not use the fictional transport.');
}
$notificationFixture->notice();
$email->uncertain = true;
$command->execute(['--apply' => true, '--limit' => '1']);
$job = $read($portal)['jobs'][0];
if ($job['state'] !== 'uncertain') {
    throw new RuntimeException('Uncertain email was not exposed for deliberate owner review.');
}
if (
    $teachingPost($portal, ['action' => 'retry', 'job' => $job['id'], 'version' => $job['version'],
    'acknowledge_duplicate' => true])->getStatusCode() !== 200
) {
    throw new RuntimeException('Reviewed email retry failed.');
}
if (
    $teachingPost($portal, ['action' => 'cancel', 'job' => $job['id'], 'version' => $job['version']])
    ->getStatusCode() !== 409
) {
    throw new RuntimeException('A stale cancellation changed current delivery.');
}
$staff = $sis->user();
$sis->access->actor = $staff;
$sis->access->staff = true;
if ($read($workspace)['jobs'] !== [] || $read($workspace)['own']) {
    throw new RuntimeException('Staff could inspect another account delivery queue.');
}
if ($teachingPost($workspace, ['action' => 'save', 'version' => 1, 'enabled' => true])->getStatusCode() !== 403) {
    throw new RuntimeException('Staff could opt another owner in.');
}
if ($teachingPost($workspace, ['action' => 'save', 'version' => 1, 'enabled' => false])->getStatusCode() !== 200) {
    throw new RuntimeException('Authorized staff could not disable notification emails.');
}
$sis->access->staff = false;
if (
    $app->router->match($get->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $workspace)))
    ->getStatusCode() !== 403
) {
    throw new RuntimeException('A foreign person could access email preferences.');
}
if (str_contains($command->getDisplay(), 'proof@example.invalid')) {
    throw new RuntimeException('Console output exposed a recipient.');
}
