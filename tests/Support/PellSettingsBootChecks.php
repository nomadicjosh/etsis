<?php

declare(strict_types=1);

$base = "/sis/pell-settings/";
$decode = static function ($response): array {
    if (
        $response->getStatusCode() !== 200 ||
        !str_contains($response->getHeaderLine("Cache-Control"), "no-store") ||
        $response->hasHeader("phpdebugbar-id")
    ) {
        throw new RuntimeException(
            "Pell settings route privacy or bindings failed: " .
                $response->getStatusCode(),
        );
    }
    return json_decode(
        (string) $response->getBody(),
        true,
        flags: JSON_THROW_ON_ERROR,
    );
};
$read = static function () use ($app, $get, $base) {
    return $app->router->match(
        $get
            ->withUri(
                new \Laminas\Diactoros\Uri(
                    "https://campus.example.invalid" . $base . "?year=2026",
                ),
            )
            ->withQueryParams(["year" => "2026"]),
    );
};
if ($decode($read())["version"] !== 0) {
    throw new RuntimeException(
        "Pell settings were enabled before institutional review.",
    );
}
$settings = $pellSettingsFixture->input();
$input = $settings["settings"] + [
    "enabled" => true,
    "qualified" => true,
    "version" => 0,
    "reason" => "FICTIONAL.PRIVATE.POLICY",
];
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
        throw new RuntimeException(
            "Pell settings mutation lost framework CSRF.",
        );
    }
}
$r = $decode($teachingPost($base . "review/", $input));
$confirm = $input + [
    "operation_id" => $r["operation_id"],
    "review_token" => $r["review_token"],
];
$saved = $decode($teachingPost($base . "confirm/", $confirm));
if (
    $saved["version"] !== 1 ||
    $saved !== $decode($teachingPost($base . "confirm/", $confirm))
) {
    throw new RuntimeException(
        "Pell settings lost the original publication receipt.",
    );
}
if ($decode($read())["settings"]["attended_routing_id"] !== "22222222") {
    throw new RuntimeException(
        "Pell settings route did not use the actual protected publication.",
    );
}
$target = $decode($app->router->match($get->withUri(
    new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $base)
)->withQueryParams([])));
if (
    $target['year'] !== 2027 || $target['version'] !== 0 ||
    $target['readiness']['authorizations_available'] || $target['settings']['attended_routing_id'] !== ''
) {
    throw new RuntimeException('The target-year route copied earlier settings or enabled unqualified rules.');
}
$targetInput = array_replace($input, ['year' => 2027, 'enabled' => false,
    'attended_routing_id' => '33333333']);
$targetReview = $decode($teachingPost($base . 'review/', $targetInput));
$targetConfirm = $targetInput + ['operation_id' => $targetReview['operation_id'],
    'review_token' => $targetReview['review_token']];
$targetSaved = $decode($teachingPost($base . 'confirm/', $targetConfirm));
if ($targetSaved !== $decode($teachingPost($base . 'confirm/', $targetConfirm))) {
    throw new RuntimeException('The target-year setup lost its exact receipt.');
}
if (
    $teachingPost($base . 'review/', array_replace($targetInput, ['enabled' => true, 'version' => 1]))
    ->getStatusCode() !== 422
) {
    throw new RuntimeException('The target-year route enabled unqualified award rules.');
}
$bad = array_replace($input, [
    "version" => 1,
    "source_routing_id" => "00000001",
]);
if ($teachingPost($base . "review/", $bad)->getStatusCode() !== 422) {
    throw new RuntimeException(
        "Pell settings accepted invalid institutional identifiers.",
    );
}
$pellSettingsFixture->grant(false);
if (
    $read()->getStatusCode() !== 403 ||
    $teachingPost($base . "confirm/", $confirm)->getStatusCode() !== 403
) {
    throw new RuntimeException(
        "Pell settings did not enforce current administrator authority.",
    );
}
