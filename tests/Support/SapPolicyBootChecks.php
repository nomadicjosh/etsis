<?php

declare(strict_types=1);

$decode = static function ($response): array {
    if (
        $response->getStatusCode() !== 200 ||
        !str_contains($response->getHeaderLine('Cache-Control'), 'no-store') || $response->hasHeader('phpdebugbar-id')
    ) {
        throw new RuntimeException('SAP policy provider/privacy check failed.');
    }
    return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
};
$base = '/sis/sap-assessments/';
$sap = $policyFixture->sap;
$program = $sap->input['program_id'];
$uri = new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $base . 'schedule/?program_id=' . $program);
$read = $get->withUri($uri)->withQueryParams(['program_id' => $program]);
$schedule = $decode($app->router->match($read));
if ($schedule['version'] !== 1 || $schedule['definition']['entries'][0]['policy']['version'] !== 2) {
    throw new RuntimeException('The registered schedule route lost its exact policy publication.');
}
$context = ['student_id' => $sap->aid->student->value, 'pursuit_id' => $sap->pursuit->value,
    'term_id' => $sis->term->value];
$without = $get->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $base . 'policy-match/'))
    ->withMethod('POST')->withParsedBody($context);
if ($app->router->match($without)->getStatusCode() !== 403) {
    throw new RuntimeException('Policy matching lost CSRF protection.');
}
$match = $decode($teachingPost($base . 'policy-match/', $context));
$data = $sap->assessment() + ['student_id' => $context['student_id'], 'id' => null, 'version' => 0,
    'reason' => 'FICTIONAL.PRIVATE.POLICY.REVIEW', 'selection_mode' => 'automatic',
    'selection_hash' => $match['selection_hash']];
$data['policy_version'] = 2;
$r = $decode($teachingPost($base . 'review/', $data));
$saved = $decode($teachingPost($base . 'confirm/', array_replace($data, [
    'id' => $r['proposal']['id'], 'operation_id' => $r['operation_id'], 'review_token' => $r['review_token'],
])));
$revision = $policyFixture->scheduleInput + ['id' => $policyFixture->schedule->value,
    'version' => 1, 'reason' => 'Fictional schedule revision.'];
$revision['name'] = 'Fictional revised program schedule';
$r = $decode($teachingPost($base . 'review/', $revision));
$decode($teachingPost($base . 'confirm/', $revision + ['operation_id' => $r['operation_id'],
    'review_token' => $r['review_token']]));
$policy = $sap->input;
unset($policy['progression'], $policy['outcomes']);
$policy += ['id' => $sap->policy->value, 'version' => 2, 'progression_enabled' => true,
    'progression_basis' => 'completed_milli', 'progression_bands' => $sap->input['progression']['bands'],
    'reason' => 'Fictional completed-credit progression publication.'];
$r = $decode($teachingPost($base . 'review/', $policy));
$decode($teachingPost($base . 'confirm/', $policy + ['operation_id' => $r['operation_id'],
    'review_token' => $r['review_token']]));
$permission = $sis->sql->one('sis_access_permissions', ['name' => \Domain\Aid\Service\SapAssessmentService::EVALUATE]);
$sap->aid->g->roles->assign(
    \Domain\Access\Enum\GrantKind::UserPermission,
    $sis->access->actor,
    new \Domain\Shared\ValueObject\EntityId($permission['id']),
    false
);
if ($teachingPost($base . 'policy-match/', $context)->getStatusCode() !== 403) {
    throw new RuntimeException('Policy matching ignored actual SQL duty revocation.');
}
$sap->aid->asOwner();
$owner = $decode($app->router->match($get->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid/portal/api/sap-assessments/' . $saved['id'] . '/'
))));
$encoded = json_encode($owner, JSON_THROW_ON_ERROR);
if (
    !isset($owner['current']['selection']['window']) || str_contains($encoded, 'PRIVATE') ||
    str_contains($encoded, 'event_id') || str_contains($encoded, 'selection_hash') || str_contains($encoded, 'schedule')
) {
    throw new RuntimeException('The owner SAP selection exposed private publication internals.');
}
if (
    $app->router->match($read)->getStatusCode() !== 403 ||
    $teachingPost($base . 'policy-match/', $context)->getStatusCode() !== 403
) {
    throw new RuntimeException('An owner accessed staff policy matching or schedules.');
}
$sis->access->actor = \Domain\Shared\ValueObject\EntityId::generate();
if (
    $app->router->match($get->withUri(new \Laminas\Diactoros\Uri(
        'https://campus.example.invalid/portal/api/sap-assessments/' . $saved['id'] . '/'
    )))->getStatusCode() !== 403
) {
    throw new RuntimeException('Another owner read a selected SAP assessment.');
}

$command = 'sis:projections:sap';
$console = $kernel->all()[$command]->getApplication();
$autoExit = $console->isAutoExitEnabled();
$console->setAutoExit(false);
$mode = \Application\Provider\MaintenanceServiceProvider::mode($app);
$recover = static function (\Domain\Shared\ValueObject\EntityId $id, bool $apply, int $exit, string $status) use (
    $kernel,
    $command,
): void {
    $out = new \Symfony\Component\Console\Output\BufferedOutput();
    $flags = ['command' => $command, '--assessment' => $id->value, '--json' => true];
    $input = new \Symfony\Component\Console\Input\ArrayInput($apply ? $flags + ['--apply' => true] : $flags);
    if (
        $kernel->handle($input, $out) !== $exit ||
        json_decode($out->fetch(), true, flags: JSON_THROW_ON_ERROR) !== ['status' => $status]
    ) {
        throw new RuntimeException('SAP publication recovery returned an unexpected status.');
    }
};
$journal = \EventStoreFixture::historyDigest($sis->sql);
try {
    foreach ([$sap->policy, $policyFixture->schedule] as $id) {
        $sis->sql->execute('DELETE FROM sis_sap_assessments WHERE id = ?', [$id->value]);
        $recover($id, false, 3, 'needs_reconciliation');
    }
    $mode->down();
    foreach ([$sap->policy, $policyFixture->schedule] as $id) {
        $recover($id, true, 0, 'applied');
        $recover($id, false, 0, 'ready');
    }
} finally {
    $mode->up();
    $console->setAutoExit($autoExit);
}
if ($journal !== \EventStoreFixture::historyDigest($sis->sql)) {
    throw new RuntimeException('SAP publication recovery changed accepted history.');
}
