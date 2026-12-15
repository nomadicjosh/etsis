<?php

declare(strict_types=1);

$aidDecode = static function (
    \Psr\Http\Message\ResponseInterface $response,
): array {
    if (
        $response->getStatusCode() !== 200 ||
        !str_contains($response->getHeaderLine("Cache-Control"), "no-store") ||
        $response->hasHeader("phpdebugbar-id")
    ) {
        throw new RuntimeException(
            "Aid HTTP privacy boundary failed: " . $response->getStatusCode(),
        );
    }
    return json_decode(
        (string) $response->getBody(),
        true,
        flags: JSON_THROW_ON_ERROR,
    );
};
$aidRead = static function (string $path) use ($app, $get) {
    $uri = new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $path);
    parse_str($uri->getQuery(), $query);
    return $app->router->match($get->withUri($uri)->withQueryParams($query));
};
$path = "/sis/aid/accounts/" . $aidFixture->account->value . "/offer/";
$input = $aidFixture->input() + [
    "reason" => "Fictional HTTP institutional aid offer.",
];
$withoutCsrf = $get
    ->withUri(
        new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $path),
    )
    ->withMethod("POST")
    ->withParsedBody($input);
if ($app->router->match($withoutCsrf)->getStatusCode() !== 403) {
    throw new RuntimeException("Aid offer lost CSRF.");
}
$aidDecode($aidRead("/sis/aid/funds/"));
$fundRecord = $aidDecode($aidRead("/sis/aid/funds/" . $aidFixture->fund->value . "/"));
if ($fundRecord["id"] !== $aidFixture->fund->value || $fundRecord["version"] !== 1) {
    throw new RuntimeException("The selected award-type reader lost its current identity.");
}
$review = $aidDecode($teachingPost($path, $input));
$offered = $aidDecode(
    $teachingPost("/sis/aid/confirm/", [
        "review_token" => $review["review_token"],
    ]),
);
$id = $offered["id"];
$lookup = '/aid/accounts/' . $aidFixture->account->value . '/receipt/';
$offerProof = ['operation_id' => $review['operation_id']];
$receipt = $aidDecode($teachingPost('/sis' . $lookup, $offerProof))['receipt'];
if ($receipt['id'] !== $id || $receipt['status'] !== 'offered' || $receipt['version'] !== 1) {
    throw new RuntimeException('Staff could not verify the original institutional grant offer.');
}
$publicationPath = '/sis/aid/funds/receipt/';
$publicationProof = ['operation_id' => $aidFixture->publication->value];
$publication = $aidDecode($teachingPost($publicationPath, $publicationProof))['receipt'];
if (
    $publication['id'] !== $aidFixture->fund->value || $publication['version'] !== 1
    || $publication['definition']['liability']['id'] !== $aidFixture->liability->value
    || $aidDecode($teachingPost($publicationPath, $offerProof))['receipt'] !== null
    || $aidDecode($teachingPost('/sis' . $lookup, $publicationProof))['receipt'] !== null
) {
    throw new RuntimeException('Award publication verification crossed grant operation scopes.');
}
$aidFixture->asOwner();
$owner = $aidDecode($aidRead("/portal/api/aid/packages/" . $id . "/"));
if (str_contains(json_encode($owner, JSON_THROW_ON_ERROR), "liability")) {
    throw new RuntimeException("Owner aid record exposed private accounting.");
}
$decision = $aidDecode(
    $teachingPost("/portal/api/aid/packages/" . $id . "/review/", [
        "version" => 1,
        "action" => "accept",
    ]),
);
$aidDecode(
    $teachingPost("/portal/api/aid/confirm/", [
        "review_token" => $decision["review_token"],
    ]),
);
$acceptanceProof = ['operation_id' => $decision['operation_id']];
$receipt = $aidDecode($teachingPost('/portal/api' . $lookup, $acceptanceProof))['receipt'];
if (
    $receipt['id'] !== $id || $receipt['status'] !== 'accepted' || $receipt['version'] !== 2
    || array_intersect(['reason', 'actor_id', 'student_id', 'event_id', 'lines', 'liability'], array_keys($receipt))
    || $aidDecode($teachingPost('/portal/api' . $lookup, $offerProof))['receipt'] !== null
) {
    throw new RuntimeException('Owner grant receipt verification lost its decision or exposed staff details.');
}
$aidFixture->asStaff();
$disburse = $aidDecode(
    $teachingPost("/sis/aid/packages/" . $id . "/review/", [
        "version" => 2,
        "action" => "disburse",
        "reason" => "Fictional verified HTTP institutional funding.",
        "reference" => "HTTP.FUNDING.001",
        "eligible" => true,
    ]),
);
$paid = $aidDecode(
    $teachingPost("/sis/aid/confirm/", [
        "review_token" => $disburse["review_token"],
    ]),
);
if (
    $paid !==
    $aidDecode(
        $teachingPost("/sis/aid/confirm/", [
            "review_token" => $disburse["review_token"],
        ]),
    )
) {
    throw new RuntimeException("HTTP aid retry lost its original result.");
}
$record = $aidDecode($aidRead("/sis/aid/packages/" . $id . "/"));
if (
    $record["definition"]["status"] !== "disbursed" ||
    count($record["history"]) !== 3
) {
    throw new RuntimeException("Aid history lost the student decision.");
}
$aidFixture->g->sis->access->actor = $aidFixture->g->sis->user();
if ($aidRead("/sis/aid/funds/" . $aidFixture->fund->value . "/")->getStatusCode() !== 403) {
    throw new RuntimeException("The selected award-type reader lost independent authority.");
}
if (
    $aidRead("/portal/api/aid/packages/" . $id . "/")->getStatusCode() !== 403
) {
    throw new RuntimeException("Aid owner read fell back to staff authority.");
}

$command = 'sis:projections:institutional-aid';
$console = $kernel->all()[$command]->getApplication();
$autoExit = $console->isAutoExitEnabled();
$console->setAutoExit(false);
$mode = \Application\Provider\MaintenanceServiceProvider::mode($app);
$key = ['id' => $id];
$row = $sis->sql->one('sis_aid_packages', $key);
$sis->sql->execute('DELETE FROM sis_aid_packages WHERE id = ?', [$id]);
$recover = static function (array $args, int $exit, string $status) use ($kernel, $command): void {
    $output = new \Symfony\Component\Console\Output\BufferedOutput();
    $input = new \Symfony\Component\Console\Input\ArrayInput($args + ['command' => $command, '--json' => true]);
    if (
        $kernel->handle($input, $output) !== $exit ||
        json_decode($output->fetch(), true, flags: JSON_THROW_ON_ERROR) !== ['status' => $status]
    ) {
        throw new RuntimeException('Institutional aid recovery returned an unexpected status.');
    }
};
try {
    $recover(['--fund' => $aidFixture->fund->value], 0, 'ready');
    $recover(['--package' => $id], 3, 'needs_reconciliation');
    $recover(['--package' => $id, '--apply' => true], 1, 'maintenance_required');
    $mode->down();
    $recover(['--package' => $id, '--apply' => true], 0, 'applied');
    $recover(['--package' => $id], 0, 'ready');
} finally {
    $mode->up();
    $console->setAutoExit($autoExit);
}
if ($row !== $sis->sql->one('sis_aid_packages', $key)) {
    throw new RuntimeException('Institutional aid recovery changed the recorded package.');
}
