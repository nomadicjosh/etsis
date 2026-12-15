<?php

declare(strict_types=1);

// Real providers, commands and private/CSRF transport over fictional in-memory records.
$sis->gradeScale([['code' => 'A', 'min_score_milli' => 0, 'max_score_milli' => 100000,
    'points_milli' => 4000, 'passes' => true, 'counts_gpa' => true]]);
$student = $sis->student()->id;
$section = $sis->section(fee: 0, faculty: $sis->access->actor)->id;
$enrollment = $sis->service->register($student, $section)->id;
$grade = $sis->academicCredits()->choices($student, $section, $enrollment)['items'][0]['id'];
$review = $sis->academicCredits()->review(
    $student,
    $section,
    $enrollment,
    new \Domain\Shared\ValueObject\EntityId($grade),
    0
);
$sis->academicCredits()->commit($student, $section, $review['review_token']);
$credit = $sis->sql->one('sis_academic_credits', ['source_id' => $enrollment->value])['id'];
$dates = $app->make(\Domain\AcademicRecord\Service\AcademicDetailsService::class);
$review = $dates->review($student, $section, $enrollment, '2026-07-15', 1, 'Fictional academic evidence.');
$dates->commit($student, $section, $review['review_token']);
$definition = ['dataset' => 'credits', 'columns' => [
    ['field' => 'credit_id', 'label' => 'Credit', 'aggregate' => 'none'],
    ['field' => 'institutional_completed_on', 'label' => 'Completion', 'aggregate' => 'none'],
]];
$unsafe = $post->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid/sis/report-studio/preview/'))
    ->withBody(new \Laminas\Diactoros\Stream('php://temp', 'w+'));
$unsafe->getBody()->write(http_build_query(['_workspace_json' => json_encode(['definition' => $definition])]));
$unsafe->getBody()->rewind();
if ($app->router->match($unsafe)->getStatusCode() !== 403) {
    throw new RuntimeException('Institutional dates bypassed framework CSRF.');
}
$preview = $teachingPost('/sis/report-studio/preview/', ['definition' => $definition, 'offset' => 0]);
$rows = json_decode((string) $preview->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $preview->getStatusCode() !== 200 || ($rows['items'][0]['c1'] ?? null) !== '2026-07-15' ||
    !str_contains($preview->getHeaderLine('Cache-Control'), 'no-store') || $preview->hasHeader('phpdebugbar-id')
) {
    throw new RuntimeException('Actual date writer/report providers lost private projected completion.');
}
$report = \Domain\Shared\ValueObject\EntityId::generate()->value;
$saved = $teachingPost('/sis/report-studio/save/', ['report_id' => $report, 'operation_id' => $report,
    'version' => -1, 'name' => 'Fictional institutional chronology', 'definition' => $definition]);
