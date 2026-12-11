<?php

declare(strict_types=1);

// Actual lazy console/provider wiring; all records and keys are isolated fictional fixtures.
$early = new \Symfony\Component\Console\Tester\CommandTester(
    new \Application\Console\Commands\VerifyHistoryCommand($app),
);
foreach (['standing', 'load', 'advisors', 'requirements', 'progress-record'] as $kind) {
    foreach (
        [[$kind => 'PRIVATE invalid input'],
        [$kind => '00000000000000000000000000', 'streams' => '10'],
        [$kind => '00000000000000000000000000', 'cursor' => 'PRIVATE cursor'],
        [$kind => '00000000000000000000000000', 'person' => '00000000000000000000000000'],
        [$kind => '00000000000000000000000000', 'events' => '2001'],
        ['standing' => '00000000000000000000000000', 'load' => '00000000000000000000000000'],
        ] as $options
    ) {
        $options = array_combine(
            array_map(static fn (string $key): string => '--' . $key, array_keys($options)),
            array_values($options)
        );
        if ($early->execute(['--json' => true] + $options) !== 2 || str_contains($early->getDisplay(), 'PRIVATE')) {
            throw new RuntimeException('Invalid student-decision options resolved storage or exposed input.');
        }
    }
}
require_once __DIR__ . '/StudentDecisionFixture.php';
$f = new \Tests\Support\StudentDecisionFixture();
$s = $f->sis;
$app->delegate(\Qubus\Expressive\Connection::class, static fn () => $s->connection);
$app->delegate(\Qubus\Expressive\Database::class, static fn () => $s->connection->queryBuilder());
$app->delegate(\Infrastructure\Persistence\SqlRecords::class, static fn () => $s->sql);
$app->delegate(\Domain\Shared\Security\StudentAccess::class, static fn () => $s->access);
$app->delegate(\Infrastructure\EventSourcing\ProtectedEventCodec::class, static fn () =>
    new \Infrastructure\EventSourcing\ProtectedEventCodec(EventStoreFixture::config($s->connection->queryBuilder())));
$kernel->bootstrap();
$test = new \Symfony\Component\Console\Tester\CommandTester($kernel->all()['sis:history:verify']);
$before = $f->facts();
$s->connection->pdo->exec('PRAGMA query_only = ON');
foreach (['standing' => $f->pursuit, 'load' => $f->determination] as $kind => $id) {
    $options = ['--' . $kind => $id->value, '--json' => true, '--events' => '1'];
    if ($test->execute($options) !== 0) {
        throw new RuntimeException('Actual student-decision provider did not verify fictional retained evidence.');
    }
    $result = json_decode($test->getDisplay(), true, flags: JSON_THROW_ON_ERROR);
    if (
        $result['status'] !== 'verified' || $result['records_checked'] !== 1 || $result['events_checked'] !== 1
        || $result['records_changed'] || str_contains($test->getDisplay(), 'Private')
        || str_contains($test->getDisplay(), 'Fictional') || str_contains($test->getDisplay(), 'credits_milli')
    ) {
        throw new RuntimeException('Student-decision command returned incorrect or private facts.');
    }
    if (
        $test->execute(['--' . $kind => $id->value]) !== 0
        || !str_contains($test->getDisplay(), 'No records were changed.')
    ) {
        throw new RuntimeException('Student-decision text output lost its operator boundary.');
    }
    if ($test->execute(['--' . $kind => '00000000000000000000000000', '--json' => true]) !== 1) {
        throw new RuntimeException('Missing student-decision identity was accepted.');
    }
}
foreach (['advisors', 'requirements'] as $kind) {
    if (
        $test->execute(['--' . $kind => $f->pursuit->value, '--json' => true]) !== 3 ||
        json_decode($test->getDisplay(), true)['status'] !== 'observed_empty'
    ) {
        throw new RuntimeException('An empty curriculum observation was treated as verified prior history.');
    }
    if ($test->execute(['--' . $kind => '00000000000000000000000000', '--json' => true]) !== 1) {
        throw new RuntimeException('A missing curriculum pursuit was accepted.');
    }
}
if ($before !== $f->facts()) {
    throw new RuntimeException('Read-only student-decision verification changed recorded facts.');
}

