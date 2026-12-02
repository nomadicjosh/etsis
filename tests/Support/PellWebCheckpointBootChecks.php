<?php

declare(strict_types=1);

$e = $webCheckpointFixture->exchange;
$path = '/sis/federal-exchanges/' . $webCheckpointFixture->origin->value . '/';
$e->f->grant('sis:aid:exchange:resolve', false);
$decode = static function ($response): array {
    if (
        $response->getStatusCode() !== 200 || !str_contains($response->getHeaderLine('Cache-Control'), 'no-store') ||
        $response->hasHeader('phpdebugbar-id')
    ) {
        throw new RuntimeException('COD web routing or privacy failed: ' . $response->getStatusCode());
    }
    $text = (string) $response->getBody();
    foreach (['000001234', '2005-03-19', '<CommonRecord', '"wire"', '"sha256"'] as $private) {
        if (str_contains($text, $private)) {
            throw new RuntimeException('COD web JSON exposed protected identity or wire information.');
        }
    }
    return json_decode($text, true, flags: JSON_THROW_ON_ERROR);
};
$stream = new \Laminas\Diactoros\Stream('php://memory', 'wb+');
$stream->write($webCheckpointFixture->bytes);
$stream->rewind();
$facts = ['version' => '3', 'received_on' => '2027-01-07', 'reference' => 'FICTIONAL.ACTUAL.WEB.SOURCE',
    'reason' => 'Fictional independently received web source.', 'source_qualified' => 'true', 'qualified' => 'true'];
$upload = $post->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $path . 'web/review/'))
    ->withHeader('Content-Type', 'multipart/form-data; boundary=fictional-web-upload')
    ->withUploadedFiles(['response' => new \Laminas\Diactoros\UploadedFile(
        $stream,
        strlen($webCheckpointFixture->bytes),
        UPLOAD_ERR_OK,
        'fictional-web.xml',
        'application/xml'
    )])->withParsedBody($facts);
if ($app->router->match($upload->withoutHeader('X-CSRF-Token'))->getStatusCode() !== 403) {
    throw new RuntimeException('Independent web upload lost framework CSRF.');
}
foreach (['source_qualified', 'qualified'] as $required) {
    $bad = $facts;
    unset($bad[$required]);
    if (
        $app->router->match($upload->withHeader('X-CSRF-Token', 'fictionalcsrftoken')
        ->withParsedBody($bad))->getStatusCode() !== 422
    ) {
        throw new RuntimeException('Independent web upload inferred an omitted qualification.');
    }
}
$before = array_map($e->f->sis->sql->rows(...), ['sis_pell_awards', 'sis_account_entries', 'sis_journals']);
$review = $decode($app->router->match($upload->withHeader('X-CSRF-Token', 'fictionalcsrftoken')));
if (
    $review['input']['kind'] !== 'web_response' ||
    $review['proposal']['action']['file']['protocol'] !== 'cod-' . ($argv[2] ?? '5.0d') ||
    $review['proposal']['action']['result']['checkpoint']['amount_minor'] !== 0 ||
    $review['proposal']['action']['result']['checkpoint']['sequence'] !== 66
) {
    throw new RuntimeException('Independent web review lost its actual source amount or federal sequence.');
}
$input = $review['input'] + ['version' => 3, 'reason' => $facts['reason'],
    ...array_intersect_key($review, array_flip(['operation_id', 'review_token']))];
$receipt = $decode($teachingPost($path . 'confirm/', $input));
if ($receipt !== $decode($teachingPost($path . 'confirm/', $input))) {
    throw new RuntimeException('Independent web confirmation lost its exact historical receipt.');
}
$status = $decode($app->router->match($get->withUri(
    new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $path)
)));
if (
    $status['status'] !== 'web_review_required' || count($status['web_responses']) !== 1 ||
    $status['file']['protocol'] !== 'cod-5.0d' ||
    $status['history'][0]['action']['file']['protocol'] !== 'cod-' . ($argv[2] ?? '5.0d') ||
    $before !== array_map($e->f->sis->sql->rows(...), ['sis_pell_awards', 'sis_account_entries', 'sis_journals']) ||
    count($e->f->sis->sql->rows('sis_federal_exchanges')) !== 1
) {
    throw new RuntimeException('Independent web observation invented money, an outgoing submission or reconciliation.');
}
$e->f->grant('sis:person:ssn:read', false);
if ($teachingPost($path . 'confirm/', $input)->getStatusCode() !== 403) {
    throw new RuntimeException('Independent web receipt ignored current sensitive-source authority.');
}
