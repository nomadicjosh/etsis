<?php

declare(strict_types=1);

$decode = static function ($response): array {
    if (
        $response->getStatusCode() !== 200 ||
        !str_contains($response->getHeaderLine('Cache-Control'), 'no-store') ||
        $response->hasHeader('phpdebugbar-id')
    ) {
        throw new RuntimeException('Release-year route privacy or provider binding failed.');
    }
    return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
};
$read = static function (string $path) use ($app, $get) {
    $uri = new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $path);
    parse_str($uri->getQuery(), $query);
    return $app->router->match($get->withUri($uri)->withQueryParams($query));
};
$a = $releaseFixture->f;
$student = $a->sap->sap->aid->student->value;
$base = '/sis/aid-eligibility/';
$index = $decode($read($base . '?student_id=' . $student));
if ($index['years'] !== [2027, 2026] || $index['calculation_years'] !== [2026]) {
    throw new RuntimeException('Review and calculation years were not independently qualified.');
}
foreach (['pursuits', 'terms', 'isir'] as $kind) {
    $choices = $decode($read($base . 'choices/?' . http_build_query([
        'student_id' => $student, 'kind' => $kind, 'year' => 2027,
    ])));
    if ($choices['items'] === []) {
        throw new RuntimeException('Genuine release-year choices were unavailable.');
    }
}
$definition = $releaseFixture->input();
$context = $decode($read($base . 'context/?' . http_build_query([
    'student_id' => $student, 'year' => 2027, 'pursuit_id' => $definition['pursuit_id'],
    'period_id' => $definition['period_id'], 'source_id' => $definition['source_id'],
])));
if (
    $context['capabilities']['calculations_available'] || isset($context['scheduled_source']) ||
    $context['rules']['year'] !== 2027 || $context['pell_rules']['year'] !== 2027
) {
    throw new RuntimeException('Release-year context enabled an unqualified calculation.');
}
$input = array_diff_key($definition, ['findings' => true, 'pell_review' => true]) + [
    'include_pell' => true, 'pell_leu' => '100', 'pell_outcome' => 'clear', 'pell_qualified' => true,
    'include_pell_costs' => false, 'include_scheduled' => false,
    'include_pell_term' => false, 'include_pell_payment' => false,
    'id' => null, 'version' => 0, 'student_id' => $student, 'reason' => 'FICTIONAL.PRIVATE.2728.REVIEW',
];
foreach ([$definition['findings'], $definition['pell_review']['findings']] as $findings) {
    foreach ($findings as $code => $finding) {
        $input[$code . '_status'] = $finding['status'];
        $input[$code . '_date'] = $finding['reviewed_on'];
        $input[$code . '_reference'] = $finding['reference'];
    }
}
foreach (['review/', 'confirm/'] as $endpoint) {
    $without = $get->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $base . $endpoint))
        ->withMethod('POST')->withParsedBody($input);
    if ($app->router->match($without)->getStatusCode() !== 403) {
        throw new RuntimeException('Release-year mutations lost CSRF protection.');
    }
}
$money = [$sis->sql->rows('sis_student_accounts'), $sis->sql->rows('sis_journals'),
    $sis->sql->rows('sis_pell_awards')];
$proposal = $decode($teachingPost($base . 'review/', $input));
$confirm = array_replace($input, ['id' => $proposal['proposal']['id'],
    'operation_id' => $proposal['operation_id'], 'review_token' => $proposal['review_token']]);