$run = $teachingPost('/sis/report-studio/' . $report . '/run/', ['offset' => 0]);
$review = json_decode((string) $run->getBody(), true, flags: JSON_THROW_ON_ERROR);
$exportData = ['offset' => 0, 'export_revision' => $review['export_revision']];
$csv = $teachingPost('/sis/report-studio/' . $report . '/export/', $exportData);
if (
    $saved->getStatusCode() !== 201 || $csv->getStatusCode() !== 200 ||
    !str_contains((string) $csv->getBody(), '2026-07-15')
) {
    throw new RuntimeException('Actual saved institutional dates lost CSV fidelity.');
}
$permissions = $app->make(\Domain\Access\Repository\AccessRepository::class);
$role = $permissions->roleNamed('super')->id;
$grantKind = \Domain\Access\Enum\GrantKind::UserRole;
$permissions->assign($grantKind, $sis->access->actor, $role, true);
$exportPath = '/sis/report-studio/' . $report . '/exports/';
$requestExport = static function () use ($teachingPost, $exportPath): string {
    $job = \Domain\Shared\ValueObject\EntityId::generate()->value;
    $response = $teachingPost($exportPath, ['operation_id' => $job, 'version' => 0]);
    $result = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
    if ($response->getStatusCode() !== 202 || ($result['export']['status'] ?? null) !== 'queued') {
        throw new RuntimeException('The academic-date export did not accept a distinct authorized request.');
    }
    return $job;
};
$failedJob = $requestExport();
$sis->sql->execute('DELETE FROM sis_academic_date_index WHERE id = ?', [$credit]);
if (
    $teachingPost('/sis/report-studio/preview/', ['definition' => $definition, 'offset' => 0])
    ->getStatusCode() !== 422 || $teachingPost('/sis/report-studio/' . $report . '/export/', $exportData)
    ->getStatusCode() !== 422
) {
    throw new RuntimeException('Missing known date coverage returned partial live reports or CSV.');
}
$exportWorker = new \Symfony\Component\Console\Tester\CommandTester($kernel->all()['sis:reports:export']);
$logPath = tempnam(sys_get_temp_dir(), 'etsis-academic-date-export-');
if ($logPath === false) {
    throw new RuntimeException('The private export diagnostic fixture could not initialize.');
}
$previousLog = ini_set('error_log', $logPath);
try {
    $code = $exportWorker->execute(['--apply' => true]);
    $text = $exportWorker->getDisplay();
    $log = (string) file_get_contents($logPath);
    if (
        $code !== 1 || !preg_match('/Support reference: ([0-9a-f]{32})/', $text, $matches) ||
        !str_contains($log, 'etsis.report_export_projection_failure incident=' . $matches[1]
            . ' projection=academic_dates') ||
        str_contains($log . $text, $failedJob) || str_contains($log . $text, $credit) ||
        str_contains($log . $text, '2026-07-15') || $sis->sql->rows('sis_report_export_chunks') !== []
    ) {
        throw new RuntimeException('The academic-date export failure did not remain private and complete.');
    }
} finally {
    if (is_string($previousLog)) {
        ini_set('error_log', $previousLog);
    }
    unlink($logPath);
}
$failedExport = $sis->sql->one('sis_report_exports', ['id' => $failedJob]);
$tables = ['sis_history_events', 'sis_history_streams', 'sis_history_operations', 'sis_academic_credits',
    'sis_enrollments', 'sis_account_entries'];
$before = array_map($sis->sql->rows(...), $tables);
$command = new \Symfony\Component\Console\Tester\CommandTester($kernel->all()['sis:projections:academic-dates']);
$sis->connection->pdo->exec('PRAGMA query_only = ON');
if (
    $command->execute(['--credit' => $credit, '--json' => true]) !== 3 ||
    json_decode($command->getDisplay(), true, flags: JSON_THROW_ON_ERROR)['status'] !== 'needs_reconciliation'
) {
    throw new RuntimeException('Default academic date inspection wrote data or failed to inspect.');
}
$sis->connection->pdo->exec('PRAGMA query_only = OFF');
$head = $sis->sql->one('sis_history_streams', ['stream_type' => 'academic_credit', 'aggregate_id' => $credit]);
$sis->sql->update('sis_history_streams', ['sealed_anchor' => 'Fictional private damaged date anchor'], [
    'id' => $head['id'],
]);
$damaged = array_map($sis->sql->rows(...), $tables);
if (
    $command->execute(['--credit' => $credit, '--apply' => true, '--json' => true]) !== 1 ||
    (json_decode($command->getDisplay(), true, flags: JSON_THROW_ON_ERROR)['failure_kind'] ?? null)
    !== 'journal_integrity' ||
    str_contains($command->getDisplay(), 'private damaged') ||
    $sis->sql->rows('sis_academic_date_index', ['id' => $credit]) !== [] ||
    $damaged !== array_map($sis->sql->rows(...), $tables)
) {
    throw new RuntimeException('The academic-date repair ignored damaged history or exposed private values.');
}
$sis->sql->update('sis_history_streams', ['sealed_anchor' => $head['sealed_anchor']], ['id' => $head['id']]);

