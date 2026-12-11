<?php

declare(strict_types=1);

require_once __DIR__ . "/TransferAwardFixture.php";
$transfer = new TransferAwardFixture($sis, $sis->dropCipher);
$base = "/sis/students/" . $transfer->student->value . "/transfer-awards/" . $transfer->award->value . "/";
$data = [
    "action" => "amend",
    "credits_milli" => 4000,
    "awarded_grade" => "B",
    "reason" => "Fictional institutional transfer review.",
    "effective_on" => $sis->clock->now()->format("Y-m-d"),
];
$decode = static fn($response): array => json_decode(
    (string) $response->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR,
);
$response = $teachingPost($base . "preview/", $data);
if ($response->getStatusCode() !== 200) {
    throw new RuntimeException("The actual transfer review route failed.");
}
$review = $decode($response);
$payload = $data + ["revision" => $review["revision"], "operation_id" => $review["operation_id"]];
$before = [$sis->sql->rows("sis_history_events"), $sis->sql->rows("sis_academic_credits")];
if ($teachingPost($base . "confirm/", $payload)->getStatusCode() !== 422) {
    throw new RuntimeException("The actual transfer route accepted an unconfirmed older review hash.");
}
$payload["review_token"] = $review["review_token"];
$actor = $sis->access->actor;
$sis->access->actor = $sis->user();
if ($teachingPost($base . "confirm/", $payload)->getStatusCode() !== 403) {
    throw new RuntimeException("A different staff member confirmed the browser review.");
}
$sis->access->actor = $actor;
$sis->clock->time = $sis->clock->time->modify("+20 minutes");
if (
    $teachingPost($base . "confirm/", $payload)->getStatusCode() !== 409 ||
    $before !== [$sis->sql->rows("sis_history_events"), $sis->sql->rows("sis_academic_credits")]
) {
    throw new RuntimeException("An expired transfer confirmation changed academic history.");
}
$review = $decode($teachingPost($base . "preview/", $data));
$payload = $data + [
    "revision" => $review["revision"],
    "operation_id" => $review["operation_id"],
    "review_token" => $review["review_token"],
];
$response = $teachingPost($base . "confirm/", $payload);
if ($response->getStatusCode() !== 200) {
    throw new RuntimeException("The current transfer review failed to confirm.");
}
$receipt = $decode($response);
$finance = $sis->financialEvents();
$void = [
    "action" => "void",
    "reason" => "Fictional subsequent void.",
    "effective_on" => $data["effective_on"],
];
$review = $decode($teachingPost($base . "preview/", $void));
if (
    $teachingPost(
        $base . "confirm/",
        $void + [
            "revision" => $review["revision"],
            "operation_id" => $review["operation_id"],
            "review_token" => $review["review_token"],
        ],
    )->getStatusCode() !== 200
) {
    throw new RuntimeException("The reviewed transfer void failed.");
}
$preserved = [$sis->sql->rows("sis_history_events"), $sis->sql->rows("sis_academic_credits")];
$sis->clock->time = $sis->clock->time->modify("+1 hour");
unset($payload["review_token"]);
$response = $teachingPost($base . "confirm/", $payload);
if (
    $response->getStatusCode() !== 200 ||
    $decode($response) !== $receipt ||
    $finance !== $sis->financialEvents() ||
    $preserved !== [$sis->sql->rows("sis_history_events"), $sis->sql->rows("sis_academic_credits")]
) {
    throw new RuntimeException("An accepted older-contract retry overwrote later academic facts.");
}
$sis->access->staff = false;
$sis->access->grants = ["sis:transfer:manage"];
if ($teachingPost($base . "preview/", $data)->getStatusCode() !== 403) {
    throw new RuntimeException("Transfer management bypassed the independent academic-read duty.");
}

