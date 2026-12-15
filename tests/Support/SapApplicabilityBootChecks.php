<?php

declare(strict_types=1);

$decode = static function ($response): array {
    if (
        $response->getStatusCode() !== 200 ||
        !str_contains($response->getHeaderLine('Cache-Control'), 'no-store') || $response->hasHeader('phpdebugbar-id')
    ) {
        throw new RuntimeException('The private SAP applicability route failed.');
    }
    return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
};
$sap = $applicabilityFixture->f->sap;
$base = '/sis/sap-assessments/';
$context = ['student_id' => $sap->aid->student->value, 'pursuit_id' => $sap->pursuit->value,
    'term_id' => $sis->term->value];
$read = static fn(string $path, array $query) => $app->router->match($get->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid' . $base . $path
))->withQueryParams($query));
$cohorts = $decode($read('choices/', ['kind' => 'cohorts']));
if ($cohorts['items'][0]['code'] !== $applicabilityCohort['code']) {
    throw new RuntimeException('The cohort selector did not use the actual academic-year label.');
}
$loads = $decode($read('load-choices/', $context));
if (
    ($loads['scope'] ?? null) !== $context ||
    $loads['items'][0]['id'] !== $applicabilityLoad->value ||
    str_contains(json_encode($loads, JSON_THROW_ON_ERROR), 'sources')
) {
    throw new RuntimeException('The load selector exposed private evidence or lost its exact choice.');
}
$revision = $applicabilityFixture->f->scheduleInput + ['id' => $applicabilityFixture->f->schedule->value,
    'version' => 1, 'reason' => 'Fictional category applicability publication.'];
$revision['entries'][0] += ['categories_enabled' => true, 'cohort_year_id' => $applicabilityCohort['id'],
    'load_code' => 'FULL'];
$review = $decode($teachingPost($base . 'review/', $revision));
$decode($teachingPost($base . 'confirm/', $revision + ['operation_id' => $review['operation_id'],
    'review_token' => $review['review_token']]));
$match = $decode($teachingPost($base . 'policy-match/', $context + ['load_id' => $applicabilityLoad->value]));
$data = $sap->assessment() + $context + ['id' => null, 'version' => 0,
    'selection_mode' => 'automatic', 'selection_hash' => $match['selection_hash'],
    'load_id' => $applicabilityLoad->value, 'reason' => 'Fictional actual category assessment.'];
$data['policy_version'] = 2;
$review = $decode($teachingPost($base . 'review/', $data));
$saved = $decode($teachingPost($base . 'confirm/', array_replace($data, ['id' => $review['proposal']['id'],
    'operation_id' => $review['operation_id'], 'review_token' => $review['review_token']])));
$applicabilityFixture->grantLoad(false);
if (
    $read('load-choices/', $context)->getStatusCode() !== 403 ||
    $teachingPost($base . 'policy-match/', $context + ['load_id' => $applicabilityLoad->value])->getStatusCode() !== 403
) {
    throw new RuntimeException('A revoked SQL load duty was ignored.');
}
$sap->aid->asOwner();
$owner = $decode($app->router->match($get->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid/portal/api/sap-assessments/' . $saved['id'] . '/'
))));
$json = json_encode($owner, JSON_THROW_ON_ERROR);
if (
    ($owner['current']['selection']['categories']['load']['code'] ?? null) !== 'FULL' ||
    str_contains($json, 'event_id') || str_contains($json, '"sources":') || str_contains($json, 'position') ||
    $read('load-choices/', $context)->getStatusCode() !== 403
) {
    throw new RuntimeException('The owner category boundary failed.');
}
