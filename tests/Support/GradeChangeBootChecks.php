<?php

declare(strict_types=1);

$sis->gradeScale([
    [
        "code" => "A",
        "min_score_milli" => 90000,
        "max_score_milli" => 100000,
        "points_milli" => 4000,
        "passes" => true,
        "counts_gpa" => true,
    ],
    [
        "code" => "B",
        "min_score_milli" => 80000,
        "max_score_milli" => 89999,
        "points_milli" => 3000,
        "passes" => true,
        "counts_gpa" => true,
    ],
    [
        "code" => "W",
        "min_score_milli" => null,
        "max_score_milli" => null,
        "points_milli" => 0,
        "passes" => false,
        "counts_gpa" => false,
    ],
]);
$student = $sis->student($sis->user());
$section = $sis->section(faculty: $sis->access->actor);
$enrollment = $sis->service->register($student->id, $section->id, true);
$ledger = $sis->academicCredits();
$runGradeRecovery = static function (array $options, int $exit, string $status) use ($kernel): void {
    $out = new \Symfony\Component\Console\Output\BufferedOutput();
    $code = $kernel->handle(new \Symfony\Component\Console\Input\ArrayInput($options), $out);
    if ($code !== $exit || json_decode($out->fetch(), true, flags: JSON_THROW_ON_ERROR) !== ['status' => $status]) {
        throw new RuntimeException('Grade-change recovery produced an unexpected or non-minimized status.');
    }
};
$ungraded = $sis->sql->one('sis_academic_credits', ['source_id' => $enrollment->id->value]);
$ungradedInput = [
    'command' => 'sis:projections:institutional-grade',
    '--credit' => $ungraded['id'],
    '--missing-credit' => true,
    '--json' => true,
];
$console = $kernel->all()[$ungradedInput['command']]->getApplication();
$autoExit = $console->isAutoExitEnabled();
$console->setAutoExit(false);
$mode = \Application\Provider\MaintenanceServiceProvider::mode($app);
$sis->sql->execute('DELETE FROM sis_academic_credits WHERE id = ?', [$ungraded['id']]);
try {
    $runGradeRecovery($ungradedInput, 3, 'needs_reconciliation');
    $mode->down();
    $runGradeRecovery($ungradedInput + ['--apply' => true], 0, 'applied');
    $runGradeRecovery($ungradedInput, 0, 'ready');
} finally {
    $mode->up();
    $console->setAutoExit($autoExit);
}
if ($ungraded !== $sis->sql->one('sis_academic_credits', ['id' => $ungraded['id']])) {
    throw new RuntimeException('The recovered credit differs from the original ungraded credit.');
}
$grades = array_column($ledger->choices($student->id, $section->id, $enrollment->id)["items"], "id", "code");
$viewInput = array_diff_key($ungradedInput, ['--missing-credit' => true]) + ['--ungraded' => true];
$sis->sql->update('sis_academic_credits', ['grade_id' => $grades['B']], ['id' => $ungraded['id']]);
$console->setAutoExit(false);
try {
    $runGradeRecovery($viewInput, 3, 'needs_reconciliation');
    $mode->down();
    $runGradeRecovery($viewInput + ['--apply' => true], 0, 'applied');
    $runGradeRecovery($viewInput, 0, 'ready');
} finally {
    $mode->up();
    $console->setAutoExit($autoExit);
}
$initial = $ledger->review(
    $student->id,
    $section->id,
    $enrollment->id,
    new \Domain\Shared\ValueObject\EntityId($grades["B"]),
    0,
);
$ledger->commit($student->id, $section->id, $initial["review_token"]);
$policy = $teachingPost("/sis/grade-change-policy/", ["mode" => "approval", "revision" => 0]);
if ($policy->getStatusCode() !== 200) {
    throw new RuntimeException("The real grade-change policy route failed.");
}
$policyScope = ['id' => \Domain\AcademicRecord\Repository\GradeChangeRepository::POLICY_ID];
$approvedPolicy = $sis->sql->one('sis_grade_change_policy', $policyScope);
$policyEvents = $sis->sql->rows('sis_history_events');
$policyInput = ['command' => 'sis:projections:grade-change-policy', '--json' => true];
$console = $kernel->all()[$policyInput['command']]->getApplication();
$autoExit = $console->isAutoExitEnabled();
$console->setAutoExit(false);
$sis->sql->update('sis_grade_change_policy', ['mode' => 'direct'], $policyScope);
try {
    $runGradeRecovery($policyInput, 3, 'needs_reconciliation');
    $runGradeRecovery($policyInput + ['--apply' => true], 1, 'maintenance_required');
    $mode->down();
    $runGradeRecovery($policyInput + ['--apply' => true], 0, 'applied');
    $runGradeRecovery($policyInput, 0, 'ready');
} finally {
    $mode->up();
    $console->setAutoExit($autoExit);
}
if (
    $approvedPolicy !== $sis->sql->one('sis_grade_change_policy', $policyScope) ||
    $policyEvents !== $sis->sql->rows('sis_history_events')
) {
    throw new RuntimeException('Grade-change policy recovery changed accepted policy facts.');
}
$base = "/sis/sections/" . $section->id->value . "/final-grades";
$unitMoney = $sis->financialEvents();
$review = $teachingPost($base . "/review/", [
    "student_id" => $student->id->value,
    "enrollment_id" => $enrollment->id->value,
    "grade_id" => $grades["A"],
    "version" => 1,
    "attempted_milli" => 4000,
    "reason" => "Fictional marking correction.",
]);
$body = json_decode((string) $review->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $review->getStatusCode() !== 200 ||
    ($body["requires_approval"] ?? null) !== true ||
    ($body["credit_unit_summary"]["completed_milli"] ?? null) !== 4000
) {
    throw new RuntimeException("The actual grading route bypassed approval policy.");
}
$submitted = $teachingPost($base . "/commit/", [
    "student_id" => $student->id->value,
    "review_token" => $body["review_token"],
]);
$receipt = json_decode((string) $submitted->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $submitted->getStatusCode() !== 200 ||
    $sis->sql->rows("sis_academic_credits")[0]["grade_id"] !== $grades["B"] ||
    $sis->sql->rows("sis_academic_credits")[0]["attempted_milli"] !== 3000
) {
    throw new RuntimeException("Submitting a correction changed the grade before independent approval.");
}
$id = $receipt["operation_id"];
if (
    $teachingPost("/sis/grade-changes/" . $id . "/review/", [
        "outcome" => "approved",
        "reason" => "Self review.",
    ])->getStatusCode() !== 403
) {
    throw new RuntimeException("The browser route allowed self approval.");
}
$sis->access->actor = $sis->user();
$sis->access->staff = false;
$sis->access->grants = ["sis:gradebook:amend", "sis:student:read"];
if (
    $teachingPost("/sis/grade-changes/" . $id . "/review/", [
        "outcome" => "approved",
        "reason" => "Needs approval duty.",
    ])->getStatusCode() !== 403
) {
    throw new RuntimeException("Grade amendment implied independent approval.");
}
$sis->access->grants[] = "sis:gradebook:approve";
if (
    $teachingPost("/sis/grade-changes/" . $id . "/review/", [
        "outcome" => "approved",
        "reason" => "Fictional review without the independent credit duty.",
    ])->getStatusCode() !== 403
) {
    throw new RuntimeException("Ordinary grade approval granted credit-unit correction authority.");
}
$sis->access->grants[] = "sis:academic:credits:amend";
$review = $teachingPost("/sis/grade-changes/" . $id . "/review/", [
    "outcome" => "approved",
    "reason" => "Fictional independent review.",
]);
$body = json_decode((string) $review->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $review->getStatusCode() !== 200 ||
    $teachingPost("/sis/grade-changes/" . $id . "/commit/", [
        "review_token" => $body["review_token"],
    ])->getStatusCode() !== 200 ||
    $sis->sql->rows("sis_academic_credits")[0]["grade_id"] !== $grades["A"] ||
    $sis->sql->rows("sis_academic_credits")[0]["attempted_milli"] !== 4000 ||
    $sis->sql->rows("sis_academic_credits")[0]["completed_milli"] !== 4000 ||
    $sis->sql->rows("sis_academic_credits")[0]["grade_points_milli"] !== 16000 ||
    $unitMoney !== $sis->financialEvents()
) {
    throw new RuntimeException("The actual grade approval route did not post the reviewed correction.");
}
$recoveryCredit = $sis->sql->one('sis_academic_credits', ['source_id' => $enrollment->id->value]);
$gradeRecoveryInput = [
    'command' => 'sis:projections:grade-change-requests', '--credit' => $recoveryCredit['id'], '--json' => true,
];
$console = $kernel->all()['sis:projections:grade-change-requests']->getApplication();
$autoExit = $console->isAutoExitEnabled();
$console->setAutoExit(false);
$recoveryMode = \Application\Provider\MaintenanceServiceProvider::mode($app);
$sis->sql->execute('DELETE FROM sis_grade_change_requests WHERE id = ?', [$id]);
$runGradeRecovery($gradeRecoveryInput, 3, 'needs_reconciliation');
$runGradeRecovery($gradeRecoveryInput + ['--apply' => true], 1, 'maintenance_required');
$recoveryMode->down();
try {
    $runGradeRecovery($gradeRecoveryInput + ['--apply' => true], 0, 'applied');
    $runGradeRecovery($gradeRecoveryInput, 0, 'ready');
} finally {
    $recoveryMode->up();
    $console->setAutoExit($autoExit);
}
if (
    $sis->sql->one('sis_grade_change_requests', ['id' => $id])['status'] !== 'approved' ||
    $recoveryCredit !== $sis->sql->one('sis_academic_credits', ['id' => $recoveryCredit['id']])
) {
    throw new RuntimeException('Grade-change recovery changed the approved grade.');
}

