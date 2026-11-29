<?php

declare(strict_types=1);

$decode = static function ($r): array {
    if (
        $r->getStatusCode() !== 200 || !str_contains($r->getHeaderLine('Cache-Control'), 'no-store') ||
        $r->hasHeader('phpdebugbar-id')
    ) {
        throw new RuntimeException('Journal association HTTP privacy/provider check failed: ' . $r->getStatusCode());
    }
    return json_decode((string) $r->getBody(), true, flags: JSON_THROW_ON_ERROR);
};
$read = static function (string $path) use ($app, $get) {
    $uri = new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $path);
    parse_str($uri->getQuery(), $query);
    return $app->router->match($get->withUri($uri)->withQueryParams($query));
};
$base = '/sis/settlements/';
$f = $associationFixture->f;
$choices = $decode($read($base . 'journals/?currency=USD'));
$manual = array_find($choices['items'], static fn(array $r): bool => $r['id'] === $associationFixture->journal->value);
if ($manual === null || !$manual['available']) {
    throw new RuntimeException('The registered journal picker lost the verified manual journal.');
}
$source = $decode($teachingPost($base . 'inspect/', ['connection_id' => $f->g->connection->value,
    'kind' => 'transaction', 'reference' => 'txn_fictional']));
$data = $f->input() + ['existing_confirmed' => true, 'existing_journal_id' => $associationFixture->journal->value,
    'source_token' => $source['source_token'], 'reason' => 'Fictional actual HTTP journal association.'];
$without = $get->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $base . 'review/'))
    ->withMethod('POST')->withParsedBody($data);
if ($app->router->match($without)->getStatusCode() !== 403) {
    throw new RuntimeException('Journal association lost CSRF protection.');
}
$review = $decode($teachingPost($base . 'review/', $data));
$saved = $decode($teachingPost($base . 'confirm/', ['review_token' => $review['review_token']]));
$record = $decode($read($base . $saved['id'] . '/'));
if (
    !$record['existing_journal_current'] ||
    $record['definition']['journal_id'] !== $associationFixture->journal->value
) {
    throw new RuntimeException('Registered association changed the original journal.');
}
$unlink = $decode($teachingPost($base . $saved['id'] . '/correct/', ['version' => 1,
    'posted_on' => '2026-08-10', 'reason' => 'Fictional actual HTTP association unlink.']));
if ($unlink['lines'] !== []) {
    throw new RuntimeException('Unlinking proposed new money effects.');
}
$decode($teachingPost($base . 'confirm/', ['review_token' => $unlink['review_token']]));
$record = $decode($read($base . $saved['id'] . '/'));
if (count($record['history']) !== 2 || $record['definition']['journal_id'] !== $associationFixture->journal->value) {
    throw new RuntimeException('Association history lost its original journal.');
}
$permission = $sis->sql->one('sis_access_permissions', ['name' => \Domain\Payments\Service\SettlementService::MANAGE]);
$f->g->roles->assign(
    \Domain\Access\Enum\GrantKind::UserPermission,
    $sis->access->actor,
    new \Domain\Shared\ValueObject\EntityId($permission['id']),
    false
);
if (
    $read($base . 'journals/?currency=USD')->getStatusCode() !== 403 ||
    $teachingPost($base . 'confirm/', ['review_token' => $review['review_token']])->getStatusCode() !== 403
) {
    throw new RuntimeException('Journal picker or accepted retry ignored actual SQL duty revocation.');
}
