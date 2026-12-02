<?php

declare(strict_types=1);

$f = $correctionFixture;
$e = $f->return->reports->exchange;
$observation = $f->observe();
$version = $e->f->ledger->load($f->root)['version'];
$e->f->grant('sis:person:ssn:read', false);
$path = '/sis/federal-exchanges/' . $f->root->value . '/';
$reason = 'Fictional independently qualified actual correction.';
$input = $f->input($observation['input']['file_id']) + ['version' => $version, 'reason' => $reason];
$decode = static function ($response): array {
    if (
        $response->getStatusCode() !== 200 ||
        !str_contains($response->getHeaderLine('Cache-Control'), 'private, no-store') ||
        $response->hasHeader('phpdebugbar-id')
    ) {
        throw new RuntimeException(
            'Corrected financial route bindings or privacy failed: ' . $response->getStatusCode()
        );
    }
    $text = (string) $response->getBody();
    foreach (['000001234', '<CommonRecord', '"wire"', '"sha256"', '"reduction_events"'] as $private) {
        if (str_contains($text, $private)) {
            throw new RuntimeException(
                'Corrected financial JSON exposed protected identity, source bytes or event provenance.',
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
    throw new RuntimeException('Corrected financial qualification lost framework CSRF protection.');
}
foreach (
    ['response_id', 'source_kind', 'previous_id', 'credit_ids', 'last_school_sequence',
    ...\Domain\Aid\ValueObject\PellCorrectionReconciliationRules::FLAGS] as $field
) {
    $bad = $input;
    unset($bad[$field]);
    if ($teachingPost($path . 'review/', $bad)->getStatusCode() !== 422) {
        throw new RuntimeException('Corrected financial qualification inferred an omitted required input.');
    }
}
$bad = $input;
$bad['credit_ids'] = [['id' => $input['credit_ids'][0]]];
if ($teachingPost($path . 'review/', $bad)->getStatusCode() !== 422) {
    throw new RuntimeException('Corrected financial qualification accepted malformed nested credit identities.');
}
$before = array_map($e->f->sis->sql->rows(...), ['sis_account_entries', 'sis_journals', 'sis_pell_awards']);
$review = $decode($teachingPost($path . 'review/', $input));
if (
    isset($review['proposal']['action']['basis']) ||
    $review['proposal']['action']['preview']['amount_minor'] !== 10000 ||
    $review['proposal']['action']['preview']['sequence'] !== ($f->web ? 66 : 1)
) {
    throw new RuntimeException(
        'Corrected financial review lost its actual corrected checkpoint or exposed private source basis.'
    );
}
$confirm = $input + ['operation_id' => $review['operation_id'], 'review_token' => $review['review_token']];
$saved = $decode($teachingPost($path . 'confirm/', $confirm));
if ($saved !== $decode($teachingPost($path . 'confirm/', $confirm))) {
    throw new RuntimeException('Corrected financial qualification lost its exact historical receipt.');
}
$status = $decode($app->router->match($get->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid' . $path
))));
if (
    $status['correction_reconciliation_current'] !== true ||
    $status['status'] !== ($f->web ? 'web_reconciled' : 'corrected_reconciled') ||
    $before !== array_map($e->f->sis->sql->rows(...), ['sis_account_entries', 'sis_journals', 'sis_pell_awards'])
) {
    throw new RuntimeException('Corrected financial qualification lost currentness or invented money.');
}
$e->f->grant('sis:aid:exchange:resolve', false);
if ($teachingPost($path . 'confirm/', $confirm)->getStatusCode() !== 403) {
    throw new RuntimeException('Corrected financial receipt ignored current independent resolution authority.');
}