$event = $sis->sql->one('sis_history_events', ['stream_id' => $head['id'], 'position' => $head['version']]);
$extra = array_replace($event, [
    'id' => \Domain\Shared\ValueObject\EntityId::generate()->value,
    'event_id' => \Domain\Shared\ValueObject\EntityId::generate()->value,
    'position' => (int) $head['version'] + 1,
]);
$sis->sql->insert('sis_history_events', $extra);
$beforeRefusal = array_map($sis->sql->rows(...), $tables);
foreach ([[], ['--apply' => true]] as $extraOptions) {
    $code = $command->execute($extraOptions + ['--credit' => $credit, '--json' => true]);
    $result = json_decode($command->getDisplay(), true, flags: JSON_THROW_ON_ERROR);
    if (
        $code !== 1 || $result !== [
            'status' => 'not_verified', 'failure_kind' => 'journal_integrity', 'chain_check' => 'chain_continuity',
        ] || $beforeRefusal !== array_map($sis->sql->rows(...), $tables) ||
        $sis->sql->rows('sis_academic_date_index', ['id' => $credit]) !== []
    ) {
        throw new RuntimeException('Academic-date recovery accepted or changed a journal row beyond the head.');
    }
}
$sis->sql->execute('DELETE FROM sis_history_events WHERE id = ?', [$extra['id']]);

$recoveryConsole = $kernel->all()['sis:projections:academic-dates']->getApplication();
$previousAutoExit = $recoveryConsole->isAutoExitEnabled();
$recoveryConsole->setAutoExit(false);
$mode = \Application\Provider\MaintenanceServiceProvider::mode($app);
$mode->down();
try {
    $cases = [
        [['--credit' => $credit, '--events' => '1', '--apply' => true], 3, 'limited'],
        [['--credit' => 'Private invalid input'], 2, 'invalid_input'],
        [['--credit' => $credit, '--after' => $credit], 2, 'invalid_input'],
        [['--credit' => $credit, '--apply' => true], 0, 'applied'],
        [['--credit' => $credit], 0, 'ready'],
    ];
    foreach ($cases as [$options, $exit, $status]) {
        $output = new \Symfony\Component\Console\Output\BufferedOutput();
        $code = $kernel->handle(new \Symfony\Component\Console\Input\ArrayInput($options + [
            'command' => 'sis:projections:academic-dates', '--json' => true,
        ]), $output);
        $text = $output->fetch();
        if (
            $code !== $exit || json_decode($text, true, flags: JSON_THROW_ON_ERROR)['status'] !== $status ||
            str_contains($text, 'Private invalid input') || !$mode->status()->paused()
        ) {
            throw new RuntimeException('Reconciliation lost its bounded, private maintenance contract.');
        }
    }
} finally {
    $mode->up();
    $recoveryConsole->setAutoExit($previousAutoExit);
}

if ($before !== array_map($sis->sql->rows(...), $tables)) {
    throw new RuntimeException('Date reconciliation changed business facts or historical events.');
}
if (
    $teachingPost('/sis/report-studio/preview/', ['definition' => $definition, 'offset' => 0])
    ->getStatusCode() !== 200
) {
    throw new RuntimeException('Deliberate reconciliation did not restore report readiness.');
}
$fresh = $requestExport();
if ($exportWorker->execute(['--apply' => true]) !== 0) {
    throw new RuntimeException('A fresh academic-date export could not finish after reconciliation.');
}
$ready = $teachingPost($exportPath . $fresh . '/download/', []);
$old = $teachingPost($exportPath . $failedJob . '/download/', []);
if (
    $ready->getStatusCode() !== 200 || !str_contains((string) $ready->getBody(), '2026-07-15') ||
    !str_contains($ready->getHeaderLine('Cache-Control'), 'no-store') || $old->getStatusCode() === 200 ||
    $failedExport['status'] !== 'failed' ||
    $failedExport !== $sis->sql->one('sis_report_exports', ['id' => $failedJob]) ||
    $before !== array_map($sis->sql->rows(...), $tables)
) {
    throw new RuntimeException('Academic-date recovery changed the old job or lost the verified private export.');
}
$permissions->assign($grantKind, $sis->access->actor, $role, false);
$sis->access->staff = false;
$sis->access->grants = ['sis:reporting:manage'];
if (
    $teachingPost('/sis/report-studio/preview/', ['definition' => $definition, 'offset' => 0])
    ->getStatusCode() !== 403
) {
    throw new RuntimeException('Institutional dates bypassed independent student-data permission.');
}

