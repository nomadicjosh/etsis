<?php

declare(strict_types=1);

use Domain\Aid\ValueObject\PellOriginationRejectionRules;

$path = '/sis/federal-exchanges/' . $rejectionFixture->file->value . '/';
$e = $rejectionFixture->exchange;
$e->f->grant('sis:person:ssn:read', false);
$read = static fn() => $app->router->match($get->withUri(
    new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $path)
));
$decode = static function ($r): array {
    if (
        $r->getStatusCode() !== 200 || !str_contains($r->getHeaderLine('Cache-Control'), 'no-store') ||
        $r->hasHeader('phpdebugbar-id')
    ) {
        throw new RuntimeException('Rejected-origination routing or privacy failed: ' . $r->getStatusCode());
    }
    $text = (string) $r->getBody();
    foreach (['000001234', '<CommonRecord', 'responses_hash', 'unpaid_hash', 'peers_hash'] as $private) {
        if (str_contains($text, $private)) {
            throw new RuntimeException('Rejected-origination routes exposed protected data.');
        }
    }
    return json_decode($text, true, flags: JSON_THROW_ON_ERROR);
};
$input = $rejectionFixture->input() + ['version' => 4, 'reason' => 'Fictional private original rejection.'];
foreach (PellOriginationRejectionRules::FLAGS as $flag) {
    $bad = $input;
    unset($bad[$flag]);
    if ($teachingPost($path . 'review/', $bad)->getStatusCode() !== 422) {
        throw new RuntimeException('Rejected-origination review inferred a missing required qualification.');
    }
}
$unsafe = $post->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $path . 'review/'))
    ->withoutHeader('X-CSRF-Token')->withParsedBody(['_workspace_json' => json_encode($input)]);
if ($app->router->match($unsafe)->getStatusCode() !== 403) {
    throw new RuntimeException('Rejected-origination mutation lost framework CSRF.');
}
$before = array_map($e->f->sis->sql->rows(...), ['sis_pell_awards', 'sis_account_entries', 'sis_journals']);
$r = $decode($teachingPost($path . 'review/', $input));
if ($r['proposal']['action']['preview']['level'] !== 'student' || isset($r['proposal']['action']['basis'])) {
    throw new RuntimeException('Rejected-origination review lost its exact minimized source level.');
}
$confirm = $input + array_intersect_key($r, array_flip(['operation_id', 'review_token']));
$receipt = $decode($teachingPost($path . 'confirm/', $confirm));
if (
    $receipt !== $decode($teachingPost($path . 'confirm/', $confirm)) ||
    $decode($read())['rejection_resolution_current'] !== true ||
    $before !== array_map($e->f->sis->sql->rows(...), ['sis_pell_awards', 'sis_account_entries', 'sis_journals'])
) {
    throw new RuntimeException('Rejected-origination resolution changed money or lost its original receipt/status.');
}
$e->f->grant('sis:aid:exchange:resolve', false);
if ($teachingPost($path . 'confirm/', $confirm)->getStatusCode() !== 403) {
    throw new RuntimeException('Rejected-origination exact receipt ignored current resolution authority.');
}
