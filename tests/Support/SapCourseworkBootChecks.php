<?php

declare(strict_types=1);

$workDecode = static function ($response): array {
    if (
        $response->getStatusCode() !== 200 ||
        !str_contains($response->getHeaderLine('Cache-Control'), 'no-store') || $response->hasHeader('phpdebugbar-id')
    ) {
        throw new RuntimeException('SAP coursework provider/privacy check failed.');
    }
    return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
};
$base = '/sis/sap-assessments/';
$context = $courseworkFixture->context() + ['student_id' => $courseworkFixture->sap->aid->student->value];
$without = $get->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $base . 'coursework/'))
    ->withMethod('POST')->withParsedBody($context);
if ($app->router->match($without)->getStatusCode() !== 403) {
    throw new RuntimeException('Source calculation lost CSRF.');
}
$e = $workDecode($teachingPost($base . 'coursework/', $context));
if (
    ($e['scope'] ?? null) !== ['student_id' => $context['student_id']] + $context ||
    $e['totals']['gpa_milli'] !== 4000 || count($e['rows']) !== 1
) {
    throw new RuntimeException('Actual registered coursework was not calculated.');
}
$courseworkFixture->sap->save(null, 0, null, [
    'record_kind' => 'schedule', 'name' => 'Fictional source calculation schedule',
    'program_id' => $courseworkFixture->sap->input['program_id'], 'active' => true, 'entries' => [[
        'from' => '2026-01-01', 'through' => null,
        'policy_id' => $courseworkFixture->sap->policy->value, 'policy_version' => 2,
    ]],
]);
$match = $workDecode($teachingPost($base . 'policy-match/', $context));
$selectionScope = [
    'student_id' => $context['student_id'],
    'pursuit_id' => $context['pursuit_id'],
    'term_id' => $context['term_id'],
];
if (($match['scope'] ?? null) !== $selectionScope + ['load_id' => null]) {
    throw new RuntimeException('Policy match did not retain the selected pursuit and period.');
}
$selected = $context + ['selection_mode' => 'automatic', 'selection_hash' => $match['selection_hash']];
$workDecode($teachingPost($base . 'coursework/', $selected));
$selected['selection_hash'] = str_repeat('0', 64);
if ($teachingPost($base . 'coursework/', $selected)->getStatusCode() !== 409) {
    throw new RuntimeException('The coursework HTTP route discarded the policy selection proof.');
}
$data = $courseworkFixture->assessment() + ['student_id' => $context['student_id'], 'id' => null, 'version' => 0,
    'reason' => 'FICTIONAL.PRIVATE.COURSEWORK.REVIEW'];
$r = $workDecode($teachingPost($base . 'review/', $data));
$saved = $workDecode($teachingPost($base . 'confirm/', array_replace($data, [
    'id' => $r['proposal']['id'], 'operation_id' => $r['operation_id'], 'review_token' => $r['review_token'],
])));
$policy = $courseworkFixture->sap->input;
unset($policy['coursework'], $policy['outcomes']);
$policy += ['id' => $courseworkFixture->sap->policy->value, 'version' => 2,
    'coursework_enabled' => true, 'repeat_completed' => 'all_eligible', 'repeat_gpa' => 'all_eligible',
    'withdrawal_gpa' => 'published', 'reason' => 'Fictional revised recorded coursework policy.'];
$r = $workDecode($teachingPost($base . 'review/', $policy));
$workDecode($teachingPost($base . 'confirm/', $policy + ['operation_id' => $r['operation_id'],
    'review_token' => $r['review_token']]));
$permission = $sis->sql->one('sis_access_permissions', ['name' => \Domain\Aid\Service\SapAssessmentService::EVALUATE]);
$courseworkFixture->sap->aid->g->roles->assign(
    \Domain\Access\Enum\GrantKind::UserPermission,
    $sis->access->actor,
    new \Domain\Shared\ValueObject\EntityId($permission['id']),
    false
);
if ($teachingPost($base . 'coursework/', $context)->getStatusCode() !== 403) {
    throw new RuntimeException('Source calculation ignored actual SQL duty revocation.');
}
$courseworkFixture->sap->aid->asOwner();
$owner = $workDecode($app->router->match($get->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid/portal/api/sap-assessments/' . $saved['id'] . '/'
))));
$encoded = json_encode($owner, JSON_THROW_ON_ERROR);
if (str_contains($encoded, 'source_hash') || str_contains($encoded, 'PRIVATE') || str_contains($encoded, 'scale_id')) {
    throw new RuntimeException('Owner SAP measurements exposed source internals.');
}
if ($teachingPost($base . 'coursework/', $context)->getStatusCode() !== 403) {
    throw new RuntimeException('An owner invoked the staff source calculator.');
}
$sis->access->actor = \Domain\Shared\ValueObject\EntityId::generate();
if (
    $app->router->match($get->withUri(new \Laminas\Diactoros\Uri(
        'https://campus.example.invalid/portal/api/sap-assessments/' . $saved['id'] . '/'
    )))->getStatusCode() !== 403
) {
    throw new RuntimeException('Another owner read calculated SAP measurements.');
}
