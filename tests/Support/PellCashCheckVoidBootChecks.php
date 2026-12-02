<?php

declare(strict_types=1);

$f = $checkVoidFixture;
$p = $f->recovery->f->posting;
$base = '/sis/pell-cash/check-voids/';
$query = '?' . http_build_query(['student_id' => $p->student->value, 'year' => 2026,
    'payment_id' => $f->recovery->payment->value]);
$read = static function (string $path) use ($app, $get) {
    $uri = new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $path);
    parse_str($uri->getQuery(), $query);
    return $app->router->match($get->withUri($uri)->withQueryParams($query));
};
$decode = static function ($response): array {
    if (
        $response->getStatusCode() !== 200 ||
        !str_contains($response->getHeaderLine('Cache-Control'), 'private, no-store') ||
        $response->hasHeader('phpdebugbar-id')
    ) {
        throw new RuntimeException('Check-cancellation route bindings/privacy failed: ' . $response->getStatusCode());
    }
    return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
};
$context = $decode($read($base . 'context/' . $query));
if (
    $context['version'] !== 1 || $context['account_version'] !== 4 ||
    $context['original_minor'] !== 5000 || $context['pickup_due_on'] !== '2027-01-27' ||
    count($context['assets']['items']) !== 1 || $context['assets']['items'][0]['id'] !== $f->recovery->f->asset->value
) {
    throw new RuntimeException('Check cancellation lost the entire genuine check or its original cash asset.');
}
$input = $f->input() + ['student_id' => $p->student->value, 'year' => 2026,
    'payment_id' => $f->recovery->payment->value, 'version' => 1, 'account_version' => 4,
    'reason' => 'Fictional actual unclaimed check cancellation.'];
$uri = new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $base . 'review/');
if ($app->router->match($post->withUri($uri)->withParsedBody($input))->getStatusCode() !== 403) {
    throw new RuntimeException('Check cancellation lost browser CSRF protection.');
}
foreach (['cash', 'allocations', 'reinstated', 'qualifications', 'policy_due_on'] as $key) {
    $bad = $input;
    $bad[$key] = 'FICTIONAL.INVALID';
    if ($teachingPost($base . 'review/', $bad)->getStatusCode() !== 422) {
        throw new RuntimeException('Check cancellation accepted a malformed required field.');
    }
}
$bad = $input;
unset($bad['policy_due_on']);
if ($teachingPost($base . 'review/', $bad)->getStatusCode() !== 422) {
    throw new RuntimeException('Check cancellation inferred an omitted policy deadline.');
}
$review = $decode($teachingPost($base . 'review/', $input));
if (
    isset($review['proposal']['action']['cash_input']) ||
    $review['proposal']['action']['return_due_on'] !== '2027-01-27' ||
    $review['proposal']['action']['policy_due_on'] !== null
) {
    throw new RuntimeException('Check-cancellation preview lost its deadline or disclosed full private inventory.');
}
$confirm = $input + ['operation_id' => $review['operation_id'], 'review_token' => $review['review_token']];
$saved = $decode($teachingPost($base . 'confirm/', $confirm));
if ($saved['version'] !== 2 || $decode($teachingPost($base . 'confirm/', $confirm)) !== $saved) {
    throw new RuntimeException('Check cancellation lost its original accepted receipt.');
}
$program = $decode($read('/sis/pell-cash/program-returns/context/' . $query));
if ($program['available_minor'] !== 5000 || $program['return_due_on'] !== '2027-01-27') {
    throw new RuntimeException('Voided actual check funds did not connect to the genuine program-return workflow.');
}
$p->p->f->sap->sap->aid->asOwner();
$owner = $decode($read('/portal/api/pell-cash/' . $query));
if (
    $owner['items'][0]['voided_minor'] !== 5000 || $owner['items'][0]['restored_minor'] !== 0 ||
    $owner['items'][0]['status'] !== 'unclaimed_pending_return' || $owner['items'][0]['failed_on'] !== null ||
    $owner['items'][0]['unclaimed_on'] !== '2027-01-27' || isset($owner['items'][0]['history']) ||
    str_contains(json_encode($owner), 'FICTIONAL.')
) {
    throw new RuntimeException('Check cancellation lost its curated original/void/bank distinction for the owner.');
}
if (
    $read($base . 'context/' . $query)->getStatusCode() !== 403 ||
    $teachingPost($base . 'review/', $input)->getStatusCode() !== 403 ||
    $teachingPost($base . 'confirm/', $confirm)->getStatusCode() !== 403
) {
    throw new RuntimeException('Recipient acquired staff check-cancellation authority.');
}
$sis->access->actor = \Domain\Shared\ValueObject\EntityId::generate();
if ($read('/portal/api/pell-cash/' . $query)->getStatusCode() !== 403) {
    throw new RuntimeException('Check-cancellation owner isolation failed.');
}