$sis->access->staff = true;
$sis->access->grants = [];
$billedStudent = $sis->student()->id;
$billedSection = $sis->section(fee: 1250)->id;
$billedEnrollment = $sis->service->register($billedStudent, $billedSection, true)->id;
$account = $sis->sql->one('sis_student_accounts', ['student_id' => $billedStudent->value]);
$balance = $sis->sql->one('sis_account_balances', ['id' => $account['id']]);
$sis->sql->execute('DELETE FROM sis_account_balances WHERE id = ?', [$account['id']]);
$registered = $kernel->all()['sis:projections:registration'];
$console = $registered->getApplication();
$autoExit = $console->isAutoExitEnabled();
$console->setAutoExit(false);
$tryRecovery = static function (array $flags, int $exit, string $status) use ($kernel, $billedEnrollment): void {
    $output = new \Symfony\Component\Console\Output\BufferedOutput();
    $code = $kernel->handle(new \Symfony\Component\Console\Input\ArrayInput($flags + [
        'command' => 'sis:projections:registration', '--enrollment' => $billedEnrollment->value, '--json' => true,
    ]), $output);
    if ($code !== $exit || json_decode($output->fetch(), true, flags: JSON_THROW_ON_ERROR) !== ['status' => $status]) {
        throw new RuntimeException('Coupled recovery returned the wrong or non-minimized console result.');
    }
};
try {
    $tryRecovery(['--apply' => true], 1, 'maintenance_required');
    $tryRecovery([], 3, 'needs_reconciliation');
    $mode->down();
    $tryRecovery(['--apply' => true], 0, 'applied');
    $tryRecovery([], 0, 'ready');
} finally {
    $mode->up();
    $console->setAutoExit($autoExit);
}
if ($balance !== $sis->sql->one('sis_account_balances', ['id' => $account['id']])) {
    throw new RuntimeException('Coupled recovery did not restore the original account balance.');
}

$billedCredit = $sis->sql->one('sis_academic_credit_streams', ['enrollment_id' => $billedEnrollment->value]);
$sis->sql->execute('DELETE FROM sis_academic_credit_streams WHERE id = ?', [$billedCredit['id']]);
$registered = $kernel->all()['sis:projections:registration-routing'];
$console = $registered->getApplication();
$autoExit = $console->isAutoExitEnabled();
$console->setAutoExit(false);
$tryRouting = static function (
    array $flags,
    int $exit,
    string $status,
) use (
    $kernel,
    $billedCredit,
    $billedEnrollment,
): void {
    $output = new \Symfony\Component\Console\Output\BufferedOutput();
    $command = $flags['command'] ?? 'sis:projections:registration-routing';
    $scope = $command === 'sis:projections:registration-routing' ? ['--enrollment' => $billedEnrollment->value] : [];
    $code = $kernel->handle(new \Symfony\Component\Console\Input\ArrayInput($flags + $scope + [
        'command' => $command, '--credit' => $billedCredit['id'], '--json' => true,
    ]), $output);
    if ($code !== $exit || json_decode($output->fetch(), true, flags: JSON_THROW_ON_ERROR) !== ['status' => $status]) {
        throw new RuntimeException('Routing recovery returned the wrong or non-minimized console result.');
    }
};
try {
    $tryRouting(['--apply' => true], 1, 'maintenance_required');
    $tryRouting([], 3, 'needs_reconciliation');
    $mode->down();
    $tryRouting(['--apply' => true], 0, 'applied');
    $tryRouting([], 0, 'ready');
    $tryRecovery([], 0, 'ready');
} finally {
    $mode->up();
    $console->setAutoExit($autoExit);
}

