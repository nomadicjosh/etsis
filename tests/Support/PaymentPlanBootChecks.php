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
            "Payment-plan HTTP boundary failed: " . $r->getStatusCode(),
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
$r = $sis->tuition()->reviewSchedule(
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
    $teachingPost("/sis/tuition/plans/template/review/", [
        "id" => null,
        "version" => 0,
        "name" => "Fictional HTTP installments",
        "currency" => "USD",
        "term_tuition" => true,
        "term_fee" => false,
        "section_fee" => true,
        "credit_fee" => false,
        "periods" => [
            ["due_day" => 30, "basis_points" => 5000],
            ["due_day" => 60, "basis_points" => 5000],
        ],
        "reason" => "Fictional HTTP plan template.",
    ]),
);
$template = $decode(
    $teachingPost("/sis/tuition/plans/confirm/", [
        "review_token" => $r["review_token"],
    ]),
);
$settingReceiptPath = '/sis/tuition/plans/settings/receipt/';
$templateReference = $r['operation_id'];
$withoutCsrf = $get->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $settingReceiptPath))
    ->withMethod('POST')->withParsedBody(['operation_id' => $templateReference]);
if ($app->router->match($withoutCsrf)->getStatusCode() !== 403) {
    throw new RuntimeException('Payment plan publication lookup lost CSRF protection.');
}
$templateReceipt = $decode($teachingPost($settingReceiptPath, ['operation_id' => $templateReference]))['receipt'];
if (
    $templateReceipt['kind'] !== 'templates' || $templateReceipt['id'] !== $template['id'] ||
    $templateReceipt['operation_id'] !== $templateReference || $templateReceipt['version'] !== 1
) {
    throw new RuntimeException('Payment plan template publication receipt did not match the reviewed record.');
}
$r = $decode(
    $teachingPost("/sis/tuition/plans/assignment/review/", [
        "schedule_id" => $schedule->value,
        "template_id" => $template["id"],
        "version" => 0,
        "reason" => "Fictional HTTP default plan.",
    ]),
);
$decode(
    $teachingPost("/sis/tuition/plans/confirm/", [
        "review_token" => $r["review_token"],
    ]),
);
$assignmentReceipt = $decode($teachingPost($settingReceiptPath, [
    'operation_id' => $r['operation_id'],
    'schedule_id' => $schedule->value,
]))['receipt'];
if (
    $assignmentReceipt['schedule_id'] !== $schedule->value ||
    $assignmentReceipt['definition']['template_id'] !== $template['id']
) {
    throw new RuntimeException('Payment plan schedule receipt did not match its reviewed template.');
}
$section = $sis->section(fee: 1000);
$sis->service->register($student->id, $section->id, true);
$bill = TuitionLedger::billId($student->id, $sis->term);
$detail = $sis->tuition()->bill($bill);
$r = $sis
    ->tuition()
    ->reviewInvoice(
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
$path = "/portal/api/tuition/plans/bills/" . $bill->value . "/";
$owner = $decode($read($path));
if ($owner["plan"] !== null || !$owner["can_request"]) {
    throw new RuntimeException("The plan activated without staff acceptance.");
}
$decode(
    $teachingPost($path . "request/", [
        "operation_id" => $owner["request_operation_id"],
        "version" => 0,
        "installment_count" => 3,
        "first_due_on" => "2026-08-31",
        "note" => "",
    ]),
);
$request = $decode($read($path))["request"];
$decode($read("/sis/tuition/plans/requests/"));
$quote = $get
    ->withUri(
        new \Laminas\Diactoros\Uri(
            "https://campus.example.invalid/sis/tuition/plans/bills/" .
                $bill->value .
                "/quote/",
        ),
    )
    ->withQueryParams(["selection" => "default"]);
$q = $decode($app->router->match($quote));
$r = $decode(
    $teachingPost("/sis/tuition/plans/bills/" . $bill->value . "/review/", [
        "version" => 0,
        "selection" => "default",
        "template_id" => null,
        "request_id" => $request["request_id"],
        "installments" => $q["definition"]["installments"],
        "reason" => "Fictional HTTP accepted arrangement.",
    ]),
);
$decode(
    $teachingPost("/sis/tuition/plans/confirm/", [
        "review_token" => $r["review_token"],
    ]),
);
$owner = $decode($read($path));
if (
    $owner["request"]["status"] !== "accepted" ||
    $owner["plan"]["status"] !== "active" ||
    isset($owner["account_id"]) ||
    isset($owner["plan"]["sources"][0]["source_id"])
) {
    throw new RuntimeException("Owner plan privacy or approval was lost.");
}
$decode($read("/sis/tuition/plans/templates/"));
$decode($read("/sis/tuition/plans/templates/" . $template["id"] . "/"));
$decode($read("/sis/tuition/plans/assignment/" . $schedule->value . "/"));
$sis->access->actor = $sis->user();
if (
    $read($path)->getStatusCode() !== 403 ||
    $teachingPost($path . "request/", [
        "operation_id" => EntityId::generate()->value,
        "version" => 2,
        "installment_count" => 2,
        "first_due_on" => "2026-08-31",
        "note" => "Fictional wrong owner.",
    ])->getStatusCode() !== 403
) {
    throw new RuntimeException("Staff privileges bypassed owner plan scope.");
}
$sis->access->actor = $originalSubmissionActor;
$sis->access->staff = false;
$sis->access->grants = ["sis:finance:read"];
if (
    $read("/sis/tuition/plans/requests/")->getStatusCode() !== 403 ||
    $teachingPost("/sis/tuition/plans/confirm/", [
        "review_token" => $r["review_token"],
    ])->getStatusCode() !== 403
) {
    throw new RuntimeException("Missing student/post duties were accepted.");
}
$sis->access->staff = true;
if (
    $app->router
        ->match(
            $post->withUri(
                new \Laminas\Diactoros\Uri(
                    "https://campus.example.invalid" . $path . "request/",
                ),
            ),
        )
        ->getStatusCode() !== 403
) {
    throw new RuntimeException("Owner requests lost framework CSRF.");
}

$planRow = $sis->sql->one('sis_account_payment_plans', ['bill_id' => $bill->value]);
$scope = ['id' => $planRow['id']];
$requestRow = $sis->sql->one('sis_payment_plan_requests', $scope);
$journal = \EventStoreFixture::historyDigest($sis->sql);
$sis->sql->execute('DELETE FROM sis_payment_plan_requests WHERE id = ?', [$scope['id']]);
$command = 'sis:projections:payment-plan';
$console = $kernel->all()[$command]->getApplication();
$autoExit = $console->isAutoExitEnabled();
$console->setAutoExit(false);
$mode = \Application\Provider\MaintenanceServiceProvider::mode($app);
$recover = static function (array $flags, int $exit, string $status) use ($kernel, $command): void {
    $out = new \Symfony\Component\Console\Output\BufferedOutput();
    $input = new \Symfony\Component\Console\Input\ArrayInput($flags + [
        'command' => $command, '--json' => true,
    ]);
    if (
        $kernel->handle($input, $out) !== $exit ||
        json_decode($out->fetch(), true, flags: JSON_THROW_ON_ERROR) !== ['status' => $status]
    ) {
        throw new RuntimeException('Payment plan recovery returned an unexpected status.');
    }
};
$accountFlags = ['--account' => $scope['id']];
$templateFlags = ['--template' => $template['id']];
$scheduleFlags = ['--schedule' => $schedule->value];
$templateRow = $sis->sql->one('sis_payment_plan_templates', ['id' => $template['id']]);
$assignmentRow = $sis->sql->one('sis_payment_plan_assignments', ['schedule_id' => $schedule->value]);
$sis->sql->execute('DELETE FROM sis_payment_plan_templates WHERE id = ?', [$template['id']]);
$sis->sql->execute('DELETE FROM sis_payment_plan_assignments WHERE schedule_id = ?', [$schedule->value]);
try {
    $recover([], 2, 'invalid_input');
    $recover($templateFlags + $scheduleFlags, 2, 'invalid_input');
    foreach ([$accountFlags, $templateFlags, $scheduleFlags] as $flags) {
        $recover($flags, 3, 'needs_reconciliation');
        $recover($flags + ['--apply' => true], 1, 'maintenance_required');
    }
    $mode->down();
    foreach ([$accountFlags, $templateFlags, $scheduleFlags] as $flags) {
        $recover($flags + ['--apply' => true], 0, 'applied');
        $recover($flags, 0, 'ready');
    }
} finally {
    $mode->up();
    $console->setAutoExit($autoExit);
}
if (
    $requestRow !== $sis->sql->one('sis_payment_plan_requests', $scope) ||
    $planRow !== $sis->sql->one('sis_account_payment_plans', $scope) ||
    $templateRow !== $sis->sql->one('sis_payment_plan_templates', ['id' => $template['id']]) ||
    $assignmentRow !== $sis->sql->one('sis_payment_plan_assignments', ['schedule_id' => $schedule->value]) ||
    $journal !== \EventStoreFixture::historyDigest($sis->sql)
) {
    throw new RuntimeException('Payment plan recovery changed accepted evidence.');
}
