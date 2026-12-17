<?php

declare(strict_types=1);

$section = $moodleGradeFixture->offering->section->id;
$base = "/sis/moodle/grade-imports/" . $section->value . "/";
$decodeMoodleGrade = static function (
    \Psr\Http\Message\ResponseInterface $response,
): array {
    if ($response->getStatusCode() !== 200) {
        throw new RuntimeException(
            "Moodle grade route returned HTTP " . $response->getStatusCode(),
        );
    }
    return json_decode(
        (string) $response->getBody(),
        true,
        flags: JSON_THROW_ON_ERROR,
    );
};
$readMoodleGrade = static function (string $path) use (
    $app,
    $get,
): \Psr\Http\Message\ResponseInterface {
    $response = $app->router->match(
        $get->withUri(
            new \Laminas\Diactoros\Uri(
                "https://campus.example.invalid" . $path,
            ),
        ),
    );
    if (
        !str_contains($response->getHeaderLine("Cache-Control"), "no-store") ||
        $response->hasHeader("phpdebugbar-id")
    ) {
        throw new RuntimeException("Private Moodle grade read lost privacy.");
    }
    return $response;
};
$page = $decodeMoodleGrade($teachingPost($base . "page/", []));
$decodeMoodleGrade(
    $teachingPost($base . "request/", [
        "request_id" => $page["request_id"],
        "revision" => $page["revision"],
        "reason" => "Fictional HTTP intake.",
    ]),
);
if ($moodleGradeFixture->remote->calls !== 0) {
    throw new RuntimeException("The browser request ran an import.");
}
$worker = $app->make(\Domain\Lms\Service\MoodleGradeImportWorker::class);
if (
    $worker->runOne() !== "grade_observed" ||
    $worker->runOne() !== "intake_complete"
) {
    throw new RuntimeException("Configured worker providers failed.");
}
$page = $decodeMoodleGrade($teachingPost($base . "page/", []));
$candidate = $page["items"][0];
if ($page['section_id'] !== $section->value || $page['after'] !== null || $candidate['section_id'] !== $section->value) {
    throw new RuntimeException('Moodle intake page did not identify its exact section and cursor.');
}
$after = $decodeMoodleGrade($teachingPost($base . 'page/', ['after' => $candidate['id']]));
if ($after['section_id'] !== $section->value || $after['after'] !== $candidate['id'] || $after['items'] !== []) {
    throw new RuntimeException('Moodle intake did not preserve its selected continuation.');
}
$record = $decodeMoodleGrade($readMoodleGrade($base . $candidate["id"] . "/"));
$review = $decodeMoodleGrade(
    $teachingPost($base . $candidate["id"] . "/review/", [
        "action" => "accept",
        "revision" => $candidate["revision"],
        "grade_id" => $record["choices"]["items"][0]["id"],
        "reason" => str_repeat("学", 1000),
    ]),
);
$reviewed = ["review_token" => $review["review_token"]];
$receiptPath = $base . $candidate["id"] . "/receipt/";
if ($teachingPost($receiptPath, $reviewed)->getStatusCode() !== 404) {
    throw new RuntimeException("A Moodle grade review appeared as an accepted receipt.");
}
$confirmed = $decodeMoodleGrade($teachingPost($base . $candidate["id"] . "/confirm/", $reviewed));
$receipt = $decodeMoodleGrade($teachingPost($receiptPath, $reviewed));
if ($receipt !== $confirmed || $receipt['operation_id'] !== $review['operation_id']) {
    throw new RuntimeException('Moodle grade receipt did not match the accepted review.');
}
$current = $decodeMoodleGrade($readMoodleGrade($base . $candidate["id"] . "/"));
if ($current['decision_operation_id'] !== $receipt['operation_id']) {
    throw new RuntimeException('Current Moodle grade result did not match the accepted decision.');
}
$found = $decodeMoodleGrade($teachingPost($receiptPath . 'find/', ['operation_id' => $receipt['operation_id']]));
if (
    $found['candidate_id'] !== $candidate['id'] || $found['operation_id'] !== $receipt['operation_id']
    || $found['student_id'] !== $candidate['student_id'] || $found['section_id'] !== $section->value
    || array_key_exists('reason', $found)
) {
    throw new RuntimeException('Moodle reference lookup returned a mismatched or overly detailed receipt.');
}
$notices = $decodeMoodleGrade(
    $readMoodleGrade("/sis/moodle/grade-imports/notices/"),
);
if (count($notices["items"]) !== 1) {
    throw new RuntimeException("Completion notification missing.");
}
$notice = $notices["items"][0];
$decodeMoodleGrade(
    $teachingPost(
        "/sis/moodle/grade-imports/notices/" . $notice["id"] . "/read/",
        ["revision" => 1],
    ),
);
$decodeMoodleGrade(
    $teachingPost(
        "/sis/moodle/grade-imports/notices/" . $notice["id"] . "/delete/",
        ["revision" => 2],
    ),
);
$sis->access->staff = false;
$sis->access->grants = ["sis:moodle:manage", "sis:student:read"];
if (
    $readMoodleGrade($base . $candidate["id"] . "/")->getStatusCode() !== 403
    || $teachingPost($receiptPath, $reviewed)->getStatusCode() !== 403
) {
    throw new RuntimeException(
        "Grade import lost its conjunctive staff duties.",
    );
}
