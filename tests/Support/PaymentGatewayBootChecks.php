<?php

declare(strict_types=1);

$decodeGateway = static function (\Psr\Http\Message\ResponseInterface $response): array {
    if (
        $response->getStatusCode() !== 200 || !str_contains($response->getHeaderLine('Cache-Control'), 'no-store')
        || $response->hasHeader('phpdebugbar-id')
    ) {
        throw new RuntimeException('Payment setup did not return a private successful response.');
    }
    $text = (string) $response->getBody();
    if (str_contains($text, 'sk_test_') || str_contains($text, 'whsec_')) {
        throw new RuntimeException('Payment setup exposed a fictional credential.');
    }
    return json_decode($text, true, flags: JSON_THROW_ON_ERROR);
};
$gatewayGet = static function (string $path) use ($app, $get): \Psr\Http\Message\ResponseInterface {
    $uri = new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $path);
    parse_str($uri->getQuery(), $query);
    return $app->router->match($get->withUri($uri)->withQueryParams($query));
};
$directory = $decodeGateway($gatewayGet('/sis/payment-setup/directory/connections/'));
if ($directory['items'] !== []) {
    throw new RuntimeException('Payment fixture unexpectedly contains connections.');
}
$decodeGateway($gatewayGet('/sis/payment-setup/assets/?currency=USD'));
$decodeGateway($gatewayGet('/sis/payment-setup/routing/?purpose=account&currency=USD'));
$review = $decodeGateway($teachingPost('/sis/payment-setup/review/connection/', $gatewayFixture->input + [
    'reason' => 'Approve fictional HTTP payment connection.',
]));
$source = ['review_id' => $review['review_id'], 'review_token' => $review['review_token']];
$accepted = $decodeGateway($teachingPost('/sis/payment-setup/confirm/', $source));
if ($decodeGateway($teachingPost('/sis/payment-setup/confirm/', $source)) !== $accepted) {
    throw new RuntimeException('HTTP payment setup did not retain its original receipt.');
}
$decodeGateway($gatewayGet('/sis/payment-setup/connections/' . $accepted['id'] . '/'));
$missingCsrf = $app->router->match($post->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid/sis/payment-setup/confirm/'
))->withParsedBody($source));
if ($missingCsrf->getStatusCode() !== 403) {
    throw new RuntimeException('Payment setup omitted CSRF protection.');
}
$abandoned = $decodeGateway($teachingPost('/sis/payment-setup/review/connection/', array_replace(
    $gatewayFixture->input,
    ['id' => $accepted['id'], 'version' => 1, 'secret' => '', 'webhook' => '',
        'reason' => 'Review fictional abandoned credential proposal.']
)));
$command = new \Symfony\Component\Console\Tester\CommandTester(
    new \Application\Console\Commands\PrunePaymentReviewsCommand($app)
);
$proposal = new \Domain\Shared\ValueObject\EntityId($abandoned['review_id']);
if (
    $command->execute([]) !== 0 || $command->execute(['--apply' => true, '--limit' => '0']) !== 2
    || $gatewayFixture->configuration->records->review($proposal)['sealed_data'] === null
) {
    throw new RuntimeException('Payment review cleanup changed data without a valid explicit action.');
}
$sis->clock->time = $sis->clock->time->modify('+20 minutes');
if (
    $command->execute(['--apply' => true, '--limit' => '1']) !== 0
    || $gatewayFixture->configuration->records->review($proposal)['sealed_data'] !== null
    || str_contains($command->getDisplay(), 'sk_test_') || str_contains($command->getDisplay(), 'whsec_')
) {
    throw new RuntimeException('Payment review cleanup did not retain its private bounded console contract.');
}
if (
    !\Application\Console\MaintenanceCommandPolicy::permits(new \Symfony\Component\Console\Input\StringInput(
        'sis:payments:prune-reviews --apply --limit=1'
    ))
) {
    throw new RuntimeException('Disposable payment proposal cleanup was blocked during maintenance.');
}
$routeReview = $decodeGateway($teachingPost('/sis/payment-setup/review/route/', [
    'purpose' => 'account', 'currency' => 'USD', 'version' => 0, 'connection_id' => $accepted['id'],
    'reason' => 'Approve fictional account payment routing.',
]));
$decodeGateway($teachingPost('/sis/payment-setup/confirm/', [
    'review_id' => $routeReview['review_id'], 'review_token' => $routeReview['review_token'],
]));
[$paymentAccount, $paymentCheckout] = $gatewayFixture->charged();
$paymentId = \Domain\Shared\ValueObject\EntityId::generate();
$paymentCheckout->checkout($paymentId, $paymentAccount);
$activityPath = '/sis/payment-activity/account/' . $paymentAccount->value . '/';
$decodeGateway($gatewayGet($activityPath));
$decodeGateway($gatewayGet('/portal/api/payment-activity/account/' . $paymentAccount->value . '/'));
$decodeGateway($teachingPost('/portal/api/payment-activity/' . $paymentId->value . '/retry/', []));
$process = new \Symfony\Component\Console\Tester\CommandTester(
    new \Application\Console\Commands\ProcessPaymentsCommand($app)
);
if (
    $process->execute([]) !== 0 || $process->execute(['--apply' => true, '--limit' => '4']) !== 2
    || $gatewayFixture->campus->payments->find($paymentId)['status'] !== 'pending'
) {
    throw new RuntimeException('Payment processing ran without an explicit bounded action.');
}
$paymentHead = $sis->sql->one('sis_history_streams', [
    'stream_type' => 'student_account', 'aggregate_id' => $paymentAccount->value,
]);
$sis->sql->update('sis_history_streams', [
    'sealed_anchor' => 'fictional-private-payment-anchor',
], ['id' => $paymentHead['id']]);
$protectedBytes = EventStoreFixture::historyDigest($sis->sql);
$gatewayCalls = $gatewayFixture->client->calls;
$probeLog = tempnam(sys_get_temp_dir(), 'etsis-payment-diagnostic-');
if ($probeLog === false) {
    throw new RuntimeException('Could not create an isolated payment diagnostic log.');
}
$previousLog = ini_set('error_log', $probeLog);
try {
    $code = $process->execute(['--apply' => true, '--limit' => '1']);
    $text = $process->getDisplay();
    $log = (string) file_get_contents($probeLog);
    if (
        $code !== 1 || !str_contains($text, 'completed 0; waiting 1') ||
        !preg_match('/Support reference: ([0-9a-f]{32})/', $text, $matches) ||
        !str_contains($log, 'etsis.payment_history_failure incident=' . $matches[1]
            . ' failure_kind=journal_integrity') ||
        $gatewayFixture->campus->payments->find($paymentId)['status'] !== 'pending' ||
        $protectedBytes !== EventStoreFixture::historyDigest($sis->sql) ||
        $gatewayCalls !== $gatewayFixture->client->calls
    ) {
        throw new RuntimeException('A protected payment failure was not safely deferred and reported.');
    }
    $privateValues = [
        $paymentId->value, $paymentAccount->value, $paymentHead['id'], 'fictional-private-payment-anchor',
        'sk_test_', 'whsec_',
    ];
    foreach ($privateValues as $private) {
        if (str_contains($text . $log, $private)) {
            throw new RuntimeException('The payment diagnostic exposed a private value.');
        }
    }
} finally {
    if (is_string($previousLog)) {
        ini_set('error_log', $previousLog);
    }
    unlink($probeLog);
    $sis->sql->update('sis_history_streams', [
        'sealed_anchor' => $paymentHead['sealed_anchor'],
    ], ['id' => $paymentHead['id']]);
}
$sis->clock->time = $sis->clock->time->modify('+61 seconds');
if (
    $process->execute(['--apply' => true, '--limit' => '1']) !== 0
    || $gatewayFixture->campus->payments->find($paymentId)['status'] !== 'paid'
    || count(array_filter($gatewayFixture->client->calls, static fn(array $call): bool => $call[0] === 'capture')) !== 1
) {
    throw new RuntimeException('The actual payment worker did not finish its fictional authorization.');
}
$bankReview = $decodeGateway($teachingPost('/sis/payment-setup/review/connection/', array_replace(
    $gatewayFixture->input,
    ['collection' => 'ach', 'name' => 'Fictional HTTP bank connection',
        'reason' => 'Approve fictional bank-payment connection.']
)));
if (($bankReview['preview']['collection'] ?? null) !== 'ach') {
    throw new RuntimeException('HTTP bank setup lost its exact collection method.');
}
$bankConnection = $decodeGateway($teachingPost('/sis/payment-setup/confirm/', [
    'review_id' => $bankReview['review_id'], 'review_token' => $bankReview['review_token'],
]));
$bankRoute = $decodeGateway($teachingPost('/sis/payment-setup/review/route/', [
    'purpose' => 'account', 'currency' => 'USD', 'version' => 1, 'connection_id' => $bankConnection['id'],
    'reason' => 'Approve fictional bank account-payment route.',
]));
$decodeGateway($teachingPost('/sis/payment-setup/confirm/', [
    'review_id' => $bankRoute['review_id'], 'review_token' => $bankRoute['review_token'],
]));
$root = $sis->accounts->get(new \Domain\Finance\ValueObject\AccountId($paymentAccount->value));
$root->post(
    \Domain\Shared\ValueObject\EntityId::generate(),
    \Domain\Finance\Enum\EntryType::Charge,
    new \Domain\Finance\ValueObject\Money(1000, 'USD'),
    $sis->access->actor
);
$sis->saveAccount($root);
$bankPayment = \Domain\Shared\ValueObject\EntityId::generate();
$paymentCheckout->checkout($bankPayment, $paymentAccount);
$bankRecord = $gatewayFixture->campus->payments->find($bankPayment);
$gatewayFixture->client->states[$bankPayment->value] = ['state' => 'processing',
    'session' => $bankRecord['session_id'], 'intent' => 'pi_test_' . $bankPayment->value,
    'authorized_minor' => 1000, 'currency' => 'USD', 'received_minor' => 0];
