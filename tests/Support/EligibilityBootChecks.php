<?php

declare(strict_types=1);

$decode = static function ($response): array {
    if (
        $response->getStatusCode() !== 200 ||
        !str_contains($response->getHeaderLine("Cache-Control"), "no-store") ||
        $response->hasHeader("phpdebugbar-id")
    ) {
        throw new RuntimeException(
            "Eligibility route privacy or service bindings failed: " .
                $response->getStatusCode(),
        );
    }
    return json_decode(
        (string) $response->getBody(),
        true,
        flags: JSON_THROW_ON_ERROR,
    );
};
$read = static function (string $path) use ($app, $get) {
    $uri = new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $path);
    parse_str($uri->getQuery(), $query);
    return $app->router->match($get->withUri($uri)->withQueryParams($query));
};
$student = $eligibilityFixture->sap->sap->aid->student->value;
$base = "/sis/aid-eligibility/";
$decode($read($base . "?student_id=" . $student));
foreach (["pursuits", "terms", "isir"] as $kind) {
    $decode(
        $read(
            $base .
                "choices/?" .
                http_build_query([
                    "student_id" => $student,
                    "kind" => $kind,
                    "year" => 2026,
                ]),
        ),
    );
}
$definition = $eligibilityFixture->input();
$decode(
    $read(
        $base .
            "context/?" .
            http_build_query([
                "student_id" => $student,
                "year" => 2026,
                "pursuit_id" => $definition["pursuit_id"],
                "period_id" => $definition["period_id"],
                "source_id" => $definition["source_id"],
            ]),
    ),
);
$input = array_diff_key($definition, ["findings" => true, 'pell_review' => true]) + [
    'include_pell' => false,
    "id" => null,
    "version" => 0,
    "student_id" => $student,
    "reason" => "FICTIONAL.PRIVATE.REASON",
];
foreach ($definition["findings"] as $code => $finding) {
    $input[$code . "_status"] = $finding["status"];
    $input[$code . "_date"] = $finding["reviewed_on"];
    $input[$code . "_reference"] = $finding["reference"];
}
$without = $get
    ->withUri(
        new \Laminas\Diactoros\Uri(
            "https://campus.example.invalid" . $base . "review/",
        ),
    )
    ->withMethod("POST")
    ->withParsedBody($input);
if ($app->router->match($without)->getStatusCode() !== 403) {
    throw new RuntimeException("Eligibility review lost CSRF.");
}
if (
    $app->router
        ->match(
            $without->withUri(
                new \Laminas\Diactoros\Uri(
                    "https://campus.example.invalid" . $base . "confirm/",
                ),
            ),
        )
        ->getStatusCode() !== 403
) {
    throw new RuntimeException("Eligibility confirmation lost CSRF.");
}
$review = $decode($teachingPost($base . "review/", $input));
$saved = $decode(
    $teachingPost(
        $base . "confirm/",
        array_replace($input, [
            "id" => $review["proposal"]["id"],
            "operation_id" => $review["operation_id"],
            "review_token" => $review["review_token"],
        ]),
    ),
);
$decode($read($base . $saved["id"] . "/?version=1&before=65"));
$pellInput = array_replace($input, [
    'id' => $saved['id'], 'version' => 1, 'include_pell' => true,
    'pell_leu' => '599.999', 'pell_outcome' => 'clear', 'pell_qualified' => true,
]);
foreach (\Domain\Aid\ValueObject\PellReview::CHECKS as $code) {
    $pellInput[$code . '_status'] = 'satisfied';
    $pellInput[$code . '_date'] = '2026-12-21';
    $pellInput[$code . '_reference'] = 'FICTIONAL.PRIVATE.PELL';
}
$pellProposal = $decode($teachingPost($base . 'review/', $pellInput));
$decode($teachingPost($base . 'confirm/', array_replace($pellInput, [
    'operation_id' => $pellProposal['operation_id'], 'review_token' => $pellProposal['review_token'],
])));
if ($decode($read($base . $saved['id'] . '/'))['definition']['pell_review']['leu_milli'] !== 599999) {
    throw new RuntimeException('The actual route changed the Pell percentage.');
}
$unknown = array_replace($pellInput, ['version' => 2, 'pell_outcome' => 'follow_up',
    'pell_leu' => null, 'pell_lifetime_status' => 'unknown',
    'pell_lifetime_date' => null, 'pell_lifetime_reference' => null]);
$decode($teachingPost($base . 'review/', $unknown));
$eligibilityFixture->sap->sap->aid->asOwner();
$owner = $decode($read("/portal/api/aid-eligibility/" . $saved["id"] . "/"));
if (
    isset($owner["definition"]) ||
    str_contains(json_encode($owner, JSON_THROW_ON_ERROR), "PRIVATE") ||
    str_contains(json_encode($owner, JSON_THROW_ON_ERROR), 'leu_milli') ||
    $owner['summary']['pell_outcome'] !== 'clear'
) {
    throw new RuntimeException(
        "Owner eligibility exposed private source evidence.",
    );
}
$decode($read("/portal/api/aid-eligibility/?student_id=" . $student));
$sis->access->actor = \Domain\Shared\ValueObject\EntityId::generate();
if (
    $read(
        "/portal/api/aid-eligibility/" . $saved["id"] . "/",
    )->getStatusCode() !== 403
) {
    throw new RuntimeException("Another owner read eligibility.");
}
$eligibilityFixture->sap->sap->aid->asStaff();
$p = $sis->sql->one("sis_access_permissions", [
    "name" => \Domain\Aid\Service\EligibilityService::DECIDE,
]);
$eligibilityFixture->sap->sap->aid->g->roles->assign(
    \Domain\Access\Enum\GrantKind::UserPermission,
    $sis->access->actor,
    new \Domain\Shared\ValueObject\EntityId($p["id"]),
    false,
);
if ($teachingPost($base . "review/", $input)->getStatusCode() !== 403) {
    throw new RuntimeException("Eligibility ignored SQL duty revocation.");
}
