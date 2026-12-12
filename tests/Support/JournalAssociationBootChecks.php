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
$combined = \Domain\Shared\ValueObject\EntityId::generate();
$f->g->ledger->post($combined, 'FICTIONAL.HTTP.COMBINED', new \DateTimeImmutable('2026-08-10'), [
    new \Domain\Finance\LedgerLine($f->expense, new \Domain\Finance\ValueObject\Money(500, 'USD')),
    new \Domain\Finance\LedgerLine($f->g->bank, new \Domain\Finance\ValueObject\Money(-500, 'USD')),
], 'Fictional combined journal for private route qualification.');
$money = $sis->sql->rows('sis_journals');
foreach (['a' => 200, 'b' => 300] as $suffix => $minor) {
    $transaction = 'txn_http_allocation_' . $suffix;
    $f->provider->items[] = array_replace($f->source, [
        'transaction_id' => $transaction, 'kind' => 'provider_fee', 'source_id' => null,
        'gross_minor' => -$minor, 'fee_minor' => 0, 'net_minor' => -$minor,
        'payment_id' => null, 'intent' => null,
    ]);
    $source = $decode($teachingPost($base . 'inspect/', ['connection_id' => $f->g->connection->value,
        'kind' => 'transaction', 'reference' => $transaction]));
    $r = $decode($teachingPost($base . 'review/', array_replace($f->input(), [
        'source_token' => $source['source_token'], 'existing_journal_id' => $combined->value,
        'existing_confirmed' => true, 'allocate' => true, 'unrecorded' => false,
        'reason' => 'Fictional verified grouped allocation over the private route.',
    ])));
    $savedAllocation = $decode($teachingPost($base . 'confirm/', ['review_token' => $r['review_token']]));
    $allocation = $decode($read($base . $savedAllocation['id'] . '/'));
    if (
        $allocation['journal_allocations']['complete'] !== ($suffix === 'b') ||
        $allocation['definition']['existing_journal']['link_version'] !== ($suffix === 'a' ? 1 : 2)
    ) {
        throw new RuntimeException('Private allocation routes lost signed capacity or current claim evidence.');
    }
}
if ($money !== $sis->sql->rows('sis_journals')) {
    throw new RuntimeException('An HTTP journal allocation posted money again.');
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

$command = 'sis:projections:settlement-journal';
$console = $kernel->all()[$command]->getApplication();
$autoExit = $console->isAutoExitEnabled();
$console->setAutoExit(false);
$mode = \Application\Provider\MaintenanceServiceProvider::mode($app);
$recover = static function (array $args, int $exit, string $status) use ($kernel, $command): void {
    $output = new \Symfony\Component\Console\Output\BufferedOutput();
    $input = new \Symfony\Component\Console\Input\ArrayInput($args + ['command' => $command, '--json' => true]);
    if (
        $kernel->handle($input, $output) !== $exit ||
        json_decode($output->fetch(), true, flags: JSON_THROW_ON_ERROR) !== ['status' => $status]
    ) {
        throw new RuntimeException('Settlement and journal recovery returned an unexpected status.');
    }
};
$journal = $associationFixture->journal->value;
$journalKey = ['id' => $journal];
$journalRow = $sis->sql->one('sis_journals', $journalKey);
$sis->sql->update('sis_journals', ['reference' => 'DAMAGED'], $journalKey);
try {
    $recover(['--journal' => $journal, '--settlement' => $saved['id']], 2, 'invalid_input');
    $recover(['--journal' => $journal], 3, 'needs_reconciliation');
    $recover(['--journal' => $journal, '--apply' => true], 1, 'maintenance_required');
    $mode->down();
    $recover(['--journal' => $journal, '--apply' => true], 0, 'applied');
    $recover(['--settlement' => $saved['id']], 0, 'ready');
} finally {
    $mode->up();
    $console->setAutoExit($autoExit);
}
if ($journalRow !== $sis->sql->one('sis_journals', $journalKey)) {
    throw new RuntimeException('Journal recovery changed the retained posting header.');
}
