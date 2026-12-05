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