$gradeProjectionInput = array_replace($gradeRecoveryInput, ['command' => 'sis:projections:institutional-grade']);
$console = $kernel->all()['sis:projections:institutional-grade']->getApplication();
$autoExit = $console->isAutoExitEnabled();
$console->setAutoExit(false);
$gradeScope = ['id' => $recoveryCredit['id']];
$recordedEvents = $sis->sql->rows('sis_history_events');
$sis->sql->update('sis_academic_credits', ['grade_id' => null, 'grade_points_milli' => 0], $gradeScope);
try {
    $runGradeRecovery($gradeProjectionInput, 3, 'needs_reconciliation');
    $runGradeRecovery($gradeProjectionInput + ['--apply' => true], 1, 'maintenance_required');
    $recoveryMode->down();
    $runGradeRecovery($gradeProjectionInput + ['--apply' => true], 0, 'applied');
    $runGradeRecovery($gradeProjectionInput, 0, 'ready');
} finally {
    $recoveryMode->up();
    $console->setAutoExit($autoExit);
}
if (
    $recoveryCredit !== $sis->sql->one('sis_academic_credits', $gradeScope) ||
    $recordedEvents !== $sis->sql->rows('sis_history_events')
) {
    throw new RuntimeException('Institutional grade recovery did not restore the original approval evidence.');
}

