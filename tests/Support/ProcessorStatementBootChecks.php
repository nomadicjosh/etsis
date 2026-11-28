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
