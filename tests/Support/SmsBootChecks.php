<?php

declare(strict_types=1);

// Actual providers and browser CSRF with an injected fictional gateway only.
$app->configContainer->setConfigKey('sis.mail_enabled', false);
$smsSchedulerServices = $app->make(\Codefy\Framework\Scheduler\Schedule::class);
$smsSchedule = new \Codefy\Framework\Scheduler\Schedule(
    $smsSchedulerServices->dispatcher,
    $smsSchedulerServices->timeZone,
    $smsSchedulerServices->mutex
);
new ReflectionMethod($kernel, 'schedule')->invoke($kernel, $smsSchedule);
$smsScheduled = array_filter($smsSchedule->allProcessors(), static fn ($processor): bool =>
    str_contains((string) $processor, 'sis:communications:send --apply --limit=10'));
if (count($smsScheduled) !== 1) {
    throw new RuntimeException('SMS campaigns depend on the separate email enable setting.');
}
$app->delegate(\Domain\Communications\Service\SmsGateway::class, static fn () => $smsFixture);
$app->delegate(\Domain\User\Service\EmailVerificationPolicy::class, static fn () => $smsFixture);
$read = static function (string $path) use ($app, $get): \Psr\Http\Message\ResponseInterface {
    return $app->router->match($get->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $path)));
};
$decode = static function ($response): array {
    if (
        $response->getStatusCode() !== 200 || !str_contains($response->getHeaderLine('Cache-Control'), 'no-store')
        || $response->hasHeader('phpdebugbar-id')
    ) {
        throw new RuntimeException('SMS provider route or private response failed.');
    }
    return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
};
$settings = $decode($read('/sis/communications/sms/settings/'));
if (str_contains(json_encode($settings), $smsFixture->input()['auth_token']) || !$settings['enabled']) {
    throw new RuntimeException('SMS settings exposed a token or lost their configured state.');
}
$personPath = '/sis/people/' . $smsFixture->person->value . '/notification-preferences/sms/';
if (
    $teachingPost($personPath, ['action' => 'start', 'version' => 0, 'phone' => '+15005550006', 'requested' => true])
    ->getStatusCode() !== 403 || $smsFixture->starts !== []
) {
    throw new RuntimeException('Staff sent a verification text for somebody else.');
}
$smsFixture->asOwner();
$portalPath = '/portal/api/notification-preferences/sms/';
$decode($read($portalPath));
$pending = $decode($teachingPost($portalPath, ['action' => 'start', 'version' => 0,
    'phone' => '+15005550006', 'requested' => true]));
$on = $decode($teachingPost($portalPath, ['action' => 'confirm', 'version' => $pending['version'],
    'code' => '123456', 'consent' => true]));
if (!$on['enabled'] || $on['phone_mask'] !== '•••• 0006' || count($smsFixture->starts) !== 1) {
    throw new RuntimeException('Owner verification and explicit consent failed through actual providers.');
}
$missingCsrf = $app->router->match($get->withMethod('POST')
    ->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $portalPath))
    ->withParsedBody(['action' => 'stop', 'version' => $on['version']]));
if ($missingCsrf->getStatusCode() !== 403 || !$decode($read($portalPath))['enabled']) {
    throw new RuntimeException('SMS browser mutation lost CSRF or changed consent on rejection.');
}
$smsFixture->asStaff();
$decode($read('/sis/communications/sms/composer/'));
$created = $teachingPost(
    '/sis/campaigns/',
    ['subject' => 'Fictional SMS', 'body' => 'Open your account.', 'channel' => 'sms']
);
if ($created->getStatusCode() !== 201) {
    throw new RuntimeException('The actual campaign provider did not receive SMS support.');
}
$message = json_decode((string) $created->getBody(), true, flags: JSON_THROW_ON_ERROR);
$review = $decode($teachingPost(
    '/sis/campaigns/' . $message['id'] . '/recipient-review/',
    ['version' => 0, 'recipients' => [['user_id' => $smsFixture->owner->value]]]
));
if (!isset($review['sms_review']) || !str_contains($review['delivery_text'], 'Reply STOP')) {
    throw new RuntimeException('The SMS recipient review lost its consent proof or complete wording.');
}
$decode($teachingPost(
    '/sis/campaigns/' . $message['id'] . '/queue/',
    ['version' => 0, 'recipients' => [['user_id' => $smsFixture->owner->value]], 'sms_review' => $review['sms_review']]
));
if ($smsFixture->sent !== []) {
    throw new RuntimeException('Browser queueing sent a real-time text.');
}
$app->router->baseMiddleware = ['sms.provider.channel', ...$app->router->baseMiddleware];
$fields = ['AccountSid' => $smsFixture->input()['account_sid'],
    'MessagingServiceSid' => $smsFixture->input()['messaging_service_sid'],
    'MessageSid' => 'SM' . str_repeat('1', 32), 'OptOutType' => 'STOP', 'From' => '+15005550006'];
$stream = new \Laminas\Diactoros\Stream('php://temp', 'w+');
$stream->write(http_build_query($fields, '', '&', PHP_QUERY_RFC3986));
$stream->rewind();
$provider = $get->withMethod('POST')->withUri(new \Laminas\Diactoros\Uri($smsFixture->settings()->callback('inbound')))
    ->withHeader('Content-Type', 'application/x-www-form-urlencoded')->withBody($stream)
    ->withHeader('X-Twilio-Signature', $smsFixture->signature('inbound', null, $fields));
$response = $app->router->match($provider);
if (
    $response->getStatusCode() !== 200 || !str_contains($response->getHeaderLine('Cache-Control'), 'no-store')
    || $smsFixture->preferences()->view($smsFixture->person)['enabled']
) {
    throw new RuntimeException('A signed provider opt-out did not bypass browser CSRF safely.');
}
$smsFixture->asOwner();
if ($read('/sis/communications/sms/settings/')->getStatusCode() !== 403) {
    throw new RuntimeException('An ordinary owner could inspect institutional SMS configuration.');
}