$unitsInput = $gradeProjectionInput + ['--credit-units' => true];
$sis->sql->update('sis_academic_credits', ['attempted_milli' => 3000, 'completed_milli' => 3000], $gradeScope);
$console->setAutoExit(false);
try {
    $runGradeRecovery($unitsInput, 3, 'needs_reconciliation');
    $runGradeRecovery($unitsInput + ['--apply' => true], 1, 'maintenance_required');
    $recoveryMode->down();
    $runGradeRecovery($unitsInput + ['--apply' => true], 0, 'applied');
    $runGradeRecovery($unitsInput, 0, 'ready');
} finally {
    $recoveryMode->up();
    $console->setAutoExit($autoExit);
}
if (
    $recoveryCredit !== $sis->sql->one('sis_academic_credits', $gradeScope) ||
    $recordedEvents !== $sis->sql->rows('sis_history_events') ||
    $unitMoney !== $sis->financialEvents()
) {
    throw new RuntimeException('Grade-unit recovery did not preserve the approval or original charge.');
}

$missingCreditInput = $gradeProjectionInput + ['--missing-credit' => true];
$sis->sql->execute('DELETE FROM sis_academic_credits WHERE id = ?', [$recoveryCredit['id']]);
$console->setAutoExit(false);
try {
    $runGradeRecovery($missingCreditInput + ['--credit-units' => true], 2, 'invalid_input');
    $runGradeRecovery($missingCreditInput, 3, 'needs_reconciliation');
    $runGradeRecovery($missingCreditInput + ['--apply' => true], 1, 'maintenance_required');
    $recoveryMode->down();
    $runGradeRecovery($missingCreditInput + ['--apply' => true], 0, 'applied');
    $runGradeRecovery($missingCreditInput, 0, 'ready');
} finally {
    $recoveryMode->up();
    $console->setAutoExit($autoExit);
}
if (
    $recoveryCredit !== $sis->sql->one('sis_academic_credits', $gradeScope) ||
    $recordedEvents !== $sis->sql->rows('sis_history_events') ||
    $unitMoney !== $sis->financialEvents() ||
    $sis->sql->rows('sis_academic_updates', ['credit_id' => $recoveryCredit['id']]) !== []
) {
    throw new RuntimeException('Missing-credit recovery changed accepted decisions or reissued a notice.');
}