// Initial awards use the same actual private/CSRF boundary and independent registrar/read duties.
$sis->access->grants = ['sis:transfer:manage', 'sis:student:read'];
$catalog = new \Infrastructure\Persistence\Repository\SqlTransferCatalogRepository($sis->sql, $sis->gradeCatalog());
$receivingProgram = \Domain\Shared\ValueObject\EntityId::generate();
$sis->sql->insert('sis_programs', [
    'id' => $receivingProgram->value, 'code' => 'FICT.SECOND', 'title' => 'Fictional second receiving program',
]);
$receivingPursuit = new \Domain\Student\StudentProgram(
    \Domain\Shared\ValueObject\EntityId::generate(),
    $transfer->student,
    $receivingProgram,
    $sis->term
);
new \Infrastructure\Persistence\Repository\SqlStudentRecordRepository($sis->sql)->addAssignment($receivingPursuit);
$programResponse = $teachingPost('/sis/students/' . $transfer->student->value . '/programs/', []);
if (
    $programResponse->getStatusCode() !== 200
    || !str_contains($programResponse->getHeaderLine('Cache-Control'), 'no-store')
    || !in_array($receivingPursuit->id->value, array_column($decode($programResponse)['items'], 'id'), true)
) {
    throw new RuntimeException('The existing student-read duty could not privately load the receiving pursuit.');
}
$opening = [
    'operation_id' => \Domain\Shared\ValueObject\EntityId::generate()->value,
    'student_id' => $transfer->student->value,
    'assignment_id' => $receivingPursuit->id->value,
    'equivalency_id' => $transfer->equivalency->id->value,
    'institution_id' => $transfer->equivalency->externalInstitutionId->value,
    'term_id' => $sis->term->value,
    'completed_on' => '2026-05-02',
    'grade_rank' => 3,
    'course_version_id' => $transfer->courseVersion->value,
    'revision' => \Domain\Transfer\ValueObject\TransferRevision::of(
        'equivalencies',
        $catalog->get('equivalencies', $transfer->equivalency->id),
    ),
];
$openingBefore = [$sis->sql->rows('sis_history_events'), $sis->sql->rows('sis_academic_credits')];
$withoutCsrf = $post->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid/sis/transfer-awards/'))
    ->withoutHeader('X-CSRF-Token');
if ($app->router->match($withoutCsrf)->getStatusCode() !== 403) {
    throw new RuntimeException('Initial transfer acceptance lost its browser CSRF boundary.');
}
$missingReference = $opening;
unset($missingReference['operation_id']);
if (
    $teachingPost('/sis/transfer-awards/', $missingReference)->getStatusCode() !== 422
    || $openingBefore !== [$sis->sql->rows('sis_history_events'), $sis->sql->rows('sis_academic_credits')]
) {
    throw new RuntimeException('An unreferenced initial transfer confirmation was accepted.');
}
$future = $opening;
$future['completed_on'] = $sis->clock->now()->modify('+1 day')->format('Y-m-d');
if (
    $teachingPost('/sis/transfer-awards/', $future)->getStatusCode() !== 422
    || $openingBefore !== [$sis->sql->rows('sis_history_events'), $sis->sql->rows('sis_academic_credits')]
) {
    throw new RuntimeException('The initial transfer route accepted future completion or changed rejected history.');
}
$choices = $teachingPost('/sis/transfer-equivalencies/' . $transfer->equivalency->id->value . '/course-versions/', []);
if (
    $choices->getStatusCode() !== 200
    || !is_string($decode($choices)['operation_id'] ?? null)
    || $decode($choices)['completed_through'] !== $sis->clock->now()->format('Y-m-d')
) {
    throw new RuntimeException('The initial transfer form did not receive the server completion-date boundary.');
}
$response = $teachingPost('/sis/transfer-awards/', $opening);
if ($response->getStatusCode() !== 201 || !str_contains($response->getHeaderLine('Cache-Control'), 'no-store')) {
    throw new RuntimeException('The actual initial transfer acceptance failed or returned public data.');
}
$credit = new \Domain\Shared\ValueObject\EntityId($decode($response)['credit_id']);
$scope = $sis->workPursuitLedger()->load($credit)->projection();
if ($scope['owner_assignment_id'] !== $receivingPursuit->id->value) {
    throw new RuntimeException('The actual transfer route ignored the selected receiving pursuit.');
}
$wrongPursuit = $opening;
$wrongPursuit['assignment_id'] = $sis->workPursuits()->activePursuit($transfer->student)->value;
$beforeWrong = [$sis->sql->rows('sis_history_events'), $sis->sql->rows('sis_academic_credits')];
if (
    $teachingPost('/sis/transfer-awards/', $wrongPursuit)->getStatusCode() !== 409
    || $beforeWrong !== [$sis->sql->rows('sis_history_events'), $sis->sql->rows('sis_academic_credits')]
) {
    throw new RuntimeException('The actual transfer route accepted a different opening pursuit on retry.');
}