$process->execute(['--apply' => true, '--limit' => '1']);
$bankActivity = $decodeGateway($gatewayGet('/portal/api/payment-activity/account/' . $paymentAccount->value . '/'));
$bankStatus = $decodeGateway($gatewayGet('/portal/api/payments/status/?account_id=' . $paymentAccount->value));
if ($bankStatus['available_minor'] !== 0 || $bankStatus['pending']['can_resume'] !== false) {
    throw new RuntimeException('The actual owner status route exposed a submitted bank debit as another checkout.');
}
if (
    !array_any($bankActivity['items'], static fn(array $r): bool => $r['collection'] === 'ach'
    && $r['state'] === 'processing') || str_contains(json_encode($bankActivity, JSON_THROW_ON_ERROR), 'pi_test_')
) {
    throw new RuntimeException('The actual provider bank worker lost its private delayed-payment boundary.');
}
$gatewayFixture->client->states[$bankPayment->value]['state'] = 'paid';
$gatewayFixture->client->states[$bankPayment->value]['received_minor'] = 1000;
$gatewayFixture->campus->payments->wake($bankPayment, $sis->clock->now()->getTimestamp());
$process->execute(['--apply' => true, '--limit' => '1']);
if ($gatewayFixture->campus->payments->find($bankPayment)['status'] !== 'paid') {
    throw new RuntimeException('The actual provider bank worker did not post confirmed funds.');
}
$dualRoute = $decodeGateway($teachingPost('/sis/payment-setup/review/route/', [
    'purpose' => 'account', 'currency' => 'USD', 'version' => 2, 'connection_id' => $accepted['id'],
    'alternate_connection_id' => $bankConnection['id'],
    'reason' => 'Offer fictional card and bank methods together.',
]));
if (($dualRoute['preview']['selected_alternate']['collection'] ?? null) !== 'ach') {
    throw new RuntimeException('HTTP route review omitted the additional payment method.');
}
$decodeGateway($teachingPost('/sis/payment-setup/confirm/', [
    'review_id' => $dualRoute['review_id'], 'review_token' => $dualRoute['review_token'],
]));
$root = $sis->accounts->get(new \Domain\Finance\ValueObject\AccountId($paymentAccount->value));
$root->post(
    \Domain\Shared\ValueObject\EntityId::generate(),
    \Domain\Finance\Enum\EntryType::Charge,
    new \Domain\Finance\ValueObject\Money(1000, 'USD'),
    $sis->access->actor
);
$sis->saveAccount($root);
$methods = $decodeGateway($gatewayGet('/portal/api/payments/status/?account_id=' . $paymentAccount->value));
if ($methods['methods'] !== ['card', 'ach'] || isset($methods['selected_connection'])) {
    throw new RuntimeException('The owner method list exposed connection details or omitted a method.');
}
$choice = ['payment_id' => \Domain\Shared\ValueObject\EntityId::generate()->value,
    'account_id' => $paymentAccount->value, 'amount_minor' => 1000];
