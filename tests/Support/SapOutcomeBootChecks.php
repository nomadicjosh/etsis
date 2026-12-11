<?php

declare(strict_types=1);

$outcomeDecode = static function ($response): array {
    if (
        $response->getStatusCode() !== 200 || !str_contains(
            $response->getHeaderLine('Cache-Control'),
            'no-store'
        ) || $response->hasHeader('phpdebugbar-id')
    ) {
        throw new RuntimeException('SAP outcome route privacy or bindings failed.');
    }
    return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
};
$outcomeRead = static function (string $path) use ($app, $get) {
    $uri = new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $path);
    parse_str($uri->getQuery(), $query);
    return $app->router->match($get->withUri($uri)->withQueryParams($query));
};
$student = $outcomeFixture->sap->aid->student->value;
$base = '/sis/sap-outcomes/';
$outcomeDecode($outcomeRead($base . '?student_id=' . $student));
$policyInput = $outcomeFixture->sap->input;
unset($policyInput['outcomes']);
$policyInput += ['id' => $outcomeFixture->sap->policy->value, 'version' => 2, 'outcomes_enabled' => true,
    'warnings_allowed' => true, 'student_instructions' => 'Fictional updated future publication instructions.',
    'reason' => 'FICTIONAL.PRIVATE.POLICY.REASON'];
$policyReview = $outcomeDecode($teachingPost('/sis/sap-assessments/review/', $policyInput));
$outcomeDecode($teachingPost('/sis/sap-assessments/confirm/', $policyInput + [
    'operation_id' => $policyReview['operation_id'], 'review_token' => $policyReview['review_token']]));
$input = $outcomeFixture->decision() + ['id' => null, 'version' => 0,
     'student_id' => $student, 'reason' => 'FICTIONAL.PRIVATE.REASON'];
$without = $get->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $base . 'review/'))
    ->withMethod('POST')->withParsedBody($input);
if ($app->router->match($without)->getStatusCode() !== 403) {
    throw new RuntimeException('SAP outcomes lost CSRF.');
}
$review = $outcomeDecode($teachingPost($base . 'review/', $input));
$saved = $outcomeDecode($teachingPost($base . 'confirm/', array_replace($input, [
    'id' => $review['proposal']['id'], 'operation_id' => $review['operation_id'],
         'review_token' => $review['review_token']])));
$outcomeDecode($outcomeRead($base . $saved['id'] . '/'));
$notice = $review['proposal']['definition']['notice_id'];
foreach (
    [
    ['kind' => 'delivery', 'channel' => 'email', 'reference' => 'FICTIONAL.PRIVATE.DELIVERY', 'matches_notice' => true],
    ['kind' => 'delivery_voided', 'receipt_version' => 2],
    ] as $offset => $action
) {
    $delivery = $action + ['id' => $saved['id'], 'version' => $offset + 1, 'student_id' => $student,
        'notice_id' => $notice, 'occurred_on' => '2026-12-21', 'reason' => 'FICTIONAL.PRIVATE.DELIVERY.REASON'];
    $deliveryReview = $outcomeDecode($teachingPost($base . 'review/', $delivery));
    $outcomeDecode($teachingPost($base . 'confirm/', $delivery + [
        'operation_id' => $deliveryReview['operation_id'], 'review_token' => $deliveryReview['review_token']]));
}
$outcomeFixture->sap->aid->asOwner();
$ownerBase = '/portal/api/sap-outcomes/';
$owner = $outcomeDecode($outcomeRead($ownerBase . $saved['id'] . '/'));
if (str_contains(json_encode($owner, JSON_THROW_ON_ERROR), 'PRIVATE') || isset($owner['state'])) {
    throw new RuntimeException('Owner SAP notices exposed staff facts.');
}
$outcomeDecode($outcomeRead($ownerBase . '?student_id=' . $student));
$input = ['id' => $saved['id'], 'version' => 3, 'student_id' => $student, 'kind' => 'acknowledgment',
    'notice_id' => $owner['summary']['notice_id'], 'reason' => 'Fictional student acknowledgment.'];
$without = $without->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $ownerBase . 'review/'))
    ->withParsedBody($input);
if ($app->router->match($without)->getStatusCode() !== 403) {
    throw new RuntimeException('Owner acknowledgment lost CSRF.');
}
$review = $outcomeDecode($teachingPost($ownerBase . 'review/', $input));
$outcomeDecode($teachingPost($ownerBase . 'confirm/', $input + ['operation_id' => $review['operation_id'],
     'review_token' => $review['review_token']]));
$outcomeFixture->sap->aid->g->sis->access->actor = \Domain\Shared\ValueObject\EntityId::generate();
if ($outcomeRead($ownerBase . $saved['id'] . '/')->getStatusCode() !== 403) {
    throw new RuntimeException('Another owner read the outcome.');
}
$outcomeFixture->sap->aid->asStaff();
$p = $sis->sql->one('sis_access_permissions', ['name' => \Domain\Aid\Service\SapOutcomeService::DECIDE]);
$outcomeFixture->sap->aid->g->roles->assign(
    \Domain\Access\Enum\GrantKind::UserPermission,
    $sis->access->actor,
    new \Domain\Shared\ValueObject\EntityId($p['id']),
    false
);
$input = $outcomeFixture->decision() + ['id' => $saved['id'],
     'version' => 4, 'student_id' => $student, 'reason' => 'Fictional revoked duty.'];
if ($teachingPost($base . 'review/', $input)->getStatusCode() !== 403) {
    throw new RuntimeException('Outcome mutation ignored SQL duty revocation.');
}

$command = 'sis:projections:sap';
$console = $kernel->all()[$command]->getApplication();
$autoExit = $console->isAutoExitEnabled();
$console->setAutoExit(false);
$mode = \Application\Provider\MaintenanceServiceProvider::mode($app);
$recover = static function (array $flags, int $exit, string $status) use ($kernel, $command): void {
    $out = new \Symfony\Component\Console\Output\BufferedOutput();
    $input = new \Symfony\Component\Console\Input\ArrayInput($flags + ['command' => $command, '--json' => true]);
    if (
        $kernel->handle($input, $out) !== $exit ||
        json_decode($out->fetch(), true, flags: JSON_THROW_ON_ERROR) !== ['status' => $status]
    ) {
        throw new RuntimeException('SAP recovery returned an unexpected status.');
    }
};
$assessment = $outcomeFixture->assessment->value;
$journal = \EventStoreFixture::historyDigest($sis->sql);
$sis->sql->execute('DELETE FROM sis_sap_assessments WHERE id = ?', [$assessment]);
$sis->sql->execute('DELETE FROM sis_sap_outcomes WHERE id = ?', [$saved['id']]);
try {
    $assessmentScope = ['--assessment' => $assessment];
    $outcomeScope = ['--outcome' => $saved['id']];
    $recover($assessmentScope + $outcomeScope, 2, 'invalid_input');
    foreach ([$assessmentScope, $outcomeScope] as $scope) {
        $recover($scope, 3, 'needs_reconciliation');
        $recover($scope + ['--apply' => true], 1, 'maintenance_required');
    }
    $mode->down();
    foreach ([$assessmentScope, $outcomeScope] as $scope) {
        $recover($scope + ['--apply' => true], 0, 'applied');
        $recover($scope, 0, 'ready');
    }
} finally {
    $mode->up();
    $console->setAutoExit($autoExit);
}
if ($journal !== \EventStoreFixture::historyDigest($sis->sql)) {
    throw new RuntimeException('SAP recovery changed accepted journal records.');
}
