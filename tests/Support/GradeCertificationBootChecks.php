<?php

declare(strict_types=1);

$student = $sis->student($sis->user());
$section = $sis->section(faculty: $sis->access->actor);
$sis->service->register($student->id, $section->id);
$sis->gradeScale([
    [
        "code" => "A",
        "min_score_milli" => 0,
        "max_score_milli" => 100000,
        "points_milli" => 4000,
        "passes" => true,
        "counts_gpa" => true,
    ],
]);
$grade = new \Domain\Shared\ValueObject\EntityId($sis->sql->rows("sis_grades")[0]["id"]);
$r = $sis->gradebook()->reviewFinalGrade($student->id, $section->id, $grade, 0);
$sis->gradebook()->commitFinalGrade($student->id, $section->id, $r["review_token"]);
$base = "/sis/sections/" . $section->id->value . "/grade-certification/";
$read = static function (string $path) use ($app, $get): array {
    $response = $app->router->match(
        $get->withUri(new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $path)),
    );
    if (
        $response->getStatusCode() !== 200 ||
        !str_contains($response->getHeaderLine("Cache-Control"), "private, no-store") ||
        $response->hasHeader("phpdebugbar-id")
    ) {
        throw new RuntimeException(
            "A private class-certification route lost authorization, cache or debug protections.",
        );
    }
    return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
};
if (!$read($base)["ready"]) {
    throw new RuntimeException("Posted class grades were not ready.");
}
$reviewResponse = $teachingPost($base . "review/", [
    "reason" => "Fictional class-wide grade certification.",
    "acknowledged_history_gaps" => true,
]);
if ($reviewResponse->getStatusCode() !== 200) {
    throw new RuntimeException("Class certification review failed.");
}
$review = json_decode((string) $reviewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
$confirm = $teachingPost($base . "confirm/", $review);
if ($confirm->getStatusCode() !== 200 || count($read($base . "history/")["items"]) !== 1) {
    throw new RuntimeException("Class certification was not retained.");
}
$detailPath = $base . "history/" . $review["operation_id"] . "/";
if ($read($detailPath)["rows"][0]["grade_code"] !== "A") {
    throw new RuntimeException("Retained class grade lost.");
}
$summaryTable = 'sis_grade_certification_views';
$summaryKey = ['id' => $review['operation_id']];
$summaryOriginal = $sis->sql->one($summaryTable, $summaryKey);
$protected = EventStoreFixture::historyDigest($sis->sql);
$sis->sql->update($summaryTable, ['student_count' => 999], $summaryKey);
if ($read($base . 'history/')['items'][0]['student_count'] !== 1) {
    throw new RuntimeException('A damaged certification summary overrode protected history.');
}
$sis->sql->execute('DELETE FROM sis_grade_certification_views WHERE id = ?', [$review['operation_id']]);
if (count($read($base . 'history/')['items']) !== 1) {
    throw new RuntimeException('Missing summaries hid an already recorded certification.');
}
$console = $kernel->all()['sis:projections:grade-certifications']->getApplication();
$autoExit = $console->isAutoExitEnabled();
$console->setAutoExit(false);
$mode = \Application\Provider\MaintenanceServiceProvider::mode($app);
$input = ['command' => 'sis:projections:grade-certifications', '--section' => $section->id->value, '--json' => true];
$run = static function (array $options, int $exit, string $status) use ($kernel): void {
    $output = new \Symfony\Component\Console\Output\BufferedOutput();
    $code = $kernel->handle(new \Symfony\Component\Console\Input\ArrayInput($options), $output);
    if ($code !== $exit || json_decode($output->fetch(), true, flags: JSON_THROW_ON_ERROR) !== ['status' => $status]) {
        throw new RuntimeException('Grade certification recovery returned an unexpected or non-minimized status.');
    }
};
$run($input, 3, 'needs_reconciliation');
$run($input + ['--apply' => true], 1, 'maintenance_required');
$mode->down();
try {
    $run($input + ['--apply' => true], 0, 'applied');
    $run($input, 0, 'ready');
} finally {
    $mode->up();
    $console->setAutoExit($autoExit);
}
if (
    $summaryOriginal !== $sis->sql->one($summaryTable, $summaryKey) ||
    $protected !== EventStoreFixture::historyDigest($sis->sql)
) {
    throw new RuntimeException('Certification recovery changed protected history or restored the wrong view.');
}

$sis->access->staff = false;
$sis->access->grants = ["sis:gradebook:certify"];
$response = $app->router->match(
    $get->withUri(new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $detailPath)),
);
if ($response->getStatusCode() !== 403) {
    throw new RuntimeException("Faculty reopened restricted archived student facts.");
}
if (!$read($base)["ready"]) {
    throw new RuntimeException("Assigned certifier lost readiness scope.");
}
$sis->access->grants = [];
$response = $app->router->match(
    $get->withUri(new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $base)),
);
if ($response->getStatusCode() !== 403) {
    throw new RuntimeException("Unassigned certification duty was bypassed.");
}
echo "Class certification checks passed.\n";
