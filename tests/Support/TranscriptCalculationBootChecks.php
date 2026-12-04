<?php

declare(strict_types=1);

$sis->access->staff = false;
$sis->access->grants = ['sis:transcript:manage', 'sis:transcript:policy', 'sis:student:read'];
$calculationRead = static fn(string $path) => $app->router->match($get->withUri(
    new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $path)
));
$decode = static fn($response): array => json_decode((string) $response->getBody(), true, 32, JSON_THROW_ON_ERROR);
$base = '/sis/transcript-calculations/';
$current = $calculationRead($base . 'editor/');
if ($current->getStatusCode() !== 200 || !str_contains($current->getHeaderLine('Cache-Control'), 'no-store')) {
    throw new RuntimeException('The calculation-policy editor did not use actual private providers.');
}
$profile = [
    'id' => $decode($calculationRead($base . 'profile-id/'))['id'], 'code' => 'FICT',
    'label' => 'Fictional HTTP calculation policy', 'active' => true, 'levels' => [],
    'repeat_credit' => 'highest_earned', 'repeat_gpa' => 'highest_grade',
    'transfer_gpa' => 'exclude', 'attempt_order' => 'academic_period',
];
$body = ['version' => 0, 'definition' => [$profile], 'reason' => 'Fictional actual-route policy approval.'];
$withoutCsrf = $get->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $base . 'review/'))
    ->withMethod('POST')->withParsedBody($body);
if ($app->router->match($withoutCsrf)->getStatusCode() !== 403 || $sis->sql->rows('sis_history_events') !== []) {
    throw new RuntimeException('A calculation publication lost browser CSRF protection.');
}
$reviewResponse = $teachingPost($base . 'review/', $body);
if ($reviewResponse->getStatusCode() !== 200) {
    throw new RuntimeException('The actual calculation-policy review route failed.');
}
$review = $decode($reviewResponse);
$confirm = $body + [
    'operation_id' => $review['operation_id'],
    'revision' => $review['revision'],
    'review_token' => $review['review_token'],
];
$response = $teachingPost($base . 'confirm/', $confirm);
if ($response->getStatusCode() !== 201 || !str_contains($response->getHeaderLine('Cache-Control'), 'no-store')) {
    throw new RuntimeException('The calculation publication was not privately accepted.');
}
$receipt = $decode($response);
$events = $sis->sql->rows('sis_history_events');
$sis->clock->time = $sis->clock->time->modify('+1 hour');
$retried = $teachingPost($base . 'confirm/', $confirm);
if (
    $retried->getStatusCode() !== 201 || $decode($retried) !== $receipt
    || $events !== $sis->sql->rows('sis_history_events')
) {
    throw new RuntimeException('The original policy-publication retry changed its protected facts.');
}
$sis->access->grants = ['sis:transcript:policy', 'sis:transcript:manage'];
if ($calculationRead($base . 'editor/')->getStatusCode() !== 403) {
    throw new RuntimeException('Policy setup bypassed the independent student-read duty.');
}
$sis->access->grants = ['sis:transcript:manage', 'sis:student:read'];
if (
    $calculationRead($base)->getStatusCode() !== 200
    || $calculationRead($base . 'editor/')->getStatusCode() !== 403
    || $teachingPost($base . 'review/', $body)->getStatusCode() !== 403
) {
    throw new RuntimeException('Ordinary transcript preparation gained policy-publication authority.');
}
