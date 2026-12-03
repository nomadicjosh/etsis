<?php

declare(strict_types=1);

use Domain\Shared\ValueObject\EntityId;

$decode = static function (\Psr\Http\Message\ResponseInterface $r): array {
    if (
        $r->getStatusCode() !== 200 ||
        !str_contains($r->getHeaderLine("Cache-Control"), "no-store") ||
        $r->hasHeader("phpdebugbar-id")
    ) {
        throw new RuntimeException(
            "Settlement HTTP boundary failed: " . $r->getStatusCode(),
        );
    }
    $body = (string) $r->getBody();
    if (str_contains($body, "sk_test_") || str_contains($body, "whsec_")) {
        throw new RuntimeException(
            "Settlement exposed a fictional credential.",
        );
    }
    return json_decode($body, true, flags: JSON_THROW_ON_ERROR);
};
$read = static function (string $path) use ($app, $get) {
    $uri = new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $path);
    parse_str($uri->getQuery(), $query);
    return $app->router->match($get->withUri($uri)->withQueryParams($query));
};
$inspect = [
    "connection_id" => $settlementFixture->g->connection->value,
    "kind" => "transaction",
    "reference" => "txn_fictional",
];
$decode($read("/sis/settlements/connections/"));
$decode($read("/sis/settlements/accounts/?currency=USD&kind=expense"));
$decode($read("/sis/settlements/"));
$withoutCsrf = $get
    ->withUri(
        new \Laminas\Diactoros\Uri(
            "https://campus.example.invalid/sis/settlements/inspect/",
        ),
    )
    ->withMethod("POST")
    ->withParsedBody($inspect);
if ($app->router->match($withoutCsrf)->getStatusCode() !== 403) {
    throw new RuntimeException("Settlement lost framework CSRF.");
}
$i = $decode($teachingPost("/sis/settlements/inspect/", $inspect));
$r = $decode(
    $teachingPost(
        "/sis/settlements/review/",
        $settlementFixture->input() + [
            "source_token" => $i["source_token"],
            "reason" => "Fictional actual HTTP processor reconciliation.",
        ],
    ),
);
$accepted = $decode(
    $teachingPost("/sis/settlements/confirm/", [
        "review_token" => $r["review_token"],
    ]),
);
if (
    $decode(
        $teachingPost("/sis/settlements/confirm/", [
            "review_token" => $r["review_token"],
        ]),
    ) !== $accepted
) {
    throw new RuntimeException("Settlement lost its original HTTP receipt.");
}
$record = $decode($read("/sis/settlements/" . $accepted["id"] . "/"));
$journal = $decode($read("/sis/journals/" . $accepted["journal_id"] . "/"));
if (
    $journal["accounting"]["source"] !== [
        "kind" => "processor_settlement",
        "settlement_id" => $accepted["id"],
    ] ||
    $record["definition"]["source"]["fee_minor"] !== 345
) {
    throw new RuntimeException(
        "Settlement source and journal navigation lost their verified relationship.",
    );
}
$c = $decode(
    $teachingPost("/sis/settlements/" . $accepted["id"] . "/correct/", [
        "version" => $record["version"],
        "posted_on" => "2026-08-10",
        "reason" => "Fictional reviewed HTTP settlement offset.",
    ]),
);
$decode(
    $teachingPost("/sis/settlements/confirm/", [
        "review_token" => $c["review_token"],
    ]),
);
require __DIR__ . '/GrossJournalBootChecks.php';
$sis->access->actor = $sis->user();
$sis->access->staff = false;
$sis->access->grants = ["sis:finance:read"];
foreach (
    [
        static fn() => $read("/sis/settlements/"),
        static fn() => $teachingPost("/sis/settlements/confirm/", [
            "review_token" => $r["review_token"],
        ]),
    ] as $request
) {
    if ($request()->getStatusCode() !== 403) {
        throw new RuntimeException(
            "Settlement scope or accepted retry bypassed current duties.",
        );
    }
}
