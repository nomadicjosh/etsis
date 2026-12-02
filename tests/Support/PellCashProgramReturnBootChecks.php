<?php

declare(strict_types=1);

$f = $programReturnFixture;
$p = $f->bank->f->posting;
$base = '/sis/pell-cash/program-returns/';
$query = '?' . http_build_query(['student_id' => $p->student->value, 'year' => 2026,
    'payment_id' => $f->bank->payment->value]);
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
        throw new RuntimeException('Program return route bindings or privacy failed: ' . $response->getStatusCode());
    }
    return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
};
$context = $decode($read($base . 'context/' . $query));
if (
    $context['version'] !== 3 || $context['award_version'] !== 3 || $context['account_version'] !== 5 ||
    $context['available_minor'] !== 5000 || $context['credit_choices'][0]['available_minor'] !== 20000 ||
    $context['original_allocations'][0]['created_on'] !== '2027-01-06'
) {
    throw new RuntimeException('Program return lost its actual restored cash or original Pell credit.');
}
$input = array_replace($f->input(), ['student_id' => $p->student->value, 'year' => 2026,
    'payment_id' => $f->bank->payment->value, 'version' => 3, 'account_version' => 5, 'award_version' => 3,
    'settled_on' => null, 'reason' => 'Fictional actual Pell G5 return.']);
$unsigned = new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $base . 'review/');
if ($app->router->match($post->withUri($unsigned)->withParsedBody($input))->getStatusCode() !== 403) {
    throw new RuntimeException('Program return lost browser CSRF protection.');
}
foreach (['cash', 'allocations', 'credit_allocations', 'qualifications', 'settled_on'] as $key) {
    $bad = $input;
    $bad[$key] = 'FICTIONAL.INVALID';
    if ($teachingPost($base . 'review/', $bad)->getStatusCode() !== 422) {
        throw new RuntimeException('Program return accepted a malformed required field.');
    }
}
$bad = $input;
unset($bad['settled_on']);
if ($teachingPost($base . 'review/', $bad)->getStatusCode() !== 422) {
    throw new RuntimeException('Program return inferred an omitted bank settlement date.');
}
$review = $decode($teachingPost($base . 'review/', $input));
if (isset($review['proposal']['action']['cash_input']) || $review['proposal']['action']['settled_on'] !== null) {
    throw new RuntimeException('Program return exposed its full inventory or invented bank settlement.');
}
$confirm = $input + ['operation_id' => $review['operation_id'], 'review_token' => $review['review_token']];
$saved = $decode($teachingPost($base . 'confirm/', $confirm));
if ($saved['version'] !== 4 || $decode($teachingPost($base . 'confirm/', $confirm)) !== $saved) {
    throw new RuntimeException('Program return lost its exact accepted receipt.');
}
$p->p->f->sap->sap->aid->asOwner();
$owner = $decode($read('/portal/api/pell-cash/' . $query));
if (
    $owner['version'] !== 3 || $owner['program_reduced_minor'] !== 5000 || $owner['net_pell_minor'] !== 15000 ||
    $owner['items'][0]['status'] !== 'program_returned_pending_cod' ||
    $owner['items'][0]['program_returns'][0]['settled_on'] !== null ||
    isset($owner['items'][0]['history']) || str_contains(json_encode($owner), 'FICTIONAL.')
) {
    throw new RuntimeException('Program return lost curated original-credit and actual-return owner facts.');
}
if (
    $read($base . 'context/' . $query)->getStatusCode() !== 403 ||
    $teachingPost($base . 'review/', $input)->getStatusCode() !== 403 ||
    $teachingPost($base . 'confirm/', $confirm)->getStatusCode() !== 403
) {
    throw new RuntimeException('Recipient acquired staff program-return authority.');
}
$sis->access->actor = \Domain\Shared\ValueObject\EntityId::generate();
if ($read('/portal/api/pell-cash/' . $query)->getStatusCode() !== 403) {
    throw new RuntimeException('Program-return owner isolation failed.');
}
