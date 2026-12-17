<?php

declare(strict_types=1);

use Domain\Shared\ValueObject\EntityId;
use Domain\Tuition\Service\TuitionLedger;

$decode = static function (\Psr\Http\Message\ResponseInterface $r): array {
    if (
        $r->getStatusCode() !== 200 ||
        !str_contains($r->getHeaderLine("Cache-Control"), "no-store") ||
        $r->hasHeader("phpdebugbar-id")
    ) {
        throw new RuntimeException(
            "Refund HTTP boundary failed: " . $r->getStatusCode(),
        );
    }
    return json_decode(
        (string) $r->getBody(),
        true,
        flags: JSON_THROW_ON_ERROR,
    );
};
$read = static fn(
    string $path,
): \Psr\Http\Message\ResponseInterface => $app->router->match(
    $get->withUri(
        new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $path),
    ),
);
$student = $sis->student();
$r = $sis
    ->tuition()
    ->reviewSchedule(
        null,
        0,
        "Fictional HTTP tuition",
        "USD",
        $tuitionFixture->income,
        [
            [
                "from_milli" => 0,
                "through_milli" => 999999,
                "flat_minor" => 0,
                "rate_minor" => 10000,
                "rate_from_milli" => 0,
            ],
        ],
        "Fictional HTTP tuition schedule.",
    );
$schedule = new EntityId($sis->tuition()->confirm($r["review_token"])["id"]);
$r = $sis
    ->tuition()
    ->reviewAssignment(
        "term",
        $sis->term,
        $schedule,
        0,
        "Fictional term tuition.",
    );
$sis->tuition()->confirm($r["review_token"]);
$r = $decode(
    $teachingPost("/sis/tuition/refunds/policy/review/", [
        "id" => null,
        "version" => 0,
        "name" => "Fictional HTTP refund",
        "term_tuition" => true,
        "section_fee" => true,
        "credit_fee" => false,
        "term_fee" => true,
        "periods" => [["through_day" => 30, "basis_points" => 5000]],
        "reason" => "Fictional HTTP refund publication.",
    ]),
);
if (!in_array("term_fee", $r["definition"]["sources"], true)) {
    throw new RuntimeException("Flat term fee choice was not retained by the HTTP review.");
}
$policy = $decode(
    $teachingPost("/sis/tuition/refunds/confirm/", [
        "review_token" => $r["review_token"],
    ]),
);
$receiptPath = '/sis/tuition/refunds/settings/receipt/';
$sourceReference = $r['operation_id'];
$withoutCsrf = $get->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $receiptPath))
    ->withMethod('POST')->withParsedBody(['operation_id' => $sourceReference]);
if ($app->router->match($withoutCsrf)->getStatusCode() !== 403) {
    throw new RuntimeException('Refund policy publication lookup lost CSRF protection.');
}
$policyReceipt = $decode($teachingPost($receiptPath, ['operation_id' => $sourceReference]))['receipt'];
if ($policyReceipt['id'] !== $policy['id'] || $policyReceipt['operation_id'] !== $sourceReference) {
    throw new RuntimeException('Refund policy publication lookup returned the wrong record.');
}
$r = $decode(
    $teachingPost("/sis/tuition/refunds/assignment/review/", [
        "scope" => "schedule",
        "scope_id" => $schedule->value,
        "mode" => "policy",
        "policy_id" => $policy["id"],
        "version" => 0,
        "reason" => "Fictional default refund.",
    ]),
);
$decode(
    $teachingPost("/sis/tuition/refunds/confirm/", [
        "review_token" => $r["review_token"],
    ]),
);
$section = $sis->section(fee: 1000);
$sis->service->register($student->id, $section->id, true);
$bill = TuitionLedger::billId($student->id, $sis->term);
$detail = $sis->tuition()->bill($bill);
$r = $sis->tuition()->reviewInvoice(
    $bill,
    $detail["version"],
    array_map(
        static fn(array $l): array => [
            "key" => $l["key"],
            "minor" => $l["minor"],
        ],
        $detail["lines"],
    ),
    "2026-08-31",
    "Fictional HTTP invoice.",
);
$sis->tuition()->confirm($r["review_token"]);
$sis->legacyGrade(
    new \Domain\Gradebook\GradeDefinition(
        EntityId::generate(),
        "W",
        0,
        false,
        false,
    ),
);
$sis->clock->time = new DateTimeImmutable("2026-08-20T12:00:00-07:00");
$r = $sis->drops->review($student->id, $section->id);
$drop = $sis->drops->commit(
    $student->id,
    $section->id,
    new EntityId($r["enrollment_id"]),
    $r["version"],
    new EntityId($r["operation_id"]),
    $r["revision"],
    $r["effective_on"],
);
$id = $drop["tuition_refund"]["id"];
$case = $decode($read("/sis/tuition/refunds/" . $id . "/"));
$r = $decode(
    $teachingPost("/sis/tuition/refunds/" . $id . "/review/", [
        "version" => $case["version"],
        "action" => "approve",
        "lines" => array_map(
            static fn(array $l): array => [
                "source_id" => $l["source_id"],
                "minor" => $l["minor"],
            ],
            $case["lines"],
        ),
        "reason" => "Fictional reviewed HTTP credit.",
    ]),
);
$decode(
    $teachingPost("/sis/tuition/refunds/confirm/", [
        "review_token" => $r["review_token"],
    ]),
);
$owner = $decode($read("/portal/api/tuition/refunds/" . $id . "/"));
if ($owner["status"] !== "approved" || isset($owner["lines"][0]["source_id"])) {
    throw new RuntimeException(
        "Owner credit status lost its privacy or accepted amount.",
    );
}
$decode($read("/sis/tuition/refunds/"));
$decode($read("/sis/tuition/refunds/policies/"));
$decode($read("/sis/tuition/refunds/policies/" . $policy["id"] . "/"));
$ownerRequest = $get
    ->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid/portal/api/tuition/refunds/'))
    ->withQueryParams(['bill_id' => $bill->value]);
$ownerList = $decode($app->router->match($ownerRequest));
if (count($ownerList['items']) !== 1 || $ownerList['items'][0]['status'] !== 'approved') {
    throw new RuntimeException('The owner bill list lost its accepted credit.');
}
$sis->access->actor = $sis->user();
if (
    $read("/portal/api/tuition/refunds/" . $id . "/")->getStatusCode() !== 403
) {
    throw new RuntimeException("Staff authority bypassed refund ownership.");
}
$sis->access->actor = $originalSubmissionActor;
$sis->access->staff = false;
$sis->access->grants = ["sis:finance:read"];
if (
    $read("/sis/tuition/refunds/")->getStatusCode() !== 403 ||
    $teachingPost("/sis/tuition/refunds/confirm/", [
        "review_token" => $r["review_token"],
    ])->getStatusCode() !== 403
) {
    throw new RuntimeException(
        "Refund duties were not independently enforced.",
    );
}
$sis->access->staff = true;
