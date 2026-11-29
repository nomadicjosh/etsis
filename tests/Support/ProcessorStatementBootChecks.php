<?php

declare(strict_types=1);

$statementDecode = static function (
    \Psr\Http\Message\ResponseInterface $response,
): array {
    if (
        $response->getStatusCode() !== 200 ||
        !str_contains($response->getHeaderLine("Cache-Control"), "no-store") ||
        $response->hasHeader("phpdebugbar-id")
    ) {
        throw new RuntimeException(
            "Statement HTTP privacy boundary failed: " .
                $response->getStatusCode(),
        );
    }
    return json_decode(
        (string) $response->getBody(),
        true,
        flags: JSON_THROW_ON_ERROR,
    );
};
$statementRead = static function (string $path) use ($app, $get) {
    $uri = new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $path);
    parse_str($uri->getQuery(), $query);
    return $app->router->match($get->withUri($uri)->withQueryParams($query));
};
$statementInput = [
    "connection_id" => $settlementFixture->g->connection->value,
    "reference" => "po_fictional",
];
$withoutCsrf = $get
    ->withUri(
        new \Laminas\Diactoros\Uri(
            "https://campus.example.invalid/sis/processor-statements/start/",
        ),
    )
    ->withMethod("POST")
    ->withParsedBody($statementInput);
if ($app->router->match($withoutCsrf)->getStatusCode() !== 403) {
    throw new RuntimeException("Statement retrieval lost CSRF.");
}
$queuedStatement = $statementDecode(
    $teachingPost("/sis/processor-statements/start/", $statementInput),
);
$statementWorker = $app->make(\Domain\Import\Service\ImportWorker::class);
if (
    $statementWorker->runOne() !== "processed" ||
    $statementWorker->runOne() !== "completed"
) {
    throw new RuntimeException(
        "Registered statement worker failed two-pass retrieval.",
    );
}
$statementPage = $statementDecode(
    $statementRead(
        "/sis/processor-statements/" . $queuedStatement["id"] . "/?offset=0",
    ),
);
if (
    $statementPage["phase"] !== "complete" ||
    $statementPage["row_count"] !== 1 ||
    $statementPage["items"][0]["match"]["state"] !== "unmatched"
) {
    throw new RuntimeException(
        "Registered statement inventory lost source matching.",
    );
}
// Certify the whole actual inventory through the registered providers, then preserve it after removal.
$settlementFixture->service->confirm($settlementFixture->review()['review_token']);
$settlementFixture->provider->items[] = array_replace($settlementFixture->source, [
    'kind' => 'payout', 'transaction_id' => 'txn_payout', 'source_id' => 'po_fictional',
    'gross_minor' => -12000, 'fee_minor' => 0, 'net_minor' => -12000,
    'payment_id' => null, 'intent' => null, 'payout_id' => 'po_fictional', 'payout_minor' => 12000,
]);
$source = $settlementFixture->service->inspect($settlementFixture->g->connection, 'payout', 'po_fictional');
$bank = $settlementFixture->service->review(
    $source['source_token'],
    $settlementFixture->input(),
    'Fictional actual bank evidence for statement certification.'
);
$settlementFixture->service->confirm($bank['review_token']);
$closeId = $statementPage['close_id'];
$decision = ['id' => $closeId, 'version' => 0, 'statement_id' => $queuedStatement['id'],
    'statement_version' => $statementPage['version'], 'action' => 'certify',
    'reason' => 'Fictional whole-statement HTTP certification.', 'attested' => true];
$without = $get->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid/sis/statement-certifications/review/'
))->withMethod('POST')->withParsedBody($decision);
if ($app->router->match($without)->getStatusCode() !== 403) {
    throw new RuntimeException('Statement certification lost CSRF protection.');
}
$certification = $statementDecode($teachingPost('/sis/statement-certifications/review/', $decision));
$statementDecode($teachingPost('/sis/statement-certifications/confirm/', $decision + [
    'operation_id' => $certification['operation_id'], 'review_token' => $certification['review_token'],
]));
$closed = $statementDecode($statementRead('/sis/statement-certifications/' . $closeId . '/'));
if (
    !$closed['source_current'] || $closed['current']['row_count'] !== 1 ||
    str_contains(json_encode($closed, JSON_THROW_ON_ERROR), 'definition_hash')
) {
    throw new RuntimeException('The whole-statement certification lost verified accounting or response minimization.');
}
$statementDecode($statementRead("/sis/processor-statements/"));
$statementDecode(
    $teachingPost(
        "/sis/processor-statements/" . $queuedStatement["id"] . "/remove/",
        ["version" => $statementPage["version"]],
    ),
);
if (
    $statementDecode($statementRead("/sis/processor-statements/"))["items"] !==
    []
) {
    throw new RuntimeException("Working statement removal failed.");
}

$statementDecode($statementRead('/sis/statement-certifications/' . $closeId . '/'));
$oldActor = $sis->access->actor;
$sis->access->actor = \Domain\Shared\ValueObject\EntityId::generate();
if ($statementRead('/sis/statement-certifications/' . $closeId . '/')->getStatusCode() !== 403) {
    throw new RuntimeException('An owner accessed a staff statement certification.');
}
$sis->access->actor = $oldActor;
