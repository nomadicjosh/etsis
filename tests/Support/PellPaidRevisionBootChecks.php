<?php

declare(strict_types=1);

$f = $paidRevisionFixture;
$p = $f->posting;
$base = '/sis/pell-awards/paid-revision/';
$read = static function (string $path) use ($app, $get) {
    $uri = new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $path);
    parse_str($uri->getQuery(), $query);
    return $app->router->match($get->withUri($uri)->withQueryParams($query));
};
$decode = static function ($response): array {
    if (
        $response->getStatusCode() !== 200 ||
        !str_contains($response->getHeaderLine('Cache-Control'), 'private, no-store') ||
        $response->hasHeader('phpdebugbar-id')
    ) {
        throw new RuntimeException('Paid revision route binding or privacy failed: ' . $response->getStatusCode());
    }
    $body = (string) $response->getBody();
    foreach (['source_hash', 'basis_hash', 'financial_actions', 'scheduled_numerator'] as $private) {
        if (str_contains($body, $private)) {
            throw new RuntimeException('Paid revision returned a protected internal source.');
        }
    }
    return json_decode($body, true, flags: JSON_THROW_ON_ERROR);
};
$query = '?' . http_build_query(['student_id' => $p->student->value, 'year' => 2026]);
$context = $decode($read($base . 'context/' . $query));
$input = $f->input($context) + ['student_id' => $p->student->value, 'year' => 2026,
    'version' => $context['version'], 'reason' => 'Fictional actual revised calculation.'];
$uri = new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $base . 'review/');
if ($app->router->match($post->withUri($uri)->withParsedBody($input))->getStatusCode() !== 403) {
    throw new RuntimeException('Paid revision lost CSRF protection.');
}
foreach (['context_id', 'source_token', 'effective_on', 'financial_qualified'] as $key) {
    $bad = $input;
    unset($bad[$key]);
    if ($teachingPost($base . 'review/', $bad)->getStatusCode() !== 422) {
        throw new RuntimeException('Paid revision inferred an omitted required input.');
    }
}
$review = $decode($teachingPost($base . 'review/', $input));
if (
    $review['proposal']['preview']['target_minor'] !== 319750 ||
    $review['proposal']['preview']['net_minor'] !== 350000
) {
    throw new RuntimeException('Paid revision lost the actual revised calculation or original money.');
}
$confirm = $input + ['operation_id' => $review['operation_id'], 'review_token' => $review['review_token']];
$saved = $decode($teachingPost($base . 'confirm/', $confirm));
if (
    $saved['version'] !== $context['version'] + 1 ||
    $decode($teachingPost($base . 'confirm/', $confirm)) !== $saved
) {
    throw new RuntimeException('Paid revision lost the exact original receipt.');
}
$owner = $p->p->f->sap->sap->aid;
$owner->asOwner();
$summary = $decode($read('/portal/api/pell-awards/' . $query));
if (
    $summary['summary']['status'] !== 'paid_revision_pending' ||
    $summary['summary']['revision_target_minor'] !== 319750 || isset($summary['definition'])
) {
    throw new RuntimeException('Paid revision owner summary exposed private facts or lost the pending target.');
}
if (
    $read($base . 'context/' . $query)->getStatusCode() !== 403 ||
    $teachingPost($base . 'review/', $input)->getStatusCode() !== 403 ||
    $teachingPost($base . 'confirm/', $confirm)->getStatusCode() !== 403
) {
    throw new RuntimeException('Student owner acquired staff paid-revision authority.');
}
$sis->access->actor = \Domain\Shared\ValueObject\EntityId::generate();
if ($read('/portal/api/pell-awards/' . $query)->getStatusCode() !== 403) {
    throw new RuntimeException('Paid revision owner isolation failed.');
}
