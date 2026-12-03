<?php

declare(strict_types=1);

require __DIR__ . "/SisHttpFixture.php";
$staff = $sis->access->actor;
$owner = $sis->user();
$employee = $sis
    ->timesheetService()
    ->addEmployee($sis->student($owner)->personId, "Fictional library employee");
$job = new \Domain\HumanResources\JobDefinition(
    \Domain\Shared\ValueObject\EntityId::generate(),
    "LIB.ASST",
    "Fictional library assistant",
    "USD",
    "hourly",
    true,
);
$sis->hrLibrary()->save($job, null);
$position = \Domain\Shared\ValueObject\EntityId::generate();
$sis->positions()->assign(
    $employee,
    $position,
    $job->id,
    0,
    null,
    "2026-08-01",
    null,
    2500,
    1200,
    "Fictional salary reason",
);
$base = "/sis/employees/" . $employee->value . "/primary-position/";
$read = static function (string $path) use ($app, $get): \Psr\Http\Message\ResponseInterface {
    $response = $app->router->match($get->withUri(new \Laminas\Diactoros\Uri($path)));
    if (
        !str_contains($response->getHeaderLine("Cache-Control"), "no-store") ||
        $response->hasHeader("phpdebugbar-id")
    ) {
        throw new RuntimeException("Primary-position read exposed caching or debugging.");
    }
    return $response;
};
$summary = $read($base);
if ($summary->getStatusCode() !== 200) {
    throw new RuntimeException("Primary-position summary route failed.");
}
$state = json_decode((string) $summary->getBody(), true, flags: JSON_THROW_ON_ERROR);
$command = [
    "version" => $state["version"],
    "operation_id" => $state["operation_id"],
    "position_id" => $position->value,
    "position_version" => 1,
    "reason" => "Fictional private primary reason",
];
$review = $teachingPost($base . "review/", $command);
if ($review->getStatusCode() !== 200) {
    throw new RuntimeException("Primary-position review route failed: " . $review->getStatusCode());
}
$proof = json_decode((string) $review->getBody(), true, flags: JSON_THROW_ON_ERROR);
$confirm = $command + ["review_token" => $proof["review_token"]];
if (
    $teachingPost($base . "confirm/", $confirm)->getStatusCode() !== 200 ||
    $teachingPost($base . "history/", [])->getStatusCode() !== 200
) {
    throw new RuntimeException("Primary-position confirmation/history route failed.");
}
$events = $sis->sql->rows("sis_history_events");
if (
    $teachingPost($base . "confirm/", $confirm)->getStatusCode() !== 200 ||
    $events !== $sis->sql->rows("sis_history_events")
) {
    throw new RuntimeException("Primary-position retry duplicated history.");
}
$current = json_decode((string) $read($base)->getBody(), true, flags: JSON_THROW_ON_ERROR);
$scheduled = ['operation_id' => $current['operation_id'], 'version' => $current['version'],
    'action' => 'scheduled', 'position_id' => null, 'position_version' => null,
    'effective_on' => '2026-09-01', 'reason' => 'Fictional private planned leave.'];
$reviewResponse = $teachingPost($base . 'schedule/review/', $scheduled);
$plan = json_decode((string) $reviewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($reviewResponse->getStatusCode() !== 200 || $plan['employee_id'] !== $employee->value) {
    throw new RuntimeException('The actual primary schedule review route failed.');
}
$planConfirm = $scheduled + ['review_token' => $plan['review_token']];
$receipt = $teachingPost($base . 'schedule/confirm/', $planConfirm);
$events = $sis->sql->rows('sis_history_events');
if (
    $receipt->getStatusCode() !== 200
    || (string) $receipt->getBody() !== (string) $teachingPost($base . 'schedule/confirm/', $planConfirm)->getBody()
    || $events !== $sis->sql->rows('sis_history_events')
) {
    throw new RuntimeException('The actual primary schedule confirmation or original retry failed.');
}
$sis->access->staff = false;
$sis->access->actor = $owner;
$summary = $read($base);
if (
    $summary->getStatusCode() !== 200 ||
    preg_match("/rate_minor|weekly_minutes|reason|actor_id/", (string) $summary->getBody()) ||
    $teachingPost($base . "history/", [])->getStatusCode() !== 403 ||
    $teachingPost($base . "review/", $command)->getStatusCode() !== 403 ||
    $teachingPost($base . "confirm/", $confirm)->getStatusCode() !== 403 ||
    $teachingPost($base . 'schedule/review/', $scheduled)->getStatusCode() !== 403 ||
    $teachingPost($base . 'schedule/confirm/', $planConfirm)->getStatusCode() !== 403
) {
    throw new RuntimeException("Primary-position owner privacy or HR authority failed.");
}
$sis->access->actor = $sis->user();
if ($read($base)->getStatusCode() !== 403) {
    throw new RuntimeException("An unrelated owner read a primary designation.");
}

$sis->access->actor = $staff;
$sis->access->staff = true;
$current = json_decode((string) $read($base)->getBody(), true, flags: JSON_THROW_ON_ERROR);
$cancel = ['operation_id' => $current['operation_id'], 'version' => $current['version'],
    'action' => 'cancelled', 'position_id' => null, 'position_version' => null, 'effective_on' => null,
    'reason' => 'Fictional retained cancellation.'];
$response = $teachingPost($base . 'schedule/review/', $cancel);
$proof = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $response->getStatusCode() !== 200 || $teachingPost(
        $base . 'schedule/confirm/',
        $cancel + ['review_token' => $proof['review_token']]
    )->getStatusCode() !== 200
) {
    throw new RuntimeException('The actual pending primary cancellation failed.');
}
$current = json_decode((string) $read($base)->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($current['scheduled'] !== null || $current['selection']['id'] !== $position->value) {
    throw new RuntimeException('A future cancellation changed the present designation.');
}
foreach ([[], ['sis:hr:manage'], ['sis:hr:primary']] as $grants) {
    $sis->access->staff = false;
    $sis->access->grants = $grants;
    if (
        $teachingPost($base . 'schedule/review/', $cancel)->getStatusCode() !== 403
        || $teachingPost($base . 'schedule/confirm/', $planConfirm)->getStatusCode() !== 403
    ) {
        throw new RuntimeException('An incomplete HR duty authorized future primary changes.');
    }
}