$academicScope = $sis->sql->one('sis_work_pursuit_scopes', ['id' => $billedCredit['id']]);
$protectedBefore = \EventStoreFixture::historyDigest($sis->sql);
$sis->sql->execute('DELETE FROM sis_work_pursuit_scopes WHERE id = ?', [$billedCredit['id']]);
$console->setAutoExit(false);
try {
    $selection = ['command' => 'sis:projections:institutional-attribution'];
    $tryRouting($selection, 3, 'needs_reconciliation');
    $tryRouting($selection + ['--apply' => true], 1, 'maintenance_required');
    $mode->down();
    $tryRouting($selection + ['--apply' => true], 0, 'applied');
    $tryRouting($selection, 0, 'ready');
} finally {
    $mode->up();
    $console->setAutoExit($autoExit);
}
if (
    $academicScope !== $sis->sql->one('sis_work_pursuit_scopes', ['id' => $billedCredit['id']]) ||
    $protectedBefore !== \EventStoreFixture::historyDigest($sis->sql)
) {
    throw new RuntimeException('Institutional attribution recovery did not restore only the selected view.');
}

$target = \Domain\Shared\ValueObject\EntityId::generate();
$reference = $sis->sql->one('sis_terms', ['id' => $sis->term->value]);
$sis->sql->insert('sis_terms', array_replace($reference, ['id' => $target->value, 'code' => 'FICTIONAL-PLACEMENT']));
$review = $dates->reviewDetails(
    $student,
    $section,
    $enrollment,
    null,
    '2026-07-15',
    $target,
    (int) $sis->sql->one('sis_academic_credits', ['id' => $credit])['version'],
    'Fictional accepted academic placement.',
    '2026-08-10',
);
$dates->commitDetails($student, $section, $review['review_token']);
$placement = $sis->sql->one('sis_credit_posting_terms', ['id' => $credit]);
$journal = $sis->sql->rows('sis_history_events');
$sis->sql->execute('DELETE FROM sis_credit_posting_terms WHERE id = ?', [$credit]);
$command = 'sis:projections:institutional-posting-term';
$console = $kernel->all()[$command]->getApplication();
$autoExit = $console->isAutoExitEnabled();
$console->setAutoExit(false);
$mode = \Application\Provider\MaintenanceServiceProvider::mode($app);
$runPlacementRepair = static function (array $flags, int $exit, string $status) use ($kernel, $command, $credit): void {
    $out = new \Symfony\Component\Console\Output\BufferedOutput();
    $input = new \Symfony\Component\Console\Input\ArrayInput($flags + [
        'command' => $command, '--credit' => $credit, '--json' => true,
    ]);
    if (
        $kernel->handle($input, $out) !== $exit ||
        json_decode($out->fetch(), true, flags: JSON_THROW_ON_ERROR) !== ['status' => $status]
    ) {
        throw new RuntimeException('Posting-term recovery returned an unexpected or non-minimized status.');
    }
};
try {
    $runPlacementRepair([], 3, 'needs_reconciliation');
    $runPlacementRepair(['--apply' => true], 1, 'maintenance_required');
    $mode->down();
    $runPlacementRepair(['--apply' => true], 0, 'applied');
    $runPlacementRepair([], 0, 'ready');
} finally {
    $mode->up();
    $console->setAutoExit($autoExit);
}
if (
    $placement !== $sis->sql->one('sis_credit_posting_terms', ['id' => $credit]) ||
    $journal !== $sis->sql->rows('sis_history_events')
) {
    throw new RuntimeException('Posting-term recovery did not preserve the accepted academic placement.');
}