$saved = $decode($teachingPost($base . 'confirm/', $confirm));
$events = $sis->sql->rows('sis_history_events');
if (
    $saved !== $decode($teachingPost($base . 'confirm/', $confirm)) ||
    $events !== $sis->sql->rows('sis_history_events') ||
    $money !== [$sis->sql->rows('sis_student_accounts'), $sis->sql->rows('sis_journals'),
        $sis->sql->rows('sis_pell_awards')]
) {
    throw new RuntimeException('Release-year evidence changed money or duplicated its operation.');
}
$staff = $decode($read($base . $saved['id'] . '/?version=1'));
if (
    $staff['summary']['year'] !== 2027 || $staff['summary']['pell_outcome'] !== 'clear' ||
    !$staff['sources_current']
) {
    throw new RuntimeException('The retained release-year review was not current.');
}
foreach (['sis:aid:costs:read', 'sis:finance:read', 'sis:aid:costs:assign'] as $duty) {
    $p = $sis->sql->one('sis_access_permissions', ['name' => $duty]);
    $a->sap->sap->aid->g->roles->assign(
        \Domain\Access\Enum\GrantKind::UserPermission,
        $sis->access->actor,
        new \Domain\Shared\ValueObject\EntityId($p['id']),
        true
    );
}
$costInput = array_replace($input, [
    'id' => $saved['id'], 'version' => 1, 'include_pell_costs' => true,
    'pell_cost_scope' => 'ordinary_at_least_half_time', 'pell_cost_method' => 'total_lesser_fraction',
    'pell_cost_calendar' => 'semester',
    'pell_cost_year_hours' => '24', 'pell_cost_period_hours' => '12',
    'pell_cost_year_weeks' => 30, 'pell_cost_period_weeks' => 15,
    'pell_cost_reference' => 'FICTIONAL.PRIVATE.2728.COST', 'pell_cost_qualified' => true,
]);
foreach (\Domain\Aid\ValueObject\AttendanceCosts::COMPONENTS as $code) {
    $costInput['pell_cost_' . $code] = match ($code) {
        'tuition' => 900000, 'housing' => 100000, 'food' => 50000, default => 0,
    };
}
$costProposal = $decode($teachingPost($base . 'review/', $costInput));
$decode($teachingPost($base . 'confirm/', array_replace($costInput, [
    'operation_id' => $costProposal['operation_id'], 'review_token' => $costProposal['review_token'],
])));
$costView = $decode($read($base . $saved['id'] . '/'));
if (
    $costView['definition']['pell_review']['cost_review']['result']['annual_display_minor'] !== 2100000 ||
    $costView['definition']['pell_review']['cost_review']['edition'] !==
        \Domain\Aid\ValueObject\PellCosts::catalog(2027)['edition'] ||
    $costView['definition']['pell_review']['scheduled_review'] !== null ||
    $money !== [$sis->sql->rows('sis_student_accounts'), $sis->sql->rows('sis_journals'),
        $sis->sql->rows('sis_pell_awards')]
) {
    throw new RuntimeException('The release-year cost route changed its rules, result or money.');
}
$lessInput = array_replace($costInput, [
    'version' => 2, 'pell_cost_scope' => \Domain\Aid\ValueObject\PellLessThanHalfCosts::SCOPE,
    'pell_lth_include_living' => true, 'pell_lth_observed_on' => '2027-08-01',
    'pell_lth_prior_total' => 6, 'pell_lth_prior_consecutive' => 3,
    'pell_lth_reference' => 'FICTIONAL.PRIVATE.HTTP.ALLOWANCE.HISTORY', 'pell_lth_qualified' => true,
]);
$lessProposal = $decode($teachingPost($base . 'review/', $lessInput));
$lessSaved = $decode($teachingPost($base . 'confirm/', array_replace($lessInput, [
    'operation_id' => $lessProposal['operation_id'], 'review_token' => $lessProposal['review_token'],
])));
$lessView = $decode($read($base . $saved['id'] . '/'));
if (
    $lessSaved['version'] !== 3 ||
    $lessView['definition']['pell_review']['cost_review']['result']['housing_food']['total_after_thirds'] !== 9 ||
    $lessView['definition']['pell_review']['cost_review']['result']['housing_food']['consecutive_after_thirds'] !== 6 ||
    $decode($read($base . $saved['id'] . '/?version=2'))['definition'] !== $costView['definition']
) {
    throw new RuntimeException('The actual less-than-half-time route changed its limits or earlier facts.');
}
$separateInput = array_replace($lessInput, [
    'version' => 3, 'pell_cost_method' => 'separate_hours_weeks',
    'pell_cost_period_hours' => '18', 'pell_cost_period_weeks' => 20,
    'pell_separate_licensing' => null, 'pell_separate_qualified' => true,
]);
$unqualified = $teachingPost($base . 'review/', array_replace($separateInput, ['pell_separate_qualified' => false]));
if ($unqualified->getStatusCode() !== 422) {
    throw new RuntimeException('An unqualified separate proration reached confirmation.');
}
$separateProposal = $decode($teachingPost($base . 'review/', $separateInput));
$separateSaved = $decode($teachingPost($base . 'confirm/', array_replace($separateInput, [
    'operation_id' => $separateProposal['operation_id'], 'review_token' => $separateProposal['review_token'],
])));
$separateView = $decode($read($base . $saved['id'] . '/'));
if (
    $separateSaved['version'] !== 4 ||
    $separateView['definition']['pell_review']['cost_review']['result']['annual_display_minor'] !== 1425000 ||
    $separateView['definition']['pell_review']['cost_review']['result']['groups']['hours']['annual_numerator'] !==
        '1200000' ||
    $decode($read($base . $saved['id'] . '/?version=3'))['definition'] !== $lessView['definition'] ||
    $money !== [$sis->sql->rows('sis_student_accounts'), $sis->sql->rows('sis_journals'),
        $sis->sql->rows('sis_pell_awards')]
) {
    throw new RuntimeException('Separate proration lost exact group costs, prior facts or financial separation.');
}
$a->sap->sap->aid->asOwner();
$owner = $decode($read('/portal/api/aid-eligibility/' . $saved['id'] . '/'));
if (
    isset($owner['definition']) || str_contains(json_encode($owner, JSON_THROW_ON_ERROR), 'PRIVATE') ||
    str_contains(json_encode($owner, JSON_THROW_ON_ERROR), 'leu_milli') ||
    $owner['summary']['year'] !== 2027 || $owner['pell_cost']['annual_display_minor'] !== 1425000 ||
    str_contains(json_encode($owner, JSON_THROW_ON_ERROR), 'rules_reviewed_on') ||
    str_contains(json_encode($owner, JSON_THROW_ON_ERROR), 'prior_total_thirds') ||
    str_contains(json_encode($owner, JSON_THROW_ON_ERROR), 'licensing_basis') ||
    str_contains(json_encode($owner, JSON_THROW_ON_ERROR), 'groups')
) {
    throw new RuntimeException('Release-year owner data exposed private evidence.');
}
$sis->access->actor = \Domain\Shared\ValueObject\EntityId::generate();
if ($read('/portal/api/aid-eligibility/' . $saved['id'] . '/')->getStatusCode() !== 403) {
    throw new RuntimeException('Another signed-in user could read a release-year review.');
}