if ($teachingPost('/portal/api/payments/checkout/', $choice)->getStatusCode() !== 422) {
    throw new RuntimeException('The actual owner checkout silently chose a method.');
}
$decodeGateway($teachingPost('/portal/api/payments/checkout/', $choice + ['collection' => 'card']));
$choiceRow = $gatewayFixture->campus->payments->find(new \Domain\Shared\ValueObject\EntityId($choice['payment_id']));
if ($gatewayFixture->configuration->binding($choiceRow)['connection']['id'] !== $accepted['id']) {
    throw new RuntimeException('The actual owner checkout lost its selected connection.');
}
require __DIR__ . '/BankServiceFeesBootChecks.php';
$ownerBefore = $sis->access->actor;
$sis->access->actor = $sis->user();
$sis->student();
if (
    $gatewayGet('/portal/api/payment-activity/account/' . $paymentAccount->value . '/')->getStatusCode() !== 403
    || $gatewayGet('/portal/api/payments/status/?account_id=' . $paymentAccount->value)->getStatusCode() !== 403
    || $gatewayGet($feeBase)->getStatusCode() !== 403
) {
    throw new RuntimeException('A staff duty bypassed portal payment ownership.');
}
$sis->access->actor = $ownerBefore;
if (
    \Application\Console\MaintenanceCommandPolicy::permits(new \Symfony\Component\Console\Input\StringInput(
        'sis:payments:process --apply --limit=1'
    ))
) {
    throw new RuntimeException('New payment work bypassed maintenance admission.');
}
$permission = $sis->sql->one('sis_access_permissions', ['name' => \Domain\Payments\Service\GatewaySetup::MANAGE]);
$gatewayFixture->roles->assign(
    \Domain\Access\Enum\GrantKind::UserPermission,
    $sis->access->actor,
    new \Domain\Shared\ValueObject\EntityId($permission['id']),
    false
);
if (
    $gatewayGet('/sis/payment-setup/directory/connections/')->getStatusCode() !== 403
    || $teachingPost('/sis/payment-setup/confirm/', $source)->getStatusCode() !== 403
) {
    throw new RuntimeException('Payment setup accepted a missing current duty.');
}
if (count(array_filter($gatewayFixture->client->calls, static fn(array $c): bool => $c[0] === 'probe')) !== 2) {
    throw new RuntimeException('Payment HTTP fixture made unexpected provider calls.');
}
