<?php

declare(strict_types=1);

$student = $pellAwardFixture->f->sap->sap->aid->student;
$base = "/sis/pell-awards/";
$read = static function (string $path) use ($app, $get) {
    $uri = new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $path);
    parse_str($uri->getQuery(), $query);
    return $app->router->match($get->withUri($uri)->withQueryParams($query));
};
$decode = static function ($response): array {
    if (
        $response->getStatusCode() !== 200 ||
        !str_contains($response->getHeaderLine("Cache-Control"), "no-store") ||
        $response->hasHeader("phpdebugbar-id")
    ) {
        throw new RuntimeException(
            "Pell award route privacy or bindings failed: " .
                $response->getStatusCode(),
        );
    }
    return json_decode(
        (string) $response->getBody(),
        true,
        flags: JSON_THROW_ON_ERROR,
    );
};
$query = "?" . http_build_query(["student_id" => $student->value, "year" => 2026]);
$view = $decode($read($base . $query));
$context = $decode($read($base . "context/" . $query));
if (
    $view["version"] !== 0 ||
    count($context["items"]) !== 1 ||
    !$context["items"][0]["eligible"]
) {
    throw new RuntimeException(
        "Pell award choices lost their genuine current source.",
    );
}
$input = $pellAwardFixture->input() + [
    "student_id" => $student->value,
    "year" => 2026,
    "version" => 0,
    "reason" => "FICTIONAL.PRIVATE.DECISION",
];
$input["periods"] = json_encode($input["periods"], JSON_THROW_ON_ERROR);
foreach (["review/", "confirm/"] as $action) {
    $without = $get
        ->withUri(
            new \Laminas\Diactoros\Uri(
                "https://campus.example.invalid" . $base . $action,
            ),
        )
        ->withMethod("POST")
        ->withParsedBody($input);
    if ($app->router->match($without)->getStatusCode() !== 403) {
        throw new RuntimeException("Pell award mutation lost CSRF.");
    }
}
$review = $decode($teachingPost($base . "review/", $input));
$confirm = $input + [
    "operation_id" => $review["operation_id"],
    "review_token" => $review["review_token"],
];
$saved = $decode($teachingPost($base . "confirm/", $confirm));
if (
    $saved["version"] !== 1 ||
    $decode($teachingPost($base . "confirm/", $confirm)) !== $saved
) {
    throw new RuntimeException("Pell award original receipt was not retained.");
}
foreach (
    ["[1]", '{"invalid":true}', '[{"id":"PRIVATE"}]', "PRIVATE.BROKEN"] as $bad
) {
    if (
        $teachingPost(
            $base . "review/",
            array_replace($input, ["periods" => $bad]),
        )->getStatusCode() !== 422
    ) {
        throw new RuntimeException("Pell award rows accepted malformed input.");
    }
}
$sis->access->actor = $pellAwardFixture->f->sap->sap->aid->owner;
$owner = $decode($read("/portal/api/pell-awards/" . $query));
if (
    $owner["summary"]["reserved_minor"] !== 369750 ||
    str_contains(json_encode($owner), "PRIVATE") ||
    isset($owner["definition"])
) {
    throw new RuntimeException(
        "Pell award owner result lost its privacy boundary.",
    );
}
$sis->access->actor = \Domain\Shared\ValueObject\EntityId::generate();
if ($read("/portal/api/pell-awards/" . $query)->getStatusCode() !== 403) {
    throw new RuntimeException("Pell award owner isolation failed.");
}
