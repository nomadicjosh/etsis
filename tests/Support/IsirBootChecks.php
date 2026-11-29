<?php

declare(strict_types=1);

$isirDecode = static function (\Psr\Http\Message\ResponseInterface $response): array {
    if (
        $response->getStatusCode() !== 200 ||
        !str_contains($response->getHeaderLine('Cache-Control'), 'no-store') || $response->hasHeader('phpdebugbar-id')
    ) {
        throw new RuntimeException('ISIR route privacy or service binding failed.');
    }
    return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
};
$isirRead = static function (string $path) use ($app, $get) {
    return $app->router->match($get->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $path)));
};
$id = \Domain\Aid\ValueObject\IsirSchema::id($isirFixture::source())->value;
$base = '/sis/isir/' . $id . '/';
$isirDecode($isirRead('/sis/isir/'));
$record = $isirDecode($isirRead($base));
if (str_contains(json_encode($record, JSON_THROW_ON_ERROR), 'fingerprint')) {
    throw new RuntimeException('Private source fingerprint escaped into the staff route.');
}
$input = ['version' => 1, 'action' => 'matched', 'choice' => $isirFixture->person->institutionalId->value,
    'reason' => 'Fictional HTTP independently verified match.', 'verified' => true];
$withoutCsrf = $get->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $base . 'review/'))
    ->withMethod('POST')->withParsedBody($input);
if ($app->router->match($withoutCsrf)->getStatusCode() !== 403) {
    throw new RuntimeException('ISIR review lost CSRF protection.');
}
$r = $isirDecode($teachingPost($base . 'review/', $input));
$saved = $isirDecode($teachingPost($base . 'confirm/', $input + [
    'operation_id' => $r['operation_id'], 'review_token' => $r['review_token']]));
if (
    $saved['version'] !== 2 ||
    $isirDecode($isirRead($base))['state']['person']['person_id'] !== $isirFixture->person->id->value
) {
    throw new RuntimeException('ISIR HTTP matching did not retain the existing person.');
}
$isirProcessor = $app->make(\Domain\Import\Service\ImportBatchProcessor::class);
if (!$isirProcessor instanceof \Infrastructure\Import\IsirImportProcessor) {
    throw new RuntimeException('The shared ISIR import processor was not bound.');
}
$future = $isirFixture::source();
$future['year'] = 2027;
$future['processed_at'] = '2026-08-09T14:34:56-05:00';
$isirFixture->service->receive($future);
$futureId = \Domain\Aid\ValueObject\IsirSchema::id($future)->value;
$received = $isirDecode($isirRead('/sis/isir/' . $futureId . '/'))['state']['transactions'][1];
if ($received['year'] !== 2027 || $received['processed_at'] !== $future['processed_at'] || $futureId === $id) {
    throw new RuntimeException(
        'ISIR routes did not preserve the independently identified award year and source timestamp.',
    );
}
$verificationSource = $isirFixture::source(3);
$verificationSource['verification'] = 'V4';
$isirFixture->service->receive($verificationSource);
$verificationBase = $base . 'verification/';
$case = $isirDecode($isirRead($verificationBase));
$requestInput = ['version' => $case['version'], 'action' => 'verification_request', 'request_id' => null,
    'requested_on' => '2026-08-01', 'reference' => 'FICTIONAL.HTTP.REQUEST', 'identity_requested' => true,
    'reason' => 'Fictional actual external request.', 'confirmed' => true];
$withoutCsrf = $get->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid' . $verificationBase . 'review/',
))
    ->withMethod('POST')->withParsedBody($requestInput);
if ($app->router->match($withoutCsrf)->getStatusCode() !== 403) {
    throw new RuntimeException('Verification mutations lost CSRF protection.');
}
$review = $isirDecode($teachingPost($verificationBase . 'review/', $requestInput));
$isirDecode($teachingPost($verificationBase . 'confirm/', $requestInput + [
    'operation_id' => $review['operation_id'], 'review_token' => $review['review_token']]));
$case = $isirDecode($isirRead($verificationBase));
if ($case['summary']['reporting']['due_on'] !== '2026-09-30') {
    throw new RuntimeException('Verification HTTP request did not retain its reporting deadline.');
}
$resultInput = ['version' => $case['version'], 'action' => 'verification_result',
    'reviewed_on' => '2026-08-05', 'reference' => 'FICTIONAL.HTTP.RESULT',
    'financial_complete' => false, 'identity_code' => 1, 'aware_on' => null, 'existing_evidence' => false,
    'reason' => 'Fictional actual external identity review.', 'confirmed' => true];
$review = $isirDecode($teachingPost($verificationBase . 'review/', $resultInput));
$isirDecode($teachingPost($verificationBase . 'confirm/', $resultInput + [
    'operation_id' => $review['operation_id'], 'review_token' => $review['review_token']]));
$case = $isirDecode($isirRead($verificationBase));
$reportInput = ['version' => $case['version'], 'action' => 'verification_report',
    'result_id' => $case['summary']['current_result']['result_id'], 'reported_on' => '2026-08-06',
    'reference' => 'FICTIONAL.HTTP.RECEIPT', 'reason' => 'Fictional actual FPP submission.', 'confirmed' => true];
$review = $isirDecode($teachingPost($verificationBase . 'review/', $reportInput));
$isirDecode($teachingPost($verificationBase . 'confirm/', $reportInput + [
    'operation_id' => $review['operation_id'], 'review_token' => $review['review_token']]));
$case = $isirDecode($isirRead($verificationBase));
if (!$case['summary']['ready'] || $case['state']['transactions'][3]['verification'] !== 'V4') {
    throw new RuntimeException('Verification HTTP result and receipt changed the original source selection.');
}
$permission = $sis->sql->one('sis_access_permissions', ['name' => \Domain\Aid\Service\IsirAuthority::VERIFY]);
$isirFixture->roles->assign(
    \Domain\Access\Enum\GrantKind::UserPermission,
    $sis->access->actor,
    new \Domain\Shared\ValueObject\EntityId($permission['id']),
    false
);
$requestInput['version'] = $case['version'];
if ($teachingPost($verificationBase . 'review/', $requestInput)->getStatusCode() !== 403) {
    throw new RuntimeException('Verification mutation ignored its independent current SQL duty.');
}
$sis->access->staff = false;
if ($isirRead($base)->getStatusCode() !== 403) {
    throw new RuntimeException('A student session read restricted ISIR evidence.');
}
$sis->access->staff = true;
$p = $sis->sql->one('sis_access_permissions', ['name' => \Domain\Aid\Service\IsirService::READ]);
$isirFixture->roles->assign(
    \Domain\Access\Enum\GrantKind::UserPermission,
    $sis->access->actor,
    new \Domain\Shared\ValueObject\EntityId($p['id']),
    false
);
if ($isirRead($base)->getStatusCode() !== 403) {
    throw new RuntimeException('ISIR access loss was not checked against current SQL duties.');
}