// The same real routes handle a retained late-withdrawal grade without reopening it.
$sis->access->staff = true;
$student = $sis->student($sis->user());
$section = $sis->section(faculty: $sis->access->actor);
$enrollment = $sis->service->register($student->id, $section->id, true);
$base = "/sis/sections/" . $section->id->value . "/final-grades";
$sis->publishDropPolicy(
    $sis->term,
    -1,
    new \Domain\Registration\ValueObject\DropWindows([["through" => null, "grade_code" => "W"]]),
);
$sis->clock->time = new DateTimeImmutable("2026-09-02T12:00:00-07:00");
$sis->service->drop($student->id, $section->id);
$preserved = [$sis->financialEvents(), $sis->sql->rows("sis_enrollments")];
$sis->access->staff = false;
$data = [
    "student_id" => $student->id->value,
    "enrollment_id" => $enrollment->id->value,
    "grade_id" => $grades["B"],
    "version" => $sis->sql->one("sis_academic_credits", ["source_id" => $enrollment->id->value])["version"],
    "reason" => "Fictional withdrawn-grade review.",
];
if ($teachingPost($base . "/review/", $data)->getStatusCode() !== 403) {
    throw new RuntimeException("Ordinary grading duties permitted a withdrawn-grade correction.");
}
$sis->access->grants[] = "sis:gradebook:closed";
$review = $teachingPost($base . "/review/", $data);
$body = json_decode((string) $review->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($review->getStatusCode() !== 200 || ($body["withdrawal_grade_correction"] ?? null) !== true) {
    throw new RuntimeException("The real grade route did not identify a withdrawn-grade correction.");
}
$submitted = $teachingPost($base . "/commit/", [
    "student_id" => $student->id->value,
    "review_token" => $body["review_token"],
]);
$receipt = json_decode((string) $submitted->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($submitted->getStatusCode() !== 200) {
    throw new RuntimeException("The real grade route failed to request the withdrawn-grade correction.");
}
$sis->access->actor = $sis->user();
$id = $receipt["operation_id"];
$review = $teachingPost("/sis/grade-changes/" . $id . "/review/", [
    "outcome" => "approved",
    "reason" => "Fictional independent withdrawn-grade review.",
]);
$body = json_decode((string) $review->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $review->getStatusCode() !== 200 ||
    $teachingPost("/sis/grade-changes/" . $id . "/commit/", [
        "review_token" => $body["review_token"],
    ])->getStatusCode() !== 200
) {
    throw new RuntimeException("The actual independent withdrawn-grade approval failed.");
}
$credit = $sis->sql->one("sis_academic_credits", ["source_id" => $enrollment->id->value]);
if (
    $credit["grade_id"] !== $grades["B"] ||
    $credit["status"] !== "W" ||
    $credit["completed_milli"] !== 0 ||
    $preserved !== [$sis->financialEvents(), $sis->sql->rows("sis_enrollments")]
) {
    throw new RuntimeException("The browser workflow changed protected withdrawal facts.");
}
// Source corrections share the same withdrawn record and existing private, CSRF-protected routes.
$sourceGrantsBefore = $sis->access->grants;
$sis->access->staff = true;
$sourcePublication = $sis->publishCourse($section->courseId);
$sis->access->staff = false;
$sis->access->grants = ["sis:gradebook:amend", "sis:student:read", "sis:gradebook:closed"];
$sourceBase = "/sis/sections/" . $section->id->value . "/students/" . $student->id->value;
foreach (["course-publication", "academic-dates", "academic-details", "course-correction"] as $sourceKind) {
    $sourceCredit = $sis->sql->one("sis_academic_credits", ["source_id" => $enrollment->id->value]);
    $sourceData = [
        "enrollment_id" => $enrollment->id->value,
        "version" => $sourceCredit["version"],
        "reason" => "Fictional withdrawn source evidence.",
    ];
    if ($sourceKind === "course-publication" || $sourceKind === "course-correction") {
        $sourceData += ["course_version_id" => $sourcePublication->value, "effective_on" => "2026-09-02"];
    } else {
        $sourceData += ["academic_on" => "2026-08-01", "completed_on" => null];
        if (
            $teachingPost(
                $sourceBase . "/academic-dates/review/",
                array_replace($sourceData, [
                    "completed_on" => "2026-08-30",
                ]),
            )->getStatusCode() !== 422
        ) {
            throw new RuntimeException("A withdrawn record was marked completed through the date route.");
        }
    }
    if ($sourceKind === "academic-details") {
        $postingTerm = \Domain\Shared\ValueObject\EntityId::generate()->value;
        $termFacts = $sis->sql->one("sis_terms", ["id" => $sis->term->value]);
        $sis->sql->insert(
            "sis_terms",
            array_replace($termFacts, ["id" => $postingTerm, "code" => "26/POST"]),
        );
        $sourceData += ["posting_term_id" => $postingTerm, "effective_on" => "2026-09-02"];
        if ($teachingPost($sourceBase . "/academic-details/review/", $sourceData)->getStatusCode() !== 403) {
            throw new RuntimeException("A posting correction bypassed independent placement authority.");
        }
        $sis->access->grants[] = "sis:academic:placement:amend";
        $missingDate = $sourceData;
        unset($missingDate["completed_on"]);
        if ($teachingPost($sourceBase . "/academic-details/review/", $missingDate)->getStatusCode() !== 422) {
            throw new RuntimeException("An omitted nullable date silently cleared an academic fact.");
        }
    }
    if ($sourceKind === "course-correction") {
        $sis->access->staff = true;
        $targetCourse = $sis->section()->courseId;
        $targetVersion = $sis->publishCourse($targetCourse);
        $sis->access->staff = false;
        $sourceData["course_id"] = $targetCourse->value;
        $sourceData["course_version_id"] = $targetVersion->value;
        if ($teachingPost($sourceBase . "/course-publication/review/", $sourceData)->getStatusCode() !== 403) {
            throw new RuntimeException("Grade authority bypassed independent awarded-course authority.");
        }
        $sis->access->grants[] = "sis:academic:course:amend";
    }
    $sourcePath = $sourceBase . "/" . ($sourceKind === "course-correction" ? "course-publication" : $sourceKind) . "/";
    $unprotectedSource = new \Qubus\Http\ServerRequest(
        [],
        [],
        "https://campus.example.invalid" . $sourcePath . "review/",
        "POST",
    );
    if ($app->router->match($unprotectedSource->withParsedBody($sourceData))->getStatusCode() !== 403) {
        throw new RuntimeException("A withdrawn source review bypassed CSRF.");
    }
    $sis->access->grants = ["sis:gradebook:amend", "sis:student:read"];
    if ($teachingPost($sourcePath . "review/", $sourceData)->getStatusCode() !== 403) {
        throw new RuntimeException("The source review bypassed closed-record authority.");
    }
    $sis->access->grants[] = "sis:gradebook:closed";
    if ($sourceKind === "academic-details") {
        $sis->access->grants[] = "sis:academic:placement:amend";
    }
    if ($sourceKind === "course-correction") {
        $sis->access->grants[] = "sis:academic:course:amend";
    }
    $sourceResponse = $teachingPost($sourcePath . "review/", $sourceData);
    $sourceReview = json_decode((string) $sourceResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
    if (
        $sourceResponse->getStatusCode() !== 200 ||
        !isset($sourceReview["review_token"]) ||
        !str_contains($sourceResponse->getHeaderLine("Cache-Control"), "no-store")
    ) {
        throw new RuntimeException("The withdrawn source review failed its private provider boundary.");
    }
    $sourceCommit = ["review_token" => $sourceReview["review_token"]];
    $unprotectedCommit = new \Qubus\Http\ServerRequest(
        [],
        [],
        "https://campus.example.invalid" . $sourcePath . "commit/",
        "POST",
    );
    if ($app->router->match($unprotectedCommit->withParsedBody($sourceCommit))->getStatusCode() !== 403) {
        throw new RuntimeException("A withdrawn source confirmation bypassed CSRF.");
    }
    $sis->access->grants = ["sis:gradebook:amend", "sis:student:read"];
    if ($teachingPost($sourcePath . "commit/", $sourceCommit)->getStatusCode() !== 403) {
        throw new RuntimeException("Source confirmation ignored revoked closed-record authority.");
    }
    $sis->access->grants[] = "sis:gradebook:closed";
    if ($sourceKind === "academic-details") {
        $sis->access->grants[] = "sis:academic:placement:amend";
    }
    if ($sourceKind === "course-correction") {
        $sis->access->grants[] = "sis:academic:course:amend";
    }
    $sourceSaved = $teachingPost($sourcePath . "commit/", $sourceCommit);
    $sourceRetry = $teachingPost($sourcePath . "commit/", $sourceCommit);
    if (
        $sourceSaved->getStatusCode() !== 200 ||
        $sourceRetry->getStatusCode() !== 200 ||
        (string) $sourceSaved->getBody() !== (string) $sourceRetry->getBody() ||
        !str_contains($sourceSaved->getHeaderLine("Cache-Control"), "no-store") ||
        $preserved !== [$sis->financialEvents(), $sis->sql->rows("sis_enrollments")]
    ) {
        throw new RuntimeException(
            "The withdrawn source confirmation changed protected facts or its retry result.",
        );
    }
}
$bindingScope = ['id' => $sourceCredit['id']];
$binding = $sis->sql->one('sis_credit_course_versions', $bindingScope);
$awardedCredit = $sis->sql->one('sis_academic_credits', $bindingScope);
$journal = $sis->sql->rows('sis_history_events');
$sis->sql->execute('DELETE FROM sis_credit_course_versions WHERE id = ?', [$sourceCredit['id']]);
$command = 'sis:projections:institutional-course';
$console = $kernel->all()[$command]->getApplication();
$autoExit = $console->isAutoExitEnabled();
$console->setAutoExit(false);
$input = ['command' => $command, '--credit' => $sourceCredit['id'], '--json' => true];
try {
    $runGradeRecovery($input, 3, 'needs_reconciliation');
    $runGradeRecovery($input + ['--apply' => true], 1, 'maintenance_required');
    $recoveryMode->down();
    $runGradeRecovery($input + ['--apply' => true], 0, 'applied');
    $runGradeRecovery($input, 0, 'ready');
} finally {
    $recoveryMode->up();
    $console->setAutoExit($autoExit);
}
if (
    $binding !== $sis->sql->one('sis_credit_course_versions', $bindingScope) ||
    $awardedCredit !== $sis->sql->one('sis_academic_credits', $bindingScope) ||
    $journal !== $sis->sql->rows('sis_history_events')
) {
    throw new RuntimeException('Awarded-course recovery changed the accepted withdrawal credit or journal.');
}
$sis->access->grants = $sourceGrantsBefore;
// Older withdrawn projections may have a W marker without a retained definition.
$sis->access->staff = true;
$student = $sis->student($sis->user());
$section = $sis->section();
$enrollmentId = \Domain\Shared\ValueObject\EntityId::generate()->value;
$creditId = \Domain\Shared\ValueObject\EntityId::generate()->value;
$sis->sql->insert("sis_enrollments", [
    "id" => $enrollmentId,
    "student_id" => $student->id->value,
    "section_id" => $section->id->value,
    "term_id" => $sis->term->value,
    "status" => "W",
    "registered_at" => "2026-08-01T17:00:00.000000Z",
    "status_at" => "2026-09-02T17:00:00.000000Z",
    "version" => 3,
]);
$sis->sql->insert("sis_academic_credits", [
    "id" => $creditId,
    "student_id" => $student->id->value,
    "course_id" => $section->courseId->value,
    "term_id" => $sis->term->value,
    "source_id" => $enrollmentId,
    "credit_type" => "institutional",
    "course_code" => "TEST.101",
    "course_title" => "Fictional earlier withdrawal",
    "attempted_milli" => 3000,
    "completed_milli" => 1000,
    "grade_points_milli" => 9999,
    "grade_id" => null,
    "status" => "W",
    "version" => 4,
]);
$sis->access->staff = false;
$preserved = [$sis->financialEvents(), $sis->sql->rows("sis_enrollments")];
$base = "/sis/sections/" . $section->id->value . "/final-grades";
$data = [
    "student_id" => $student->id->value,
    "enrollment_id" => $enrollmentId,
    "grade_id" => $grades["B"],
    "version" => 4,
    "reason" => "Fictional institutional records establish B; earlier definition unknown.",
];
if ($teachingPost($base . "/review/", $data)->getStatusCode() !== 422) {
    throw new RuntimeException("Missing withdrawal evidence confirmation was not required.");
}
$data["grade_evidence"] = true;
if ($teachingPost($base . "/review/", $data)->getStatusCode() !== 422) {
    throw new RuntimeException("Grade evidence silently authorized credit-quantity reconciliation.");
}
$data["reconcile_withdrawal_quantities"] = true;
$review = $teachingPost($base . "/review/", $data);
$body = json_decode((string) $review->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $review->getStatusCode() !== 200 ||
    ($body["missing_withdrawal_grade"] ?? null) !== true ||
    ($body["withdrawal_quantity_reconciliation"] ?? null) !== true ||
    ($body["withdrawal_quantities"]["expected_grade_points_milli"] ?? null) !== 9000 ||
    ($body["requires_approval"] ?? null) !== true
) {
    throw new RuntimeException("The real route did not preserve missing-grade scope and approval policy.");
}
$submitted = $teachingPost($base . "/commit/", [
    "student_id" => $student->id->value,
    "review_token" => $body["review_token"],
]);
$receipt = json_decode((string) $submitted->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $submitted->getStatusCode() !== 200 ||
    $sis->sql->one("sis_academic_credits", ["id" => $creditId])["grade_id"] !== null ||
    $sis->sql->one("sis_academic_credits", ["id" => $creditId])["completed_milli"] !== 1000
) {
    throw new RuntimeException("Missing-grade submission bypassed independent approval.");
}
$id = $receipt["operation_id"];
$sis->access->actor = $sis->user();
$review = $teachingPost("/sis/grade-changes/" . $id . "/review/", [
    "outcome" => "approved",
    "reason" => "Fictional independent verification of retained evidence.",
]);
$body = json_decode((string) $review->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $review->getStatusCode() !== 200 ||
    $teachingPost("/sis/grade-changes/" . $id . "/commit/", [
        "review_token" => $body["review_token"],
    ])->getStatusCode() !== 200
) {
    throw new RuntimeException("The real missing-grade approval failed.");
}
$credit = $sis->sql->one("sis_academic_credits", ["id" => $creditId]);
if (
    $credit["grade_id"] !== $grades["B"] ||
    $credit["status"] !== "W" ||
    $credit["completed_milli"] !== 0 ||
    $credit["grade_points_milli"] !== 9000 ||
    $preserved !== [$sis->financialEvents(), $sis->sql->rows("sis_enrollments")]
) {
    throw new RuntimeException("Resolving the missing grade changed protected withdrawal facts.");
}
$sis->access->grants = [];
$sis->access->actor = $sis->admissions->person($student->personId)->ownerUserId;
if ($teachingPost("/sis/grade-changes/", [])->getStatusCode() !== 403) {
    throw new RuntimeException("Student ownership exposed the protected registrar worklist.");
}
