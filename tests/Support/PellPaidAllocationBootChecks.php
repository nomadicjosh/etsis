<?php

declare(strict_types=1);

$f = $paidRevisionFixture;
$p = $f->posting;
$base = '/sis/pell-awards/paid-allocation/';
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
        throw new RuntimeException('Paid allocation route binding or privacy failed: ' . $response->getStatusCode());
    }
    $body = (string) $response->getBody();
    foreach (['source_hash', 'basis_hash', 'allocation_fraction_numerator', 'financial_actions'] as $private) {
        if (str_contains($body, $private)) {
            throw new RuntimeException('Paid allocation exposed a protected source.');
        }
    }
    return json_decode($body, true, flags: JSON_THROW_ON_ERROR);
};
$query = '?' . http_build_query(['student_id' => $p->student->value, 'year' => 2026]);
$context = $decode($read($base . 'context/' . $query));
$input = ['student_id' => $p->student->value, 'year' => 2026, 'version' => $context['version'],
    'context_id' => $context['context_id'], 'source_token' => $context['source_token'],
    'revision_id' => $context['revision']['id'], 'effective_on' => '2027-01-06',
    'periods' => [['case_id' => $context['preview']['periods'][0]['case_id'], 'amount_minor' => 319750]],
    'external' => ['observed_on' => '2027-01-06', 'annual_scope' => 'other_schools_current_award_year',
        'lifetime_scope' => 'excluding_this_school_current_award_year', 'annual_used_units' => 0,
        'lifetime_used_units' => 0, 'annual_limit_percent' => 100, 'year_round_qualified' => false,
        'rounding' => 'cents', 'reference' => 'FICTIONAL.EXPLICIT.COMPLETE.EXTERNAL.OBSERVATION'],
    'reference' => 'FICTIONAL.ALLOCATION.EVIDENCE', 'reason' => 'Fictional actual revised allocation.',
    ...array_fill_keys(\Domain\Aid\ValueObject\PellPaidAllocationRules::FLAGS, true)];
$uri = new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $base . 'review/');
if ($app->router->match($post->withUri($uri)->withParsedBody($input))->getStatusCode() !== 403) {
    throw new RuntimeException('Paid allocation lost CSRF protection.');
}
foreach (['context_id', 'revision_id', 'external', 'periods', 'financial_disposition_qualified'] as $key) {
    $bad = $input;
    unset($bad[$key]);
    if ($teachingPost($base . 'review/', $bad)->getStatusCode() !== 422) {
        throw new RuntimeException('Paid allocation inferred an omitted required input.');
    }
}
$bad = $input;
unset($bad['external']['lifetime_scope']);
if ($teachingPost($base . 'review/', $bad)->getStatusCode() !== 422) {
    throw new RuntimeException('Paid allocation inferred an external observation scope.');
}
$review = $decode($teachingPost($base . 'review/', $input));
if (
    $review['proposal']['preview']['approved_minor'] !== 319750 ||
    $review['proposal']['preview']['excess_net_minor'] !== 30250
) {
    throw new RuntimeException('Paid allocation lost the actual approval or genuine local financial excess.');
}
$confirm = $input + ['operation_id' => $review['operation_id'], 'review_token' => $review['review_token']];
$saved = $decode($teachingPost($base . 'confirm/', $confirm));
if (
    $saved['version'] !== $context['version'] + 1 ||
    $decode($teachingPost($base . 'confirm/', $confirm)) !== $saved
) {
    throw new RuntimeException('Paid allocation lost the exact original receipt.');
}
$p->p->f->sap->sap->aid->asOwner();
$owner = $decode($read('/portal/api/pell-awards/' . $query));
if (
    $owner['summary']['status'] !== 'paid_allocation_pending' ||
    $owner['summary']['allocation_approved_minor'] !== 319750 || $owner['summary']['reserved_minor'] !== 0 ||
    str_contains(json_encode($owner), 'FICTIONAL.') || isset($owner['definition'])
) {
    throw new RuntimeException('Paid allocation owner summary exposed evidence or released funding.');
}
if (
    $read($base . 'context/' . $query)->getStatusCode() !== 403 ||
    $teachingPost($base . 'review/', $input)->getStatusCode() !== 403 ||
    $teachingPost($base . 'confirm/', $confirm)->getStatusCode() !== 403
) {
    throw new RuntimeException('Owner acquired staff paid-allocation authority.');
}
$sis->access->actor = \Domain\Shared\ValueObject\EntityId::generate();
if ($read('/portal/api/pell-awards/' . $query)->getStatusCode() !== 403) {
    throw new RuntimeException('Paid allocation owner isolation failed.');
}
