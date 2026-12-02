<?php

declare(strict_types=1);

$f = $returnCodFixture;
$e = $f->reports->exchange;
$origin = $f->reports->origin;
$path = '/sis/federal-exchanges/' . $origin->value . '/';
$reason = 'Fictional actual independent checkpoint qualification.';
$webReview = $e->service->reviewResponse(
    $origin,
    3,
    \Tests\Support\PellWebCheckpointFixture::responseFor($e, $origin),
    ['received_on' => '2027-01-06', 'reference' => 'FICTIONAL.ACTUAL.EXTERNAL.WEB',
    'source_qualified' => true,
    'qualified' => true],
    $reason,
    web: true
);
$e->service->confirm(
    $origin,
    3,
    $webReview['input'],
    $reason,
    new \Domain\Shared\ValueObject\EntityId($webReview['operation_id']),
    $webReview['review_token']
);
$e->f->grant('sis:person:ssn:read', false);
$parent = $f->reports->posting->p->ledger->load($f->reports->posting->award);
$input = ['kind' => 'reconcile_web', 'version' => 4, 'web_id' => $webReview['input']['file_id'],
    'previous_id' => null, 'last_school_sequence' => 1,
    'credit_ids' => array_column($parent['definition']['financial_actions'], 'id'),
    'reference' => 'FICTIONAL.COMPLETE.EXTERNAL.PROCESSING.HISTORY', 'reason' => $reason,
    ...array_fill_keys(\Domain\Aid\ValueObject\PellWebReconciliationRules::FLAGS, true)];
$decode = static function ($response): array {
    if (
        $response->getStatusCode() !== 200 ||
        !str_contains($response->getHeaderLine('Cache-Control'), 'private, no-store') ||
        $response->hasHeader('phpdebugbar-id')
    ) {
        throw new RuntimeException('Web financial route bindings or privacy failed: ' . $response->getStatusCode());
    }
    $text = (string) $response->getBody();
    foreach (['000001234', '<CommonRecord', '"wire"', '"sha256"', '"reduction_events"'] as $private) {
        if (str_contains($text, $private)) {
            throw new RuntimeException(
                'Web financial JSON exposed protected identity, source bytes or event provenance.',
            );
        }
    }
    return json_decode($text, true, flags: JSON_THROW_ON_ERROR);
};
if (
    $app->router->match($post->withUri(new \Laminas\Diactoros\Uri(
        'https://campus.example.invalid' . $path . 'review/'
    ))->withParsedBody($input))->getStatusCode() !== 403
) {
    throw new RuntimeException('Web financial qualification lost framework CSRF protection.');
}
foreach (
    ['web_id', 'previous_id', 'credit_ids', 'last_school_sequence',
    ...\Domain\Aid\ValueObject\PellWebReconciliationRules::FLAGS] as $field
) {
    $bad = $input;
    unset($bad[$field]);
    if ($teachingPost($path . 'review/', $bad)->getStatusCode() !== 422) {
        throw new RuntimeException('Web financial qualification inferred an omitted required input.');
    }
}
$bad = $input;
$bad['credit_ids'] = [['id' => $input['credit_ids'][0]]];
if ($teachingPost($path . 'review/', $bad)->getStatusCode() !== 422) {
    throw new RuntimeException('Web financial qualification accepted malformed nested credit identities.');
}
$before = array_map($e->f->sis->sql->rows(...), ['sis_account_entries', 'sis_journals', 'sis_pell_awards']);
$review = $decode($teachingPost($path . 'review/', $input));
if (
    isset($review['proposal']['action']['basis']) ||
    $review['proposal']['action']['preview']['amount_minor'] !== 0 ||
    $review['proposal']['action']['preview']['sequence'] !== 66
) {
    throw new RuntimeException('Web financial review lost its actual zero checkpoint or exposed private source basis.');
}
$confirm = $input + ['operation_id' => $review['operation_id'], 'review_token' => $review['review_token']];
$saved = $decode($teachingPost($path . 'confirm/', $confirm));
if ($saved !== $decode($teachingPost($path . 'confirm/', $confirm))) {
    throw new RuntimeException('Web financial qualification lost its exact historical receipt.');
}
$status = $decode($app->router->match($get->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid' . $path
))));
if (
    $status['web_reconciliation_current'] !== true || $status['status'] !== 'web_reconciled' ||
    count($status['web_checkpoints']) !== 1 || $status['web_checkpoints'][0]['amount_minor'] !== 0 ||
    $status['web_checkpoints'][0]['id'] !== $input['web_id'] ||
    $before !== array_map($e->f->sis->sql->rows(...), ['sis_account_entries', 'sis_journals', 'sis_pell_awards']) ||
    count($e->f->sis->sql->rows('sis_federal_exchanges')) !== 1
) {
    throw new RuntimeException(
        'Web financial qualification invented money or a school submission, or lost currentness.',
    );
}
$e->f->grant('sis:aid:exchange:resolve', false);
if ($teachingPost($path . 'confirm/', $confirm)->getStatusCode() !== 403) {
    throw new RuntimeException('Web financial receipt ignored current independent resolution authority.');
}
