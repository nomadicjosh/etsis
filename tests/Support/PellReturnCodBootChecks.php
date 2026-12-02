<?php

declare(strict_types=1);

$f = $returnCodFixture;
$p = $f->reports->posting;
$base = '/sis/pell-cash/return-cod/';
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
        throw new RuntimeException('COD return route bindings or privacy failed: ' . $response->getStatusCode());
    }
    return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
};
$subject = ['student_id' => $p->student->value, 'year' => 2026,
    'payment_id' => $f->returns->bank->payment->value, 'return_id' => $f->returnId->value];
$f->reports->exchange->f->grant('sis:person:ssn:read', false);
$context = $decode($read($base . 'context/?' . http_build_query($subject)));
if (
    count($context['choices']) !== 1 || $context['original_amount_minor'] !== 10000 ||
    $context['bank']['settled_minor'] !== 0 || $context['current'] !== null
) {
    throw new RuntimeException('COD return context lost its original reduction or invented bank settlement.');
}
$input = $subject + $f->input() + ['version' => $context['version'],
    'account_version' => $context['account_version'], 'award_version' => $context['award_version'],
    'reason' => 'Fictional actual COD return reconciliation.'];
$uri = new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $base . 'review/');
if ($app->router->match($post->withUri($uri)->withParsedBody($input))->getStatusCode() !== 403) {
    throw new RuntimeException('COD return reconciliation lost framework CSRF protection.');
}
foreach (['return_id', 'report_ids', 'account_version', 'award_version', 'qualifications'] as $key) {
    $bad = $input;
    unset($bad[$key]);
    if ($teachingPost($base . 'review/', $bad)->getStatusCode() !== 422) {
        throw new RuntimeException('COD return reconciliation inferred an omitted required input.');
    }
}
$bad = $input;
$bad['report_ids'] = [['id' => $f->accepted->value]];
if ($teachingPost($base . 'review/', $bad)->getStatusCode() !== 422) {
    throw new RuntimeException('COD return reconciliation accepted malformed nested report identifiers.');
}
$bad = $input;
unset($bad['qualifications']['net_qualified']);
if ($teachingPost($base . 'review/', $bad)->getStatusCode() !== 422) {
    throw new RuntimeException('COD return reconciliation inferred an omitted independent qualification.');
}
$review = $decode($teachingPost($base . 'review/', $input));
if (
    $review['proposal']['groups'][0]['amount_minor'] !== 10000 ||
    $review['proposal']['groups'][0]['return_minor'] !== 10000
) {
    throw new RuntimeException('COD return reconciliation lost genuine source-derived amounts.');
}
$safe = json_encode([$review, $context], JSON_THROW_ON_ERROR);
foreach (['financial_hash', 'source_hash', 'basis_hash', '000001234', '<CommonRecord'] as $private) {
    if (str_contains($safe, $private)) {
        throw new RuntimeException('COD return response exposed a protected source or identity.');
    }
}
$before = array_map($sis->sql->rows(...), ['sis_account_entries', 'sis_journals', 'sis_pell_awards']);
$confirmation = $input + ['operation_id' => $review['operation_id'], 'review_token' => $review['review_token']];
$saved = $decode($teachingPost($base . 'confirm/', $confirmation));
if (
    $saved !== $decode($teachingPost($base . 'confirm/', $confirmation)) ||
    $decode($read($base . 'context/?' . http_build_query($subject)))['current'] !== true ||
    $before !== array_map($sis->sql->rows(...), ['sis_account_entries', 'sis_journals', 'sis_pell_awards'])
) {
    throw new RuntimeException('COD return reconciliation lost its exact receipt or changed money and award facts.');
}
$cashQuery = '?' . http_build_query(['student_id' => $p->student->value, 'year' => 2026]);
$staff = $decode($read('/sis/pell-cash/' . $cashQuery));
$decision = array_find($staff['items'][0]['history'], static fn(array $h): bool => $h['kind'] === 'reconcile_cod');
if ($decision['reference'] !== $f->input()['reference']) {
    throw new RuntimeException('Authorized federal history lost the recorded private reference.');
}
$f->reports->exchange->f->grant('sis:aid:exchange:read', false);
$restricted = $decode($read('/sis/pell-cash/' . $cashQuery));
$decision = array_find($restricted['items'][0]['history'], static fn(array $h): bool => $h['kind'] === 'reconcile_cod');
if ($decision['reference'] !== null || $decision['reason'] !== null) {
    throw new RuntimeException('Cash authority alone exposed private federal reconciliation notes.');
}
$f->reports->exchange->f->grant('sis:aid:exchange:read', true);
$f->reports->exchange->f->grant('sis:aid:exchange:resolve', false);
if ($teachingPost($base . 'confirm/', $confirmation)->getStatusCode() !== 403) {
    throw new RuntimeException('COD return receipt ignored current independent resolution authority.');
}
$p->p->f->sap->sap->aid->asOwner();
$query = '?' . http_build_query(['student_id' => $p->student->value, 'year' => 2026]);
$owner = $decode($read('/portal/api/pell-cash/' . $query));
$return = $owner['items'][0]['program_returns'][0];
if (
    $owner['items'][0]['status'] !== 'program_returned_cod_reconciled' ||
    $return['cod_reconciliation_current'] !== true || $return['settled_on'] !== null ||
    str_contains(json_encode($owner), 'FICTIONAL.') || isset($owner['items'][0]['history']) ||
    isset($return['id']) || str_contains(json_encode($owner), $f->accepted->value)
) {
    throw new RuntimeException('Owner COD summary lost actual status or exposed private source facts.');
}
if (
    $read($base . 'context/?' . http_build_query($subject))->getStatusCode() !== 403 ||
    $teachingPost($base . 'review/', $input)->getStatusCode() !== 403
) {
    throw new RuntimeException('Owner acquired staff COD return reconciliation authority.');
}