$award = new \Domain\Shared\ValueObject\EntityId(
    $sis->sql->one('sis_academic_credits', ['id' => $credit->value])['source_id'],
);
$change = new \Domain\Transfer\ValueObject\AwardChange(
    'amend',
    4000,
    'B',
    'Fictional later accepted award correction.'
);
$review = $transfer->service()->preview($transfer->student, $award, $change);
$transfer->service()->confirm(
    $transfer->student,
    $award,
    new \Domain\Shared\ValueObject\EntityId($review['operation_id']),
    $change,
    $review['revision'],
    $review['review_token'],
);
$sis->sql->update('sis_external_institutions', ['name' => 'Fictional changed catalog after acceptance'], [
    'id' => $transfer->equivalency->externalInstitutionId->value,
]);
$acceptedBeforeRetry = [$sis->sql->rows('sis_history_events'), $sis->sql->rows('sis_academic_credits')];
$retried = $teachingPost('/sis/transfer-awards/', $opening);
if (
    $retried->getStatusCode() !== 201 || $decode($retried)['credit_id'] !== $credit->value
    || $acceptedBeforeRetry !== [$sis->sql->rows('sis_history_events'), $sis->sql->rows('sis_academic_credits')]
) {
    throw new RuntimeException('An initial-award route retry replaced a later accepted correction.');
}
$differentDate = $opening;
$differentDate['completed_on'] = '2026-05-03';
if (
    $teachingPost('/sis/transfer-awards/', $differentDate)->getStatusCode() !== 409
    || $acceptedBeforeRetry !== [$sis->sql->rows('sis_history_events'), $sis->sql->rows('sis_academic_credits')]
) {
    throw new RuntimeException('The same initial operation created work for a changed completion date.');
}
$newConfirmation = $opening;
$newConfirmation['operation_id'] = \Domain\Shared\ValueObject\EntityId::generate()->value;
$newConfirmation['revision'] = \Domain\Transfer\ValueObject\TransferRevision::of(
    'equivalencies',
    $catalog->get('equivalencies', $transfer->equivalency->id)
);
if (
    $teachingPost('/sis/transfer-awards/', $newConfirmation)->getStatusCode() !== 409
    || $acceptedBeforeRetry !== [$sis->sql->rows('sis_history_events'), $sis->sql->rows('sis_academic_credits')]
) {
    throw new RuntimeException('A new initial operation duplicated an existing reserved transfer award.');
}
$sis->access->grants = ['sis:transfer:manage'];
if ($teachingPost('/sis/transfer-awards/', $opening)->getStatusCode() !== 403) {
    throw new RuntimeException('Initial transfer awards bypassed the independent student-read duty.');
}

