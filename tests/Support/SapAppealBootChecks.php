<?php

declare(strict_types=1);

$appealDecode = static function ($response): array {
    if (
        $response->getStatusCode() !== 200 || !str_contains(
            $response->getHeaderLine('Cache-Control'),
            'no-store'
        ) || $response->hasHeader('phpdebugbar-id')
    ) {
        throw new RuntimeException('SAP appeal route privacy or bindings failed.');
    }
    return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
};
$appealRead = static function (string $path) use ($app, $get) {
    $uri = new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $path);
    parse_str($uri->getQuery(), $query);
    return $app->router->match($get->withUri($uri)->withQueryParams($query));
};
$appealPost = static function (string $base, array $data) use ($teachingPost, $appealDecode): array {
    $r = $appealDecode($teachingPost($base . 'review/', $data));
    return $appealDecode($teachingPost(
        $base . 'confirm/',
        $data + ['operation_id' => $r['operation_id'],
        'review_token' => $r['review_token']]
    ));
};
$staffBase = '/sis/sap-outcomes/';
$ownerBase = '/portal/api/sap-outcomes/';
$caseId = $appealFixture->id->value;
$student = $appealFixture->outcomes->sap->aid->student->value;
$policy = $appealFixture->outcomes->sap->input;
unset($policy['outcomes']);
$policy += ['id' => $appealFixture->outcomes->sap->policy->value, 'version' => 3,
    'outcomes_enabled' => true,
        'warnings_allowed' => true,
        'student_instructions' => 'Fictional revised policy guidance.',
    'appeals_configured' => true, 'appeals_enabled' => true, 'allow_plans' => true, 'appeal_days' => 30,
    'reason' => 'Fictional published appeal rules.'];
$appealPost('/sis/sap-assessments/', $policy);
$appealFixture->outcomes->sap->aid->asOwner();
$r = $appealDecode($appealRead($ownerBase . $caseId . '/'));
$data = ['id' => $caseId, 'version' => 1, 'student_id' => $student, 'kind' => 'appeal_submitted',
    'notice_id' => $r['summary']['notice_id'],
        'purpose' => 'reconsideration',
        'why_failed' => 'FICTIONAL.PRIVATE.STATEMENT',
    'what_changed' => 'FICTIONAL.PRIVATE.CHANGE', 'reason' => 'Fictional student request.'];
$without = $get
    ->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $ownerBase . 'review/'))
    ->withMethod('POST')
    ->withParsedBody($data);
if ($app->router->match($without)->getStatusCode() !== 403) {
    throw new RuntimeException('Appeal submission lost CSRF.');
}
$appealPost($ownerBase, $data);
$appealFixture->outcomes->sap->aid->asStaff();
$r = $appealDecode($appealRead($staffBase . $caseId . '/'));
if (!isset($r['summary']['appeal']['why_failed'])) {
    throw new RuntimeException('Authorized appeal review lacks its submission.');
}
$data = $appealFixture->review(true);
$plan = $data['plan'];
unset($data['plan']);
$data += ['id' => $caseId, 'version' => 2, 'student_id' => $student, 'reason' => 'FICTIONAL.PRIVATE.REVIEW.REASON',
    'plan_terms' => $plan['terms'], 'finish_on' => $plan['finish_on'], 'finish_kind' => $plan['finish_kind']];
$appealPost($staffBase, $data);
$permission = $sis->sql->one('sis_access_permissions', ['name' => \Domain\Aid\Service\SapOutcomeService::APPEAL]);
$appealFixture->outcomes->sap->aid->g->roles->assign(
    \Domain\Access\Enum\GrantKind::UserPermission,
    $sis->access->actor,
    new \Domain\Shared\ValueObject\EntityId($permission['id']),
    false
);
$r = $appealDecode($appealRead($staffBase . $caseId . '/'));
if (str_contains(json_encode($r, JSON_THROW_ON_ERROR), 'PRIVATE.STATEMENT')) {
    throw new RuntimeException('SAP read duty exposed private appeal statements.');
}
if ($teachingPost($staffBase . 'review/', array_replace($data, ['version' => 3]))->getStatusCode() !== 403) {
    throw new RuntimeException('Appeal decision ignored SQL revocation.');
}
$appealFixture->outcomes->sap->aid->asOwner();
$r = $appealDecode($appealRead($ownerBase . $caseId . '/'));
$ownerJson = json_encode($r, JSON_THROW_ON_ERROR);
if (str_contains($ownerJson, 'PRIVATE.REVIEW') || isset($r['state'])) {
    throw new RuntimeException('Owner appeal view exposed reviewer facts.');
}
$data = ['id' => $caseId,
    'version' => 3,
    'student_id' => $student,
    'kind' => 'plan_agreed',
    'appeal_id' => $r['summary']['appeal']['id'],
    'notice_id' => $r['summary']['notice_id'],
        'accept' => true,
        'reason' => 'Fictional actual student plan agreement.'];
$appealPost($ownerBase, $data);
$r = $appealDecode($appealRead($ownerBase . $caseId . '/'));
if ($r['summary']['outcome'] !== 'probation' || $r['summary']['plan']['status'] !== 'active') {
    throw new RuntimeException('Actual agreement did not activate its finite plan.');
}
$sis->access->actor = \Domain\Shared\ValueObject\EntityId::generate();
if ($appealRead($ownerBase . $caseId . '/')->getStatusCode() !== 403) {
    throw new RuntimeException('Another owner read appeal data.');
}
