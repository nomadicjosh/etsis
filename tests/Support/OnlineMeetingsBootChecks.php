<?php

declare(strict_types=1);

require_once __DIR__ . "/FictionalBigBlueButton.php";
$bbbServer = new \Tests\Support\FictionalBigBlueButton();
$app->delegate(
    \Domain\Scheduling\Service\OnlineMeetingGateways::class,
    static fn() => new class ($onlineFixture->gateway, $bbbServer->factory()) implements
        \Domain\Scheduling\Service\OnlineMeetingGateways
    {
        public function __construct(
            private \Domain\Scheduling\Service\OnlineMeetingGateway $gateway,
            private \Domain\Scheduling\Service\OnlineMeetingGateways $bbb,
        ) {
        }
        public function prepare(
            string $provider,
            array $input,
            ?array $old = null,
        ): array {
            return new \Infrastructure\Conferencing\MeetingGateways()->prepare(
                $provider,
                $input,
                $old,
            );
        }
        public function make(
            string $provider,
            array $credentials,
        ): \Domain\Scheduling\Service\OnlineMeetingGateway {
            return $provider === "bbb"
                ? $this->bbb->make($provider, $credentials)
                : $this->gateway;
        }
    },
);
$decode = static function ($response): array {
    if (
        $response->getStatusCode() !== 200 ||
        !str_contains($response->getHeaderLine("Cache-Control"), "no-store") ||
        $response->hasHeader("phpdebugbar-id")
    ) {
        throw new RuntimeException(
            "Online meetings lost provider wiring or private HTTP boundaries.",
        );
    }
    return json_decode(
        (string) $response->getBody(),
        true,
        flags: JSON_THROW_ON_ERROR,
    );
};
$getOnline = static fn(string $path) => $app->router->match(
    $get->withUri(
        new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $path),
    ),
);
$base = "/sis/online-meetings/";
$settings = $decode($getOnline($base . "connections/"));
if (str_contains(json_encode($settings), "fictional-secret")) {
    throw new RuntimeException("Saved credentials were disclosed.");
}
$decode(
    $teachingPost($base . "connections/", [
        "id" => $onlineFixture->connection->value,
        "version" => 1,
        "operation_id" => $settings["operation_id"],
        "provider" => "zoom",
        "label" => "Updated HTTP connection",
        "enabled" => true,
        "join_before_minutes" => 10,
        "reason" => "Fictional HTTP settings change",
    ]),
);
$section = $onlineFixture->school->section->id;
$decode($getOnline($base . "sections/" . $section->value . "/"));
$person = $onlineFixture->school->student->personId;
$hostBase = "/sis/people/" . $person->value . "/online-meeting-hosts/";
$decode($getOnline($hostBase));
$hostReview = $decode(
    $teachingPost($hostBase . "review/", [
        "connection_id" => $onlineFixture->connection->value,
        "version" => 1,
        "host" => "fictional-host",
        "enabled" => true,
        "reason" => "Verified reusable instructor host",
    ]),
);
$decode(
    $teachingPost($hostBase . "confirm/", [
        "review_token" => $hostReview["review_token"],
    ]),
);
$onlineFixture->gateway->calls = [];
$booking = $onlineFixture->book();
$onlineFixture->school->publish();
$before = \EventStoreFixture::historyDigest($sis->sql);
$command = $kernel->all()["sis:meetings:sync"];
if (!($command instanceof \Codefy\Framework\Console\ConsoleCommand)) {
    throw new RuntimeException("Meeting command must extend ConsoleCommand.");
}
$runner = new \Symfony\Component\Console\Tester\CommandTester($command);
if ($runner->execute([]) !== 0 || $onlineFixture->gateway->calls !== []) {
    throw new RuntimeException("Missing --apply caused work.");
}
if (
    $runner->execute(["--apply" => true]) !== 0 ||
    !str_contains($runner->getDisplay(), "processed: 1") ||
    $onlineFixture->job($booking)["state"] !== "ready"
) {
    throw new RuntimeException("Actual bounded meeting command failed.");
}
$join = $decode(
    $teachingPost("/portal/api/timetable/join/", [
        "term_id" => $sis->term->value,
        "occurrence_id" => $booking->occurrences[0]->id->value,
    ]),
);
if (
    $join["state"] !== "available" ||
    \EventStoreFixture::historyDigest($sis->sql) !== $before
) {
    throw new RuntimeException(
        "Owner join or academic fact preservation failed.",
    );
}
// Exercise the real native form contract, actual provider factory and role-aware redirect.
$bbb = $decode(
    $teachingPost(
        $base . "connections/",
        [
            "id" => null,
            "version" => 0,
            "operation_id" => \Domain\Shared\ValueObject\EntityId::generate()
                ->value,
            "provider" => "bbb",
            "label" => "Fictional BBB",
            "enabled" => true,
            "join_before_minutes" => 15,
            "reason" => "Fictional BBB HTTP qualification",
        ] +
            array_map(
                static fn($v) => (string) $v,
                \Tests\Support\FictionalBigBlueButton::credentials(),
            ),
    ),
);
$policy = $decode(
    $teachingPost($base . "sections/" . $section->value . "/review/", [
        "version" => 1,
        "enabled" => true,
        "connection_id" => $bbb["id"],
        "reason" => "Use assigned SIS instructor",
    ]),
);
$decode(
    $teachingPost($base . "sections/" . $section->value . "/confirm/", [
        "review_token" => $policy["review_token"],
    ]),
);
$bbbBooking = $onlineFixture->book();
$onlineFixture->school->publish();
$bbbBefore = \EventStoreFixture::historyDigest($sis->sql);
if (
    $runner->execute(["--apply" => true]) !== 0 ||
    $onlineFixture->job($bbbBooking)["state"] !== "ready"
) {
    throw new RuntimeException("BBB actual provider worker failed.");
}
$owner = [
    "term_id" => $sis->term->value,
    "occurrence_id" => $bbbBooking->occurrences[0]->id->value,
];
$bbbJoin = $decode($teachingPost("/portal/api/timetable/join/", $owner));
if ($bbbJoin["launch"] !== true || $bbbJoin["join_url"] !== null) {
    throw new RuntimeException("BBB signed URL escaped into JSON.");
}
$launchPath = "https://campus.example.invalid/portal/timetable/launch/";
$teachingPost("/portal/timetable/launch/", $owner); // Header CSRF and missing-token rejection too.
$formData = $owner + [
    $app->configContainer->getConfigKey(
        "csrf.csrf_token",
    ) => "fictionalcsrftoken",
];
$form = $post
    ->withUri(new \Laminas\Diactoros\Uri($launchPath))
    ->withHeader("Accept", "text/html")
    ->withParsedBody($formData)
    ->withBody(new \Laminas\Diactoros\Stream("php://temp", "w+"));