$console = $kernel->all()['sis:projections:transfer-routing']->getApplication();
$console->setAutoExit(false);
$mode = \Application\Provider\MaintenanceServiceProvider::mode($app);
$route = $sis->sql->one('sis_transfer_credit_streams', ['id' => $transfer->award->value]);
$input = [
    'command' => 'sis:projections:transfer-routing', '--award' => $transfer->award->value, '--json' => true,
];
$runRecovery = static function (array $options, int $exit, string $status) use ($kernel): void {
    $output = new \Symfony\Component\Console\Output\BufferedOutput();
    $code = $kernel->handle(new \Symfony\Component\Console\Input\ArrayInput($options), $output);
    if ($code !== $exit || json_decode($output->fetch(), true, flags: JSON_THROW_ON_ERROR) !== ['status' => $status]) {
        throw new RuntimeException('Transfer routing recovery returned an unexpected or non-minimized status.');
    }
};
$sis->sql->execute('DELETE FROM sis_transfer_credit_streams WHERE id = ?', [$transfer->award->value]);
$runRecovery($input, 3, 'needs_reconciliation');
$runRecovery($input + ['--apply' => true], 1, 'maintenance_required');
$mode->down();
try {
    $runRecovery($input + ['--apply' => true], 0, 'applied');
    $runRecovery($input, 0, 'ready');
} finally {
    $mode->up();
}
if (
    $route !== $sis->sql->one('sis_transfer_credit_streams', ['id' => $transfer->award->value]) ||
    $acceptedBeforeRetry !== [$sis->sql->rows('sis_history_events'), $sis->sql->rows('sis_academic_credits')]
) {
    throw new RuntimeException('Transfer routing recovery changed recorded academic facts.');
}

$creditBefore = $sis->sql->one('sis_academic_credits', ['id' => $transfer->credit->value]);
$sis->sql->update('sis_academic_credits', ['status' => 'A', 'completed_milli' => 3000], [
    'id' => $transfer->credit->value,
]);
$factInput = $input + ['--repair-facts' => true];
$runRecovery($factInput, 3, 'needs_reconciliation');
$runRecovery($factInput + ['--apply' => true], 1, 'maintenance_required');
$mode->down();
try {
    $runRecovery($factInput + ['--apply' => true], 0, 'applied');
    $runRecovery($factInput, 0, 'ready');
} finally {
    $mode->up();
}
if ($creditBefore !== $sis->sql->one('sis_academic_credits', ['id' => $transfer->credit->value])) {
    throw new RuntimeException('Transfer fact recovery did not preserve the original recorded credit.');
}

$bindingKey = ['id' => $transfer->credit->value];
$bindingBefore = $sis->sql->one('sis_credit_course_versions', $bindingKey);
$bindingInput = $input + ['--repair-course-binding' => true];
$sis->sql->execute('DELETE FROM sis_credit_course_versions WHERE id = ?', [$transfer->credit->value]);
$runRecovery($bindingInput + ['--repair-facts' => true], 2, 'invalid_input');
$runRecovery($bindingInput, 3, 'needs_reconciliation');
$runRecovery($bindingInput + ['--apply' => true], 1, 'maintenance_required');
$mode->down();
try {
    $runRecovery($bindingInput + ['--apply' => true], 0, 'applied');
    $runRecovery($bindingInput, 0, 'ready');
} finally {
    $mode->up();
}
if (
    $bindingBefore !== $sis->sql->one('sis_credit_course_versions', $bindingKey) ||
    $creditBefore !== $sis->sql->one('sis_academic_credits', $bindingKey)
) {
    throw new RuntimeException('Transfer course-version recovery did not restore only the original binding.');
}

$attributionBefore = $sis->sql->one('sis_work_pursuit_scopes', $bindingKey);
$attributionInput = $input + ['--repair-attribution' => true];
$sis->sql->execute('DELETE FROM sis_work_pursuit_scopes WHERE id = ?', [$transfer->credit->value]);
$runRecovery($attributionInput + ['--repair-course-binding' => true], 2, 'invalid_input');
$runRecovery($attributionInput, 3, 'needs_reconciliation');
$runRecovery($attributionInput + ['--apply' => true], 1, 'maintenance_required');
$mode->down();
try {
    $runRecovery($attributionInput + ['--apply' => true], 0, 'applied');
    $runRecovery($attributionInput, 0, 'ready');
} finally {
    $mode->up();
}
if (
    $attributionBefore !== $sis->sql->one('sis_work_pursuit_scopes', $bindingKey) ||
    $creditBefore !== $sis->sql->one('sis_academic_credits', $bindingKey) ||
    $bindingBefore !== $sis->sql->one('sis_credit_course_versions', $bindingKey)
) {
    throw new RuntimeException('Transfer attribution recovery changed the award or its course binding.');
}
