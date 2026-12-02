<?php

declare(strict_types=1);

$cash = $pellCashFixture;
$posting = $cash->posting;
$base = '/sis/pell-cash/';
$query = '?' . http_build_query(['student_id' => $posting->student->value, 'year' => 2026]);
$read = static function (string $path) use ($app, $get) {
    $uri = new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $path);
    parse_str($uri->getQuery(), $query);
    return $app->router->match($get->withUri($uri)->withQueryParams($query));
};
$decode = static function ($response): array {
    if (
        $response->getStatusCode() !== 200 ||
        !str_contains($response->getHeaderLine('Cache-Control'), 'no-store') ||
            $response->hasHeader('phpdebugbar-id')
    ) {
        throw new RuntimeException('Recipient cash route privacy or bindings failed: ' . $response->getStatusCode());
    }
    return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
};
$context = $decode($read($base . 'context/' . $query . '&source_id=' . $posting->p->caseId->value));
if (
    $context['version'] !== 2 || $context['account_version'] !== 3 ||
    $context['lots'][0]['outstanding_minor'] !== 10000 || $context['lots'][0]['due_on'] !== '2027-01-20' ||
    !in_array($cash->asset->value, array_column($context['assets']['items'], 'id'), true) ||
    $decode($read($base . 'assets/' . $query)) !== $context['assets']
) {
    throw new RuntimeException('Actual recipient payment lost its protected account or original cash basis.');
}
$input = $cash->input() + ['student_id' => $posting->student->value, 'year' => 2026, 'version' => 2,
    'account_version' => 3, 'reason' => 'Fictional actual institution payment to the student.'];
$unsignedUri = new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $base . 'review/');
$unsigned = $app->router->match($post->withUri($unsignedUri)
    ->withParsedBody($input));
if ($unsigned->getStatusCode() !== 403) {
    throw new RuntimeException('Actual recipient-payment writes lost browser CSRF protection.');
}
foreach (['cash', 'allocations', 'qualifications'] as $key) {
    $bad = $input;
    $bad[$key] = 'FICTIONAL.INVALID';
    if ($teachingPost($base . 'review/', $bad)->getStatusCode() !== 422) {
        throw new RuntimeException('Recipient cash accepted a malformed required object.');
    }
}
$review = $decode($teachingPost($base . 'review/', $input));
if (isset($review['proposal']['action']['cash_input'])) {
    throw new RuntimeException('Recipient cash preview exposed its complete private cash inventory.');
}
$confirm = $input + ['operation_id' => $review['operation_id'], 'review_token' => $review['review_token']];
$saved = $decode($teachingPost($base . 'confirm/', $confirm));
if ($saved !== $decode($teachingPost($base . 'confirm/', $confirm))) {
    throw new RuntimeException('Actual recipient payment lost its accepted operation receipt.');
}
$outcome = ['student_id' => $posting->student->value, 'year' => 2026, 'payment_id' => $saved['id'], 'version' => 1,
    'action' => ['kind' => 'received', 'on' => '2027-01-06', 'reference' => 'FICTIONAL.PRIVATE.RECEIPT',
        'qualified' => true],
    'reason' => 'Fictional actual delivery confirmed.'];
$review = $decode($teachingPost($base . 'outcome/review/', $outcome));
$outcome += ['operation_id' => $review['operation_id'], 'review_token' => $review['review_token']];
$received = $decode($teachingPost($base . 'outcome/confirm/', $outcome));
if (
    $received['version'] !== 2 || $decode($teachingPost($base . 'outcome/confirm/', $outcome)) !== $received ||
    $decode($teachingPost($base . 'confirm/', $confirm)) !== $saved
) {
    throw new RuntimeException('Later actual cash outcome replaced an original receipt.');
}
$view = $decode($read($base . $query));
if ($view['items'][0]['status'] !== 'received' || count($view['items'][0]['history']) !== 2) {
    throw new RuntimeException('Cash staff history lost an actual issuance or receipt.');
}
$failure = ['student_id' => $posting->student->value, 'year' => 2026, 'payment_id' => $saved['id'], 'version' => 2,
    'action' => ['kind' => 'failed', 'on' => '2027-01-06',
        'reference' => 'FICTIONAL.LATER.BANK.REJECTION', 'qualified' => true],
    'reason' => 'Fictional later bank rejection.'];