$form->getBody()->write(http_build_query($formData));
$form->getBody()->rewind();
$withoutToken = $form->withParsedBody($owner);
if ($app->router->match($withoutToken)->getStatusCode() !== 403) {
    throw new RuntimeException("Native meeting launch accepted missing CSRF.");
}
$form->getBody()->rewind();
$redirect = $app->router->match($form);
parse_str(
    parse_url($redirect->getHeaderLine("Location"), PHP_URL_QUERY),
    $participant,
);
if (
    $redirect->getStatusCode() !== 303 ||
    ($participant["role"] ?? "") !== "MODERATOR" ||
    $redirect->getHeaderLine("Referrer-Policy") !== "no-referrer" ||
    !str_contains($redirect->getHeaderLine("Cache-Control"), "no-store") ||
    $redirect->hasHeader("phpdebugbar-id") ||
    \EventStoreFixture::historyDigest($sis->sql) !== $bbbBefore
) {
    throw new RuntimeException(
        "BBB native form, private redirect or history boundary failed.",
    );
}
$bbbServer->rooms = [];
$form->getBody()->rewind();
$missing = $app->router->match($form);
if (
    $missing->getStatusCode() !== 503 ||
    !str_contains($missing->getHeaderLine("Content-Type"), "text/html") ||
    str_contains(
        (string) $missing->getBody(),
        \Tests\Support\FictionalBigBlueButton::SECRET,
    )
) {
    throw new RuntimeException(
        "Missing room must produce a safe private HTML error.",
    );
}

$sis->access->actor = $sis->user();
if (
    $getOnline($base . "connections/")->getStatusCode() !== 403 ||
    $teachingPost("/portal/api/timetable/join/", [
        "term_id" => $sis->term->value,
        "occurrence_id" => $booking->occurrences[0]->id->value,
    ])->getStatusCode() !== 403
) {
    throw new RuntimeException(
        "Broad staff access disclosed another owner meeting or connection.",
    );
}
