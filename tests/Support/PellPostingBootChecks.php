<?php

declare(strict_types=1);

$posting = $pellPostingFixture;
$base = '/sis/pell-disbursements/';
$read = static function (string $path) use ($app, $get) {
    $uri = new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $path);
    parse_str($uri->getQuery(), $query);
    return $app->router->match($get->withUri($uri)->withQueryParams($query));
};
$query = '?' . http_build_query(['student_id' => $posting->student->value, 'year' => 2026]);
$decode = static function ($response): array {
    if (
        $response->getStatusCode() !== 200 ||
        !str_contains($response->getHeaderLine('Cache-Control'), 'no-store') ||
        $response->hasHeader('phpdebugbar-id')
    ) {
        throw new RuntimeException('Pell posting route privacy or bindings failed: ' . $response->getStatusCode());
    }
    return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
};
$context = $decode($read($base . 'context/' . $query));
$cash = $decode($read($base . 'cash-context/' . $query . '&source_id=' . $posting->p->caseId->value));
if (
    $context['version'] !== 1 || $context['annual_minor'] !== 369750 ||
    $cash['account_id'] !== $posting->account->value || $cash['account_version'] !== 2 ||
    $cash['entries'][0]['net_minor'] !== 10000 ||
    !in_array($posting->counterpart->value, array_column($context['counterparts']['items'], 'id'), true) ||
    $decode($read($base . 'counterparts/' . $query)) !== $context['counterparts']
) {
    throw new RuntimeException('Pell posting current choices lost their genuine protected account basis.');
}
$input = $posting->input() + [
    'student_id' => $posting->student->value,
    'year' => 2026,
    'version' => 1,
    'account_version' => 2,
    'reason' => 'Fictional actual Pell account credit.',
];
$input['notice']['sent_at'] = null;
foreach (['notice', 'cash', 'qualifications'] as $object) {
    $bad = $input;
    $bad[$object] = 'FICTIONAL.INVALID';
    if ($teachingPost($base . 'review/', $bad)->getStatusCode() !== 422) {
        throw new RuntimeException('Pell posting accepted a malformed required object.');
    }
}
foreach (['credits', 'charges', 'cash_payments', 'lots'] as $group) {
    $bad = $input;
    $bad['cash'][$group] = ['FICTIONAL.INVALID'];
    if ($teachingPost($base . 'review/', $bad)->getStatusCode() !== 422) {
        throw new RuntimeException('Pell posting accepted malformed cash sources.');
    }
}
foreach ([false, 'yes', null, ['true']] as $badFlag) {
    $bad = $input;
    $bad['qualifications']['funding_qualified'] = $badFlag;
    if ($teachingPost($base . 'review/', $bad)->getStatusCode() !== 422) {
        throw new RuntimeException('Pell posting accepted an unqualified or untyped funding finding.');
    }
}
$review = $decode($teachingPost($base . 'review/', $input));
if (isset($review['proposal']['action']['cash_input'])) {
    throw new RuntimeException('Pell posting preview exposed the private full cash inventory.');
}
$confirm = $input + ['operation_id' => $review['operation_id'], 'review_token' => $review['review_token']];
$saved = $decode($teachingPost($base . 'confirm/', $confirm));
if ($saved['version'] !== 2 || $decode($teachingPost($base . 'confirm/', $confirm)) !== $saved) {
    throw new RuntimeException('Pell posting lost its original accepted operation receipt.');
}
$view = $decode($read('/sis/pell-awards/' . $query));
if (!$view['financial_blocked'] || $view['summary']['paid_minor'] !== 5000) {
    throw new RuntimeException('Staff lost the protected actual Pell credit summary.');
}
$posting->p->f->sap->sap->aid->asOwner();
foreach (['context/', 'counterparts/', 'cash-context/'] as $path) {
    if ($read($base . $path . $query . '&source_id=' . $posting->p->caseId->value)->getStatusCode() !== 403) {
        throw new RuntimeException('A Pell recipient acquired private posting source/choice access.');
    }
}
$owner = $decode($read('/portal/api/pell-awards/' . $query));
if (
    $owner['summary']['paid_minor'] !== 5000 || $owner['summary']['reserved_minor'] !== 364750 ||
    isset($owner['definition']) || str_contains(json_encode($owner), 'FICTIONAL.')
) {
    throw new RuntimeException('Pell owner summary lost actual money or its privacy boundary.');
}
$ownerPostingStatus = $teachingPost($base . 'confirm/', $confirm)->getStatusCode();
if ($ownerPostingStatus !== 403) {
    throw new RuntimeException('Pell recipient posting rejection expected 403, received ' . $ownerPostingStatus . '.');
}
$sis->access->actor = \Domain\Shared\ValueObject\EntityId::generate();
if ($read('/portal/api/pell-awards/' . $query)->getStatusCode() !== 403) {
    throw new RuntimeException('Pell credited history lost owner isolation.');
}