$review = $decode($teachingPost($base . 'outcome/review/', $failure));
$failure += ['operation_id' => $review['operation_id'], 'review_token' => $review['review_token']];
$decode($teachingPost($base . 'outcome/confirm/', $failure));
$restorationBase = $base . 'restorations/';
$context = $decode($read($restorationBase . 'context/' . $query . '&payment_id=' . $saved['id']));
if (
    $context['version'] !== 3 || $context['original_allocations'][0]['amount_minor'] !== 5000 ||
    $context['lots'][0]['outstanding_minor'] !== 5000
) {
    throw new RuntimeException('Actual restoration context lost its original payment/cash attribution.');
}
$bank = ['student_id' => $posting->student->value, 'year' => 2026, 'payment_id' => $saved['id'], 'version' => 3,
    'account_version' => 4, 'amount_minor' => 5000, 'on' => '2027-01-06', 'asset_id' => $cash->asset->value,
    'reference' => 'FICTIONAL.PRIVATE.BANK.RESTORATION', 'requirements_reference' => 'FICTIONAL.PRIVATE.SETTLED.BANK',
    'qualifications' => array_fill_keys(\Domain\Aid\ValueObject\PellCashRestorationRules::QUALIFICATIONS, true),
    'cash' => $posting->input()['cash'],
    'allocations' => [['id' => $context['original_allocations'][0]['id'], 'amount_minor' => 5000]],
    'reinstated' => [['id' => $context['original_allocations'][0]['id'], 'amount_minor' => 5000]],
    'reason' => 'Fictional actual settled bank restoration.'];