$s->connection->pdo->exec('PRAGMA query_only = OFF');
$lifecycleStudent = $s->student();
$secondary = \Domain\Shared\ValueObject\EntityId::generate();
$s->sql->insert('sis_programs', ['id' => $secondary->value, 'code' => 'REC', 'title' => 'Fictional secondary']);
$recoveryPursuit = $s->assignProgram($lifecycleStudent->id, $secondary, $s->term);
$s->sql->execute('DELETE FROM sis_program_status_streams WHERE id = ?', [$recoveryPursuit->value]);
$priorProgram = $lifecycleStudent->programId;
$primaryProgram = \Domain\Shared\ValueObject\EntityId::generate();
$s->sql->insert('sis_programs', ['id' => $primaryProgram->value, 'code' => 'PR', 'title' => 'Fictional primary']);
$primaryPursuit = $s->assignProgram($lifecycleStudent->id, $primaryProgram, $s->term);
$primary = $s->primaryProgramService();
$primaryReview = $primary->review(
    $lifecycleStudent->id,
    $primaryPursuit,
    hash('sha256', json_encode([
        $lifecycleStudent->id->value, $lifecycleStudent->personId->value, $lifecycleStudent->programId->value,
        $lifecycleStudent->entryTermId->value, $lifecycleStudent->active,
    ], JSON_THROW_ON_ERROR)),
    'Fictional recorded primary program.',
);
$primary->commit($lifecycleStudent->id, $primaryPursuit, $primaryReview['review_token']);
$lifecycleStudent = $s->admissions->student($lifecycleStudent->id);
$lifecycle = $s->activityService();
$lifecycleReview = $lifecycle->review(
    $lifecycleStudent->id,
    false,
    $s->clock->now()->format('Y-m-d'),
    'Fictional recorded activity.',
    hash('sha256', json_encode([
        $lifecycleStudent->id->value, $lifecycleStudent->personId->value, $lifecycleStudent->programId->value,
        $lifecycleStudent->entryTermId->value, $lifecycleStudent->active,
    ], JSON_THROW_ON_ERROR)),
);
$lifecycle->commit($lifecycleStudent->id, $lifecycleReview['review_token']);
$hold = new \Domain\Student\Restriction(
    \Domain\Shared\ValueObject\EntityId::generate(),
    $lifecycleStudent->personId,
    'REG',
    99,
    new \Domain\Shared\ValueObject\DateRange($s->clock->now()),
    true,
);
$s->restrictions()->create($hold, 'Fictional hold for recovery.', $s->office);
$s->sql->execute('DELETE FROM sis_student_activity WHERE id = ?', [$lifecycleStudent->id->value]);
$s->sql->update('sis_restrictions', ['severity' => 0], ['id' => $hold->id->value]);
$s->sql->execute('DELETE FROM sis_primary_program_streams WHERE id = ?', [$lifecycleStudent->id->value]);
$s->sql->update('sis_students', ['primary_program_id' => $priorProgram->value], ['id' => $lifecycleStudent->id->value]);

$s->sql->execute('DELETE FROM sis_load_determinations WHERE id = ?', [$f->determination->value]);

$institutionalPolicy = \Domain\Student\ValueObject\EnrollmentLoadPolicyId::GLOBAL;
$s->sql->update('sis_enrollment_load_policies', ['definition' => 'invalid'], ['id' => $institutionalPolicy]);
$console = $kernel->all()['sis:projections:student-activity']->getApplication();
$autoExit = $console->isAutoExitEnabled();
$console->setAutoExit(false);
$mode = \Application\Provider\MaintenanceServiceProvider::mode($app);
$commands = [
    ['command' => 'sis:projections:student-activity', '--student' => $lifecycleStudent->id->value],
    ['command' => 'sis:projections:restrictions', '--person' => $lifecycleStudent->personId->value],
    ['command' => 'sis:projections:pursuit', '--pursuit' => $recoveryPursuit->value],
    ['command' => 'sis:projections:primary-program', '--student' => $lifecycleStudent->id->value],
    ['command' => 'sis:projections:load-policy', '--institution' => true],
    ['command' => 'sis:projections:load-determination', '--determination' => $f->determination->value],
];
$runRecovery = static function (array $input, int $exit, string $status) use ($kernel): void {
    $output = new \Symfony\Component\Console\Output\BufferedOutput();
    $code = $kernel->handle(new \Symfony\Component\Console\Input\ArrayInput($input + ['--json' => true]), $output);
    if ($code !== $exit || json_decode($output->fetch(), true, flags: JSON_THROW_ON_ERROR) !== ['status' => $status]) {
        throw new RuntimeException('Student recovery returned an unexpected or non-minimized status.');
    }
};
try {
    foreach ($commands as $command) {
        $runRecovery($command + ['--apply' => true], 1, 'maintenance_required');
        $runRecovery($command, 3, 'needs_reconciliation');
    }
    $mode->down();
    foreach ($commands as $command) {
        $runRecovery($command + ['--apply' => true], 0, 'applied');
        $runRecovery($command, 0, 'ready');
    }
} finally {
    $mode->up();
    $console->setAutoExit($autoExit);
}
if (
    $lifecycle->history($lifecycleStudent->id)['active'] !== false ||
    $s->restrictions()->view($hold->id)['severity'] !== 99 ||
    $s->admissions->student($lifecycleStudent->id)->programId->value !== $primaryProgram->value
) {
    throw new RuntimeException('The ordinary readers did not reopen after the recovery commands.');
}
