<?php

declare(strict_types=1);

$designRoles = new \Infrastructure\Persistence\Repository\SqlAccessRepository(
    $sis->sql,
);
$permission = $sis->sql->one("sis_access_permissions", [
    "name" => "sis:transcript:layouts",
]);
$designRoles->assign(
    \Domain\Access\Enum\GrantKind::UserPermission,
    $sis->access->actor,
    new \Domain\Shared\ValueObject\EntityId($permission["id"]),
    true,
);
$designActor = $sis->access->actor;
$designRead = static function (string $path) use ($app, $get) {
    $uri = new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $path);
    parse_str($uri->getQuery(), $query);
    return $app->router->match($get->withUri($uri)->withQueryParams($query));
};
$designDecode = static function ($response): array {
    if (
        !in_array($response->getStatusCode(), [200, 201], true) ||
        !str_contains($response->getHeaderLine("Cache-Control"), "no-store") ||
        $response->hasHeader("phpdebugbar-id")
    ) {
        throw new RuntimeException(
            "Transcript design HTTP privacy or binding failed.",
        );
    }
    return json_decode(
        (string) $response->getBody(),
        true,
        flags: JSON_THROW_ON_ERROR,
    );
};
$base = "/sis/transcript-layouts/";
$designDecode($designRead($base));
$designDecode($designRead($base . "levels/"));
$definition = array_replace(
    \Domain\Transcript\ValueObject\TranscriptDesign::defaults(),
    ["code" => "institution-http", "label" => "Fictional private layout"],
);
$input = [
    "id" => null,
    "version" => 0,
    "definition" => $definition,
    "reason" => "Fictional design review.",
];
$without = $get
    ->withUri(
        new \Laminas\Diactoros\Uri(
            "https://campus.example.invalid" . $base . "review/",
        ),
    )
    ->withMethod("POST")
    ->withParsedBody($input);
if ($app->router->match($without)->getStatusCode() !== 403) {
    throw new RuntimeException("Transcript design mutation lost CSRF.");
}
$r = $designDecode($teachingPost($base . "review/", $input));
$saved = $designDecode(
    $teachingPost(
        $base . "confirm/",
        array_replace($input, [
            "id" => $r["proposal"]["id"],
            "operation_id" => $r["operation_id"],
            "review_token" => $r["review_token"],
        ]),
    ),
);
$designDecode($designRead($base . $saved["id"] . "/"));
$requestId = $designTranscripts->request();
$student = new \Domain\Shared\ValueObject\EntityId(
    $designTranscripts->repository->request($requestId)["student_id"],
);
$sis->access->staff = false;
$sis->access->actor = $sis->admissions->person(
    $sis->admissions->student($student)->personId,
)->ownerUserId;
$ownerBase = "/portal/api/students/" . $student->value . "/transcript/";
$choices = $designDecode($designRead($ownerBase . "layouts/"));
if (count($choices["items"]) !== 5 || isset($choices["items"][0]["design"])) {
    throw new RuntimeException(
        "Owner layout choices exposed private design history.",
    );
}
$copy = $designRead($ownerBase . "view/?layout_code=institution-http");
if (
    $copy->getStatusCode() !== 200 ||
    !str_contains((string) $copy->getBody(), "Unofficial copy") ||
    !str_contains($copy->getHeaderLine("Cache-Control"), "no-store") ||
    $copy->hasHeader("phpdebugbar-id")
) {
    throw new RuntimeException("Private owner copy failed.");
}
$sis->access->actor = \Domain\Shared\ValueObject\EntityId::generate();
if (
    $designRead($ownerBase . "view/")->getStatusCode() !== 403 ||
    $designRead($base)->getStatusCode() !== 403
) {
    throw new RuntimeException(
        "Another owner read a transcript or staff designer.",
    );
}
$sis->access->staff = true;
$sis->access->actor = $designActor;
$designRoles->assign(
    \Domain\Access\Enum\GrantKind::UserPermission,
    $designActor,
    new \Domain\Shared\ValueObject\EntityId($permission["id"]),
    false,
);
if ($designRead($base)->getStatusCode() !== 403) {
    throw new RuntimeException("Designer ignored current SQL revocation.");
}
