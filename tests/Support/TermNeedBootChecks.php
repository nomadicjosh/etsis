<?php

declare(strict_types=1);

$decode = static function ($response): array {
    if (
        $response->getStatusCode() !== 200 ||
        !str_contains($response->getHeaderLine('Cache-Control'), 'no-store') || $response->hasHeader('phpdebugbar-id')
    ) {
        throw new RuntimeException('The private term-need route failed.');
    }
    return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
};
$base = '/sis/attendance-budgets/';
$f = $needFixture->cost;
$query = ['account_id' => $f->aid->account->value, 'kind' => 'isir', 'year' => 2026];
$getSources = $get->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $base . 'need-sources/'))
    ->withQueryParams($query);
$choices = $decode($app->router->match($getSources));
if ($choices['items'][0]['id'] !== $needFixture->source->value) {
    throw new RuntimeException('The actual person/year source choice was lost.');
}
$input = $f->assignment();
$input['costs'] = array_map(
    static fn(string $component, int $minor): array => ['component' => $component, 'minor' => $minor],
    array_keys($input['costs']),
    array_values($input['costs'])
);
$n = $needFixture->assignment()['need_review'];
$input += ['id' => null, 'version' => 0, 'account_id' => $f->aid->account->value,
    'need_enabled' => true, 'pursuit_id' => $n['pursuit_id'], 'source_id' => $n['source_id'],
    'funding_program' => $n['funding_program'], 'assistance' => $n['assistance'],
    'coa_reference' => $n['coa_reference'], 'assistance_reference' => $n['assistance_reference'],
    'need_qualified' => true, 'reason' => 'Fictional term-need source review.'];
$without = $get->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $base . 'review/'))
    ->withMethod('POST')->withParsedBody($input);
if ($app->router->match($without)->getStatusCode() !== 403) {
    throw new RuntimeException('Term-need mutations lost CSRF protection.');
}
$review = $decode($teachingPost($base . 'review/', $input));
if ($review['proposal']['definition']['need_review']['result']['remaining_need_minor'] !== 55000) {
    throw new RuntimeException('The actual term-need formula lost the original negative SAI treatment.');
}
$saved = $decode($teachingPost($base . 'confirm/', array_replace($input, ['id' => $review['proposal']['id'],
    'operation_id' => $review['operation_id'], 'review_token' => $review['review_token']])));
$permission = $sis->sql->one('sis_access_permissions', ['name' => \Domain\Aid\Service\IsirService::READ]);
$f->aid->g->roles->assign(
    \Domain\Access\Enum\GrantKind::UserPermission,
    $sis->access->actor,
    new \Domain\Shared\ValueObject\EntityId($permission['id']),
    false
);
if ($app->router->match($getSources)->getStatusCode() !== 403) {
    throw new RuntimeException('The source picker ignored current SQL authority.');
}
$f->aid->asOwner();
$owner = $decode($app->router->match($get->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid/portal/api/attendance-budgets/' . $saved['id'] . '/'
))));
$json = json_encode($owner, JSON_THROW_ON_ERROR);
if (
    $owner['current']['need_review']['result']['remaining_need_minor'] !== 55000 ||
    str_contains($json, 'PRIVATE') || str_contains($json, 'coordination') || str_contains($json, 'sai_minor') ||
    $app->router->match($getSources)->getStatusCode() !== 403
) {
    throw new RuntimeException('The owner term-need boundary failed.');
}
