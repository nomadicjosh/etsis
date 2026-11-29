<?php

declare(strict_types=1);

$decode = static function ($response): array {
    if (
        $response->getStatusCode() !== 200 ||
        !str_contains($response->getHeaderLine('Cache-Control'), 'no-store') || $response->hasHeader('phpdebugbar-id')
    ) {
        throw new RuntimeException('The private academic-year SAP route failed.');
    }
    return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
};
$sap = $academicYearsFixture->sap;
$base = '/sis/sap-assessments/';
$policy = $sap->input;
unset($policy['academic_years'], $policy['outcomes']);
$policy += ['id' => $sap->policy->value, 'version' => 2, 'academic_years_enabled' => true,
    'program_years' => 'over_two', 'second_year_basis' => 'graduation_consistent',
    'second_year_gpa_milli' => 1800, 'reason' => 'Fictional reviewed qualitative rule.'];
$review = $decode($teachingPost($base . 'review/', $policy));
$decode($teachingPost($base . 'confirm/', $policy + ['operation_id' => $review['operation_id'],
    'review_token' => $review['review_token']]));
$input = $academicYearsFixture->assessment();
unset($input['academic_year_review']);
$input['policy_version'] = 3;
$input['gpa_milli'] = 1799;
$input += ['student_id' => $sap->aid->student->value, 'id' => null, 'version' => 0,
    'academic_year_review_enabled' => true, 'academic_year_stage' => 'second_year_end_or_later',
    'academic_year_reference' => 'FICTIONAL.PRIVATE.YEAR.HTTP', 'academic_year_confirmed' => true,
    'reason' => 'Fictional actual academic-year review.'];
$without = $get->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $base . 'review/'))
    ->withMethod('POST')->withParsedBody($input);
if ($app->router->match($without)->getStatusCode() !== 403) {
    throw new RuntimeException('The academic-year mutation lost CSRF protection.');
}
$review = $decode($teachingPost($base . 'review/', $input));
if ($review['proposal']['definition']['result']['gpa_met'] !== false) {
    throw new RuntimeException('The retained second-year threshold did not affect the actual GPA result.');
}
$confirm = array_replace($input, ['id' => $review['proposal']['id'],
    'operation_id' => $review['operation_id'], 'review_token' => $review['review_token']]);
if (
    $teachingPost($base . 'confirm/', array_replace($confirm, ['academic_year_stage' =>
    'before_second_year_end']))->getStatusCode() !== 422
) {
    throw new RuntimeException('An edited year stage accepted an earlier proof.');
}
$saved = $decode($teachingPost($base . 'confirm/', $confirm));
$permission = $sis->sql->one('sis_access_permissions', ['name' => \Domain\Aid\Service\SapAssessmentService::EVALUATE]);
$sap->aid->g->roles->assign(
    \Domain\Access\Enum\GrantKind::UserPermission,
    $sis->access->actor,
    new \Domain\Shared\ValueObject\EntityId($permission['id']),
    false
);
if ($teachingPost($base . 'confirm/', $confirm)->getStatusCode() !== 403) {
    throw new RuntimeException('A repeated academic-year confirmation ignored SQL duty revocation.');
}
$sap->aid->asOwner();
$owner = $decode($app->router->match($get->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid/portal/api/sap-assessments/' . $saved['id'] . '/'
))));
$json = json_encode($owner, JSON_THROW_ON_ERROR);
if (
    $owner['current']['result']['academic_years']['second_year_met'] !== false ||
    str_contains($json, 'PRIVATE') || str_contains($json, 'calendar_reviewed') || str_contains($json, 'event_id') ||
    $teachingPost($base . 'review/', $input)->getStatusCode() !== 403
) {
    throw new RuntimeException('The owner academic-year privacy boundary failed.');
}
