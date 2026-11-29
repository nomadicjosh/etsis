<?php

declare(strict_types=1);

$feeRoute = $decodeGateway($teachingPost('/sis/payment-setup/review/route/', [
    'purpose' => 'transcript', 'currency' => 'USD', 'version' => 0, 'connection_id' => $accepted['id'],
    'alternate_connection_id' => $bankConnection['id'], 'reason' => 'Offer fictional fee bank and card choices.',
]));
$decodeGateway($teachingPost('/sis/payment-setup/confirm/', [
    'review_id' => $feeRoute['review_id'], 'review_token' => $feeRoute['review_token'],
]));
$sis->fees()->savePolicy('transcript', 0, 2500, 'USD', true);
$studentAccount = $sis->sql->one('sis_student_accounts', ['id' => $paymentAccount->value]);
$bankFee = $decodeGateway($teachingPost('/portal/api/service-fees/prepare/', [
    'purpose' => 'transcript', 'student_id' => $studentAccount['student_id'],
]));
$feeBase = '/portal/api/service-fees/' . $bankFee['fee_id'] . '/';
$feeStatus = $decodeGateway($gatewayGet($feeBase));
if (
    $feeStatus['methods'] !== ['card', 'ach']
    || $teachingPost($feeBase . 'checkout/', [])->getStatusCode() !== 422
) {
    throw new RuntimeException('The actual fee route silently chose a payment method.');
}
$missingFeeCsrf = $app->router->match($post->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid' . $feeBase . 'checkout/'
))->withParsedBody(['collection' => 'ach']));
if ($missingFeeCsrf->getStatusCode() !== 403) {
    throw new RuntimeException('Bank fee checkout lost CSRF protection.');
}
$decodeGateway($teachingPost($feeBase . 'checkout/', ['collection' => 'ach']));
$feePayment = $gatewayFixture->campus->payments->activeFee(
    new \Domain\Shared\ValueObject\EntityId($bankFee['fee_id']),
    $sis->clock->now()->getTimestamp()
);
$gatewayFixture->client->states[$feePayment['id']] = ['state' => 'processing',
    'session' => $feePayment['session_id'], 'intent' => 'pi_test_' . $feePayment['id'],
    'authorized_minor' => 2500, 'currency' => 'USD', 'received_minor' => 0];
$process->execute(['--apply' => true, '--limit' => '3']);
$feeStatus = $decodeGateway($gatewayGet($feeBase));
if (
    $feeStatus['cleared'] || $feeStatus['pending']['can_resume'] || $feeStatus['pending']['state'] !== 'processing'
    || str_contains(json_encode($feeStatus, JSON_THROW_ON_ERROR), 'pi_test_')
    || $teachingPost($feeBase . 'checkout/', ['collection' => 'ach'])->getStatusCode() !== 422
) {
    throw new RuntimeException('The actual fee status admitted a duplicate or exposed private bank evidence.');
}
$gatewayFixture->client->states[$feePayment['id']]['state'] = 'paid';
$gatewayFixture->client->states[$feePayment['id']]['received_minor'] = 2500;
$gatewayFixture->campus->payments->wake(
    new \Domain\Shared\ValueObject\EntityId($feePayment['id']),
    $sis->clock->now()->getTimestamp()
);
$process->execute(['--apply' => true, '--limit' => '1']);
if (!$decodeGateway($gatewayGet($feeBase))['cleared']) {
    throw new RuntimeException('Authenticated bank receipt did not clear its fee through actual providers.');
}
