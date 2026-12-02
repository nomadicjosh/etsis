<?php

declare(strict_types=1);

$f = $returnBankFixture;
$p = $f->returns->bank->f->posting;
$base = '/sis/pell-cash/return-bank/';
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
        throw new RuntimeException('Bank action route bindings or privacy failed: ' . $response->getStatusCode());
    }
    return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
};
$version = 4;
foreach (['return_bank_failed', 'return_bank_recovered', 'return_bank_retry', 'return_bank_settled'] as $kind) {
    $input = $f->input($kind);
    if ($kind === 'return_bank_settled') {
        $input['attempt_id'] = $attempt;
        $input['on'] = '2027-01-09';
    }
    $financial = \Domain\Aid\ValueObject\PellReturnBankRules::financial($kind);
    $input += ['student_id' => $p->student->value, 'year' => 2026,
        'payment_id' => $f->returns->bank->payment->value, 'version' => $version,
        'account_version' => $financial ? 6 : null, 'award_version' => $financial ? 3 : null,
        'reason' => 'Fictional independently verified G5 bank action.'];
    $context = $decode($read($base . 'context/?' . http_build_query(array_diff_key(
        $input,
        array_flip(['qualifications', 'allocations'])
    ))));
    if (
        $context['version'] !== $version || $context['account_version'] !== $input['account_version'] ||
        $context['attempt_id'] !== $input['attempt_id']
    ) {
        throw new RuntimeException('Bank action lost actual attempt or explicit observation positions.');
    }
    $uri = new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $base . 'review/');
    if ($app->router->match($post->withUri($uri)->withParsedBody($input))->getStatusCode() !== 403) {
        throw new RuntimeException('Bank action lost CSRF protection.');
    }
    foreach (['attempt_id', 'account_version', 'award_version', 'qualifications'] as $key) {
        $bad = $input;
        unset($bad[$key]);
        if ($teachingPost($base . 'review/', $bad)->getStatusCode() !== 422) {
            throw new RuntimeException('Bank action inferred an omitted required nullable or qualification field.');
        }
    }
    if ($financial) {
        $bad = $input;
        $bad['allocations'][0]['counterpart'] = ['id' => $p->counterpart->value];
        if ($teachingPost($base . 'review/', $bad)->getStatusCode() !== 422) {
            throw new RuntimeException('Bank action accepted a browser-supplied liability snapshot.');
        }
    }
    $review = $decode($teachingPost($base . 'review/', $input));
    if ($kind === 'return_bank_retry') {
        $attempt = $review['proposal']['action']['attempt_id'];
    }
    $confirm = $input + ['operation_id' => $review['operation_id'], 'review_token' => $review['review_token']];
    $saved = $decode($teachingPost($base . 'confirm/', $confirm));
    if ($saved['version'] !== ++$version || $decode($teachingPost($base . 'confirm/', $confirm)) !== $saved) {
        throw new RuntimeException('Bank action lost its original exact receipt.');
    }
}
$p->p->f->sap->sap->aid->asOwner();
$query = '?' . http_build_query(['student_id' => $p->student->value, 'year' => 2026]);
$owner = $decode($read('/portal/api/pell-cash/' . $query));
if (
    $owner['net_pell_minor'] !== 15000 || $owner['program_reduced_minor'] !== 5000 ||
    $owner['items'][0]['program_returns'][0]['bank']['settled_minor'] !== 5000 ||
    str_contains(json_encode($owner), 'FICTIONAL.') || isset($owner['items'][0]['history']) ||
    isset($owner['items'][0]['program_returns'][0]['bank']['attempts'][0]['id'])
) {
    throw new RuntimeException('Bank action owner summary exposed evidence or changed the student reduction.');
}
if (
    $read($base . 'context/' . $query . '&' . http_build_query($input))->getStatusCode() !== 403 ||
    $teachingPost($base . 'review/', $input)->getStatusCode() !== 403 ||
    $teachingPost($base . 'confirm/', $confirm)->getStatusCode() !== 403
) {
    throw new RuntimeException('Owner acquired staff bank-action authority.');
}
$sis->access->actor = \Domain\Shared\ValueObject\EntityId::generate();
if ($read('/portal/api/pell-cash/' . $query)->getStatusCode() !== 403) {
    throw new RuntimeException('Bank action owner isolation failed.');
}