foreach (['qualifications', 'cash', 'allocations', 'reinstated'] as $key) {
    $bad = $bank;
    $bad[$key] = 'FICTIONAL.MALFORMED';
    if ($teachingPost($restorationBase . 'review/', $bad)->getStatusCode() !== 422) {
        throw new RuntimeException('Bank restoration accepted a malformed required object.');
    }
}
$unsignedBankUri = new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $restorationBase . 'review/');
if ($app->router->match($post->withUri($unsignedBankUri)->withParsedBody($bank))->getStatusCode() !== 403) {
    throw new RuntimeException('Actual bank restoration lost browser CSRF protection.');
}
$review = $decode($teachingPost($restorationBase . 'review/', $bank));
if (isset($review['proposal']['action']['cash_input'])) {
    throw new RuntimeException('Bank restoration preview exposed its full private cash inventory.');
}
$bank += ['operation_id' => $review['operation_id'], 'review_token' => $review['review_token']];
$restored = $decode($teachingPost($restorationBase . 'confirm/', $bank));
if (
    $restored['version'] !== 4 || $decode($teachingPost($restorationBase . 'confirm/', $bank)) !== $restored ||
    $decode($teachingPost($base . 'confirm/', $confirm)) !== $saved ||
    $decode($teachingPost($base . 'outcome/confirm/', $outcome)) !== $received
) {
    throw new RuntimeException('A later bank restoration replaced an original accepted receipt.');
}
$posting->p->f->sap->sap->aid->asOwner();
$owner = $decode($read('/portal/api/pell-cash/' . $query));
if (
    $owner['items'][0]['amount_minor'] !== 5000 || $owner['items'][0]['status'] !== 'restored_pending_resolution' ||
    $owner['items'][0]['restored_minor'] !== 5000 ||
    isset($owner['items'][0]['history']) || str_contains(json_encode($owner), 'FICTIONAL.')
) {
    throw new RuntimeException('Actual recipient cash lost its private owner boundary.');
}
foreach (['', 'context/', 'assets/', 'restorations/context/', 'reissues/context/'] as $path) {
    if ($read($base . $path . $query . '&payment_id=' . $saved['id'])->getStatusCode() !== 403) {
        throw new RuntimeException('Recipient acquired private cash source or history access.');
    }
}
if (
    $teachingPost($base . 'confirm/', $confirm)->getStatusCode() !== 403 ||
    $teachingPost($base . 'outcome/confirm/', $outcome)->getStatusCode() !== 403 ||
    $teachingPost($restorationBase . 'confirm/', $bank)->getStatusCode() !== 403
) {
    throw new RuntimeException('Recipient acquired staff cash mutation authority.');
}
$posting->p->f->sap->sap->aid->asStaff();
$reissueBase = $base . 'reissues/';
$context = $decode($read($reissueBase . 'context/' . $query . '&payment_id=' . $saved['id']));
if ($context['version'] !== 3 || $context['predecessor_version'] !== 4 || $context['available_minor'] !== 5000) {
    throw new RuntimeException('Reissue lost the actual restored original source.');
}
$reissue = array_replace($cash->input(5000, 'FICTIONAL.PRIVATE.ACTUAL.REISSUE'), [
    'student_id' => $posting->student->value, 'year' => 2026, 'version' => $context['version'],
    'account_version' => $context['account_version'], 'reason' => 'Fictional actual recipient reissue.',
    'reissue' => ['payment_id' => $saved['id'], 'version' => $context['predecessor_version'],
        'qualifications' => array_fill_keys(\Domain\Aid\ValueObject\PellCashReissueRules::QUALIFICATIONS, true)],
]);
$unsignedReissue = new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $reissueBase . 'review/');
if ($app->router->match($post->withUri($unsignedReissue)->withParsedBody($reissue))->getStatusCode() !== 403) {
    throw new RuntimeException('Actual recipient reissue lost CSRF protection.');
}
foreach (['reissue', 'qualifications'] as $key) {
    $bad = $reissue;
    if ($key === 'reissue') {
        $bad['reissue'] = 'FICTIONAL.MALFORMED';
    } else {
        $bad['reissue']['qualifications'] = 'FICTIONAL.MALFORMED';
    }
    if ($teachingPost($reissueBase . 'review/', $bad)->getStatusCode() !== 422) {
        throw new RuntimeException('Actual reissue accepted a malformed predecessor object.');
    }
}
$review = $decode($teachingPost($reissueBase . 'review/', $reissue));
if (isset($review['proposal']['action']['cash_input'])) {
    throw new RuntimeException('Reissue preview exposed its full private inventory.');
}
$reissue += ['operation_id' => $review['operation_id'], 'review_token' => $review['review_token']];
$reissued = $decode($teachingPost($reissueBase . 'confirm/', $reissue));
if (
    $reissued['version'] !== 1 || $decode($teachingPost($reissueBase . 'confirm/', $reissue)) !== $reissued ||
    $decode($teachingPost($restorationBase . 'confirm/', $bank)) !== $restored ||
    $decode($teachingPost($base . 'confirm/', $confirm)) !== $saved
) {
    throw new RuntimeException('Reissue lost an original paired financial receipt.');
}
$posting->p->f->sap->sap->aid->asOwner();
$owner = $decode($read('/portal/api/pell-cash/' . $query));
if (
    count($owner['items']) !== 2 || $owner['items'][0]['status'] !== 'reissued' ||
    $owner['items'][0]['reissued_minor'] !== 5000 || $owner['items'][1]['is_reissue'] !== true ||
    isset($owner['items'][1]['history']) || str_contains(json_encode($owner), 'FICTIONAL.') ||
    $teachingPost($reissueBase . 'confirm/', $reissue)->getStatusCode() !== 403
) {
    throw new RuntimeException('Reissued cash lost its curated private owner boundary.');
}
$sis->access->actor = \Domain\Shared\ValueObject\EntityId::generate();
if ($read('/portal/api/pell-cash/' . $query)->getStatusCode() !== 403) {
    throw new RuntimeException('Cash owner isolation failed.');
}
