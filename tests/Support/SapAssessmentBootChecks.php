<?php

declare(strict_types=1);

$sapDecode = static function ($response): array {
    if (
        $response->getStatusCode() !== 200 || !str_contains($response->getHeaderLine('Cache-Control'), 'no-store') ||
        $response->hasHeader('phpdebugbar-id')
    ) {
        throw new RuntimeException('SAP HTTP privacy or provider binding failed.');
    }
    return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
};
$sapRead = static function (string $path) use ($app, $get) {
    $uri = new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $path);
    parse_str($uri->getQuery(), $query);
    return $app->router->match($get->withUri($uri)->withQueryParams($query));
};
$base = '/sis/sap-assessments/';
$sapDecode($sapRead($base));
$sapDecode($sapRead($base . 'choices/?kind=terms'));
$sapDecode($sapRead($base . 'choices/?kind=programs'));
$sapDecode($sapRead($base . 'choices/?kind=pursuits&student_id=' . $sapFixture->aid->student->value));
$input = $sapFixture->assessment() + ['id' => null, 'version' => 0,
    'student_id' => $sapFixture->aid->student->value, 'reason' => 'FICTIONAL.PRIVATE.HTTP.REASON'];
$without = $get->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $base . 'review/'))
    ->withMethod('POST')->withParsedBody($input);
if ($app->router->match($without)->getStatusCode() !== 403) {
    throw new RuntimeException('SAP mutations lost CSRF.');
}
$review = $sapDecode($teachingPost($base . 'review/', $input));
$saved = $sapDecode($teachingPost($base . 'confirm/', array_replace($input, [
    'id' => $review['proposal']['id'], 'operation_id' => $review['operation_id'],
        'review_token' => $review['review_token']])));
$sapDecode($sapRead($base . $saved['id'] . '/'));
$sapFixture->aid->asOwner();
$owner = $sapDecode($sapRead('/portal/api/sap-assessments/' . $saved['id'] . '/'));
if (str_contains(json_encode($owner, JSON_THROW_ON_ERROR), 'PRIVATE') || isset($owner['definition'])) {
    throw new RuntimeException('An owner SAP assessment exposed staff facts.');
}
$sapDecode($sapRead('/portal/api/sap-assessments/?student_id=' . $sapFixture->aid->student->value));
$sapFixture->aid->g->sis->access->actor = \Domain\Shared\ValueObject\EntityId::generate();
if ($sapRead('/portal/api/sap-assessments/' . $saved['id'] . '/')->getStatusCode() !== 403) {
    throw new RuntimeException('A different owner read a student SAP assessment.');
}
$sapFixture->aid->asStaff();
$permission = $sis->sql->one('sis_access_permissions', ['name' => \Domain\Aid\Service\SapAssessmentService::READ]);
$sapFixture->aid->g->roles->assign(
    \Domain\Access\Enum\GrantKind::UserPermission,
    $sis->access->actor,
    new \Domain\Shared\ValueObject\EntityId($permission['id']),
    false
);
if ($sapRead($base)->getStatusCode() !== 403) {
    throw new RuntimeException('SAP reads ignored current SQL authority.');
}
