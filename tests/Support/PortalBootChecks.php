<?php

declare(strict_types=1);

// Included only by the isolated bootstrap smoke process, never by a public entry point.
require_once __DIR__ . "/CampusFixture.php";
$campus = new CampusFixture();
$sis = $campus->sis;
$teachingStudent = $sis->student();
$teachingSection = $sis->section(20, 0, $sis->access->actor);
$teachingEnrollment = $sis->service->register($teachingStudent->id, $teachingSection->id, true);
$publicId = $campus->content->save(
    null,
    "news",
    "fixture-public",
    "Public fixture",
    "A fictional update.",
    "public",
    null,
);
$campus->publish($publicId, true, 0);
$privateId = $campus->content->save(
    null,
    "news",
    "fixture-private",
    "Campus-only fixture",
    "Private fixture.",
    "campus",
    null,
);
$campus->publish($privateId, true, 0);
$app->delegate(\Qubus\Expressive\Connection::class, static fn() => $sis->connection);
$app->delegate(\Qubus\Expressive\Database::class, static fn() => $sis->connection->queryBuilder());
$app->delegate(\Infrastructure\Persistence\SqlRecords::class, static fn() => $sis->sql);
$app->delegate(
    \Infrastructure\EventSourcing\ProtectedEventCodec::class,
    static fn() => new \Infrastructure\EventSourcing\ProtectedEventCodec(
        EventStoreFixture::config($sis->connection->queryBuilder()),
    ),
);
$app->delegate(\Domain\Admissions\Repository\AdmissionsRepository::class, static fn() => $sis->admissions);
$app->delegate(\Domain\Shared\Persistence\UnitOfWork::class, static fn() => $sis->transactions);
$app->delegate(\Domain\Shared\Security\StudentAccess::class, static fn() => $sis->access);
$app->delegate(\Domain\Communications\Service\MessageCipher::class, static fn() => $campus->cipher);
$app->delegate(\Domain\Communications\Service\MailTransport::class, static fn() =>
    new class implements \Domain\Communications\Service\MailTransport {
        public function assertReady(): void
        {
        }
        public function send(
            \Domain\Shared\ValueObject\EntityId $delivery,
            #[\SensitiveParameter] string $recipient,
            #[\SensitiveParameter] string $subject,
            #[\SensitiveParameter] string $body
        ): void {
            throw new RuntimeException('A browser request attempted fictional mail delivery.');
        }
    });
$app->delegate(
    \Domain\Transcript\ValueObject\TranscriptIssuer::class,
    static fn() => new \Domain\Transcript\ValueObject\TranscriptIssuer(
        "Fictional University",
        "Fictional campus",
    ),
);
$app->delegate(\Domain\Shared\Service\Clock::class, static fn() => $sis->clock);
// Substitute fictional artifact IO before any decision service resolves its collaborators.
$documentStorage = new class implements
    \Domain\Admissions\Service\AdmissionDocumentStorage,
    \Domain\Admissions\Service\AdmissionDocumentArchive
{
    public function completeStaged(
        \Domain\Shared\ValueObject\EntityId $application,
        \Domain\Shared\ValueObject\EntityId $document,
    ): bool {
        return false;
    }
    public function offload(
        \Domain\Shared\ValueObject\EntityId $application,
        \Domain\Shared\ValueObject\EntityId $document,
    ): bool {
        return false;
    }
    public function cache(
        \Domain\Shared\ValueObject\EntityId $application,
        \Domain\Shared\ValueObject\EntityId $document,
    ): bool {
        return false;
    }
    public function assertBackupReady(\Domain\Shared\Backup\BackupBudget $budget): void
    {
        throw new LogicException('The fictional memory store does not qualify backup readiness.');
    }
    private array $values = [];
    public function put(
        \Domain\Shared\ValueObject\EntityId $application,
        \Domain\Shared\ValueObject\EntityId $id,
        #[\SensitiveParameter] string $bytes
    ): void {
        $this->values[$application->value . ':' . $id->value] = $bytes;
    }
    public function read(
        \Domain\Shared\ValueObject\EntityId $application,
        \Domain\Shared\ValueObject\EntityId $id
    ): string {
        return $this->values[$application->value . ':' . $id->value];
    }
    public function remove(
        \Domain\Shared\ValueObject\EntityId $application,
        \Domain\Shared\ValueObject\EntityId $id
    ): void {
        unset($this->values[$application->value . ':' . $id->value]);
    }
};
$app->delegate(\Domain\Admissions\Service\AdmissionDocumentStorage::class, static fn() => $documentStorage);
$app->delegate(
    \Domain\Admissions\Service\AdmissionDocumentPolicy::class,
    static fn() => new \Domain\Admissions\Service\AdmissionDocumentPolicy(true, 365, true)
);
$app->delegate(\Domain\Admissions\Service\AdmissionDocumentScanner::class, static fn() =>
    new class implements \Domain\Admissions\Service\AdmissionDocumentScanner {
        public function scan(#[\SensitiveParameter] string $bytes): string
        {
            return 'clean';
        }
    });
$app->delegate(\Domain\Portal\Service\CampusService::class, static fn() => $campus->service);
$app->delegate(\Domain\Portal\Service\PortalPaymentService::class, static fn() => $campus->checkout);
$app->delegate(
    \Codefy\Framework\Auth\Gate::class,
    static fn() => new class implements \Codefy\Framework\Auth\Gate {
        public function can(string $permissionName, array $ruleParams = []): bool
        {
            return false;
        }
        public function current(): object|bool|null
        {
            return false;
        }
        public function guest(): bool
        {
            return true;
        }
        public function isLoggedIn(): bool
        {
            return false;
        }
    },
);
$app->router->baseMiddleware = [
    "sis.privacy",
    "sis.json",
    "firewall",
    "csrf.protection",
    "bind.request",
    "php.debugbar",
];
$get = new \Qubus\Http\ServerRequest([], [], "https://campus.example.invalid/portal/", "GET")->withAttribute(
    \Codefy\Framework\Http\Middleware\Csrf\CsrfTokenMiddleware::CSRF_SESSION_ATTRIBUTE,
    "fictionalcsrftoken",
);
$response = $app->router->match($get);
if (
    $response->getStatusCode() !== 200 ||
    !str_contains((string) $response->getBody(), "Your next chapter") ||
    !str_contains($response->getHeaderLine("Cache-Control"), "no-store")
) {
    throw new RuntimeException(
        "Portal route expected HTML 200, received " .
            $response->getStatusCode() .
            " " .
            $response->getHeaderLine("Content-Type"),
    );
}
$contactOwner = $sis->sql->one('sis_persons', ['owner_user_id' => $sis->access->actor->value]);
$post = $get
    ->withUri(new \Laminas\Diactoros\Uri("https://campus.example.invalid/portal/api/contact/"))
    ->withMethod("POST")
    ->withHeader("Content-Type", "application/x-www-form-urlencoded")
    ->withHeader("Accept", "application/json")
    ->withBody(new \Laminas\Diactoros\Stream("php://temp", "w+"));
$post->getBody()->write(
    http_build_query([
        "_workspace_json" => json_encode(
            [
                'person_id' => $contactOwner['id'],
                "preferred_name" => "Fictional",
                "phone" => "",
                "address" => "",
                "version" => 0,
            ],
            JSON_THROW_ON_ERROR,
        ),
    ]),
);
$post->getBody()->rewind();
if ($app->router->match($post)->getStatusCode() !== 403 || $sis->sql->rows("sis_portal_contacts") !== []) {
    throw new RuntimeException("A portal mutation bypassed CSRF.");
}
$post->getBody()->rewind();
if ($app->router->match($post->withHeader("X-CSRF-Token", "fictionalcsrftoken"))->getStatusCode() !== 200) {
    throw new RuntimeException("A protected portal mutation did not accept its typed form envelope.");
}

// New owner-only progress endpoints retain real routing, provider, CSRF and privacy boundaries.
$priorActor = $sis->access->actor;
$sis->access->actor = $sis->admissions->person($teachingStudent->personId)->ownerUserId;
$progressRequest = $get->withUri(new \Laminas\Diactoros\Uri(
    "https://campus.example.invalid/portal/api/students/" . $teachingStudent->id->value . "/degree-programs/",
))->withMethod("POST")->withHeader("Accept", "application/json")->withParsedBody(["after" => null]);
if ($app->router->match($progressRequest)->getStatusCode() !== 403) {
    throw new RuntimeException("Program choices bypassed framework CSRF.");
}
$programResponse = $app->router->match($progressRequest->withHeader("X-CSRF-Token", "fictionalcsrftoken"));
$programs = json_decode((string)$programResponse->getBody(),true,flags:JSON_THROW_ON_ERROR);
if ($programResponse->getStatusCode() !== 200 || count($programs["items"] ?? []) !== 1 ||
    !str_contains($programResponse->getHeaderLine("Cache-Control"),"no-store")) {
    throw new RuntimeException("Owned progress program choices failed their private route.");
}
$progressRequest = $progressRequest->withUri(new \Laminas\Diactoros\Uri(
    "https://campus.example.invalid/portal/api/students/" . $teachingStudent->id->value .
    "/programs/" . $programs["items"][0]["id"] . "/degree-progress/",
));
if ($app->router->match($progressRequest)->getStatusCode() !== 403) {
    throw new RuntimeException("Progress review bypassed framework CSRF.");
}
$progressResponse = $app->router->match($progressRequest->withHeader("X-CSRF-Token","fictionalcsrftoken"));
if ($progressResponse->getStatusCode() !== 200 || !str_contains($progressResponse->getHeaderLine("Cache-Control"),"no-store") ||
    !isset(json_decode((string)$progressResponse->getBody(),true)["status"])) {
    throw new RuntimeException("Owned degree progress failed its private route.");
}
$sis->access->actor = $priorActor;

// Resolve the new staff controllers through the real provider and protect their browser mutations.
$course = $sis->sql->rows("sis_courses")[0];
$catalogController = $app->make(\Application\Http\Controller\SisCatalogEditorController::class);
if ($catalogController->show("courses", $course["id"])->getStatusCode() !== 200) {
    throw new RuntimeException("Catalog controller resolution failed.");
}
$catalogRequest = $get->withUri(
    new \Laminas\Diactoros\Uri(
        "https://campus.example.invalid/sis/ui/catalog/courses/" . $course["id"] . "/",
    ),
);
$catalogResponse = $app->router->match($catalogRequest);
$catalogRecord = json_decode((string) $catalogResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $catalogResponse->getStatusCode() !== 200 ||
    !isset($catalogRecord["revision"]) ||
    !str_contains($catalogResponse->getHeaderLine("Cache-Control"), "no-store")
) {
    throw new RuntimeException("The protected catalog editor could not resolve through the provider.");
}
$section = $sis->sql->rows("sis_sections")[0];
$contextRequest = $post
    ->withUri(
        new \Laminas\Diactoros\Uri(
            "https://campus.example.invalid/sis/ui/context/assignments/" . $section["id"] . "/",
        ),
    )
    ->withBody(new \Laminas\Diactoros\Stream("php://temp", "w+"));
$contextRequest->getBody()->write(http_build_query(["_workspace_json" => json_encode(["after" => ""])]));
$contextRequest->getBody()->rewind();
if ($app->router->match($contextRequest)->getStatusCode() !== 403) {
    throw new RuntimeException("A staff context mutation bypassed CSRF.");
}
$contextRequest->getBody()->rewind();
$rosterContext = $contextRequest->withUri(new \Laminas\Diactoros\Uri(
    "https://campus.example.invalid/sis/ui/context/roster/" . $section["id"] . "/"
))->withBody(new \Laminas\Diactoros\Stream("php://temp", "w+"));
$rosterContext->getBody()->write(http_build_query(["_workspace_json" => json_encode([
    "after" => "", "search" => "", "grade_status" => "all",
])]));
$rosterContext->getBody()->rewind();
if ($app->router->match($rosterContext)->getStatusCode() !== 403) {
    throw new RuntimeException("An empty-search roster request bypassed CSRF.");
}
$rosterContext->getBody()->rewind();
$rosterResponse = $app->router->match($rosterContext->withHeader("X-CSRF-Token", "fictionalcsrftoken"));
if (
    $rosterResponse->getStatusCode() !== 200 ||
    !str_contains($rosterResponse->getHeaderLine("Cache-Control"), "no-store")
) {
    throw new RuntimeException("The section drawer's empty roster search did not resolve privately.");
}
$contextResponse = $app->router->match($contextRequest->withHeader("X-CSRF-Token", "fictionalcsrftoken"));
if (
    $contextResponse->getStatusCode() !== 200 ||
    !str_contains($contextResponse->getHeaderLine("Cache-Control"), "no-store")
) {
    throw new RuntimeException("Staff operations could not resolve through the provider or CSRF pipeline.");
}

// New teaching routes resolve through the real providers, keeping typed bodies and CSRF protection.
$teachingPost = static function (
    string $path,
    array $data
) use (
    $app,
    $post,
): \Psr\Http\Message\ResponseInterface {
    // This harness handles many requests in one process; release completed request cycles between them.
    gc_collect_cycles();
    $request = $post
        ->withUri(new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $path))
        ->withBody(new \Laminas\Diactoros\Stream("php://temp", "w+"));
    $request
        ->getBody()
        ->write(http_build_query(["_workspace_json" => json_encode((object) $data, JSON_THROW_ON_ERROR)]));
    $request->getBody()->rewind();
    if ($app->router->match($request)->getStatusCode() !== 403) {
        throw new RuntimeException("A teaching request bypassed CSRF.");
    }
    $request->getBody()->rewind();
    $response = $app->router->match($request->withHeader("X-CSRF-Token", "fictionalcsrftoken"));
    if (!str_contains($response->getHeaderLine("Cache-Control"), "no-store")) {
        throw new RuntimeException("A teaching response allowed caching.");
    }
    return $response;
};
// One connected owner/staff education cycle through real routes, providers and framework CSRF.
$educationActor = $sis->access->actor;
$educationStaff = $sis->access->staff;
$educationGrants = $sis->access->grants;
$educationOwner = $sis->user();
$educationPerson = $sis->legacyPerson($educationOwner, 'Fictional', 'Education applicant');
$sis->access->actor = $educationOwner;
$sis->access->staff = false;
$sis->access->grants = [];
$educationGet = $get->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid/portal/api/education/'));
$educationResponse = $app->router->match($educationGet);
if ($educationResponse->getStatusCode() !== 200
    || !str_contains($educationResponse->getHeaderLine('Cache-Control'), 'no-store')) {
    throw new RuntimeException('The owner-only education read failed its provider/privacy boundary.');
}
if ($teachingPost('/portal/api/education/', ['entries' => [
    ['key' => 'fictional_college', 'institution' => 'Fictional Previous College'],
], 'version' => 0, 'reason' => ''])->getStatusCode() !== 200) {
    throw new RuntimeException('Owner educational-background entry failed through the typed browser envelope.');
}
$educationReviewPath = '/sis/ui/people/' . $educationPerson->id->value . '/education/review/';
$educationReview = ['entry_key' => 'fictional_college', 'review_status' => 'changes_requested',
    'version' => 1, 'reason' => 'Please provide the attendance dates.'];
if ($teachingPost($educationReviewPath, $educationReview)->getStatusCode() !== 403) {
    throw new RuntimeException('An owner could assign an admissions review outcome.');
}
$sis->access->actor = $educationActor;
$sis->access->staff = true;
if ($teachingPost($educationReviewPath, $educationReview)->getStatusCode() !== 200) {
    throw new RuntimeException('Authorized educational-background feedback failed through the HTTP boundary.');
}
$sis->access->actor = $educationOwner;
$sis->access->staff = false;
$educationResult = json_decode((string) $app->router->match($educationGet)->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (($educationResult['entries'][0]['feedback'] ?? null) !== $educationReview['reason']) {
    throw new RuntimeException('The applicant could not read the requested education correction.');
}
$sis->access->actor = $educationActor;
$sis->access->staff = $educationStaff;
$sis->access->grants = $educationGrants;

$app->configContainer->setConfigKey('moodle', ['enabled' => false]);
$moodlePersonPath = '/sis/people/' . $sis->admissions->student($teachingStudent->id)->personId->value . '/moodle/';
$moodleRequestPath = $moodlePersonPath . 'account-request/';
$requestStatus = $app->router->match($get->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $moodleRequestPath)));
$requestStatusData = json_decode((string) $requestStatus->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($requestStatus->getStatusCode() !== 200 || $requestStatusData['enabled'] !== false || $requestStatusData['request'] !== null ||
    !str_contains($requestStatus->getHeaderLine('Cache-Control'), 'no-store') ||
    $teachingPost($moodleRequestPath . 'review/', ['username' => 'alex_example', 'email' => 'fictional@example.invalid', 'sign_in' => 'sso', 'reason' => 'Fictional review.'])->getStatusCode() !== 422 ||
    $teachingPost($moodleRequestPath . 'confirm/', ['review_token' => 'fictional-review'])->getStatusCode() !== 422) {
    throw new RuntimeException('Account request routes did not preserve private status, disabled intake and CSRF.');
}
$moodlePersonStatus = $app->router->match($get->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $moodlePersonPath)));
if ($moodlePersonStatus->getStatusCode() !== 200 ||
    json_decode((string) $moodlePersonStatus->getBody(), true, flags: JSON_THROW_ON_ERROR)['link'] !== null ||
    !str_contains($moodlePersonStatus->getHeaderLine('Cache-Control'), 'no-store') ||
    $teachingPost($moodlePersonPath . 'review/', ['moodle_user_id' => '123', 'reason' => 'Fictional review.'])->getStatusCode() !== 503 ||
    $teachingPost($moodlePersonPath . 'confirm/', ['review_token' => 'fictional-review'])->getStatusCode() !== 422) {
    throw new RuntimeException('Moodle person routes did not preserve private reads, disabled mode, review validation and CSRF.');
}
$bindingResponse = $app->router->match($get->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid/sis/moodle/installation/')));
if ($bindingResponse->getStatusCode() !== 200 ||
    json_decode((string) $bindingResponse->getBody(), true, flags: JSON_THROW_ON_ERROR) !== ['binding' => null] ||
    !str_contains($bindingResponse->getHeaderLine('Cache-Control'), 'no-store')) {
    throw new RuntimeException('Moodle installation approval status did not remain private and local.');
}
foreach (['review' => ['reason' => 'Fictional institutional setup.'],
    'confirm' => ['review_token' => 'fictional-token'], 'verify' => []] as $action => $data) {
    $response = $teachingPost('/sis/moodle/installation/' . $action . '/', $data);
    if ($response->getStatusCode() !== ($action === 'review' ? 503 : 422)) {
        throw new RuntimeException('Moodle installation approval route did not enforce disabled mode and review requirements.');
    }
}
$moodleResponse = $app->router->match($get->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid/sis/moodle/status/')));
$moodleStatus = json_decode((string) $moodleResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($moodleResponse->getStatusCode() !== 200 || $moodleStatus !== ['enabled' => false] ||
    !str_contains($moodleResponse->getHeaderLine('Cache-Control'), 'no-store') ||
    $teachingPost('/sis/moodle/check/', [])->getStatusCode() !== 200) {
    throw new RuntimeException('Moodle administration did not preserve disabled mode, private responses and CSRF.');
}
$sis->access->staff = false;
$sis->access->grants = ['admin:dashboard', 'sis:catalog:manage'];
if ($app->router->match($get->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $moodleRequestPath)))->getStatusCode() !== 403 ||
    $teachingPost($moodleRequestPath . 'review/', ['username' => 'alex_example', 'email' => 'fictional@example.invalid', 'sign_in' => 'sso', 'reason' => 'Fictional review.'])->getStatusCode() !== 403 ||
    $teachingPost($moodleRequestPath . 'confirm/', ['review_token' => 'fictional-review'])->getStatusCode() !== 403) {
    throw new RuntimeException('Unrelated grants accessed Moodle account requests.');
}
if ($app->router->match($get->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $moodlePersonPath)))->getStatusCode() !== 403 ||
    $teachingPost($moodlePersonPath . 'review/', ['moodle_user_id' => '123', 'reason' => 'Fictional review.'])->getStatusCode() !== 403 ||
    $teachingPost($moodlePersonPath . 'confirm/', ['review_token' => 'fictional-review'])->getStatusCode() !== 403) {
    throw new RuntimeException('Unrelated grants accessed or changed Moodle person links.');
}
if ($app->router->match($get->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid/sis/moodle/installation/')))->getStatusCode() !== 403) {
    throw new RuntimeException('Unrelated grants disclosed Moodle installation approvals.');
}
foreach (['review' => ['reason' => 'Fictional institutional setup.'],
    'confirm' => ['review_token' => 'fictional-token'], 'verify' => []] as $action => $data) {
    if ($teachingPost('/sis/moodle/installation/' . $action . '/', $data)->getStatusCode() !== 403) {
        throw new RuntimeException('Unrelated grants changed Moodle installation approvals.');
    }
}
if ($app->router->match($get->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid/sis/moodle/status/')))->getStatusCode() !== 403 ||
    $teachingPost('/sis/moodle/check/', [])->getStatusCode() !== 403) {
    throw new RuntimeException('Unrelated permissions granted Moodle administration.');
}
$sis->access->staff = true;

$sis->access->grants = [];

$sectionPath = "/sis/sections/" . $teachingSection->id->value;
$created = $teachingPost($sectionPath . "/assignments/", [
    "title" => "Fictional assignment",
    "possible_hundredths" => 1000,
    "due_on" => "2026-08-11",
]);
if ($created->getStatusCode() !== 201) {
    throw new RuntimeException("The assignment create route failed.");
}
$assignmentId = json_decode((string) $created->getBody(), true, flags: JSON_THROW_ON_ERROR)["id"];
$assignmentPath = "/sis/assignments/" . $assignmentId;
$assignmentResponse = $app->router->match(
    $get->withUri(new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $assignmentPath . "/")),
);
$assignmentRecord = json_decode((string) $assignmentResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $assignmentResponse->getStatusCode() !== 200 ||
    !isset($assignmentRecord["revision"]) ||
    $teachingPost($assignmentPath . "/edit/", [
        "title" => "Revised fictional assignment",
        "possible_hundredths" => 1200,
        "due_on" => "2026-08-12",
        "revision" => $assignmentRecord["revision"],
    ])->getStatusCode() !== 200
) {
    throw new RuntimeException("The assignment editor routes failed.");
}
if (
    $teachingPost($sectionPath . "/attendance/", [
        "enrollment_id" => $teachingEnrollment->id->value,
        "student_id" => $teachingStudent->id->value,
        "held_on" => "2026-08-11",
        "status" => "present",
    ])->getStatusCode() !== 200
) {
    throw new RuntimeException("The attendance write route failed.");
}
foreach (["score-page", "attendance"] as $feed) {
    $response = $teachingPost(
        $sectionPath . "/students/" . $teachingStudent->id->value . "/" . $feed . "/",
        ["enrollment_id" => $teachingEnrollment->id->value],
    );
    $payload = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
    if ($response->getStatusCode() !== 200 || count($payload["items"] ?? []) !== 1) {
        throw new RuntimeException("A bounded teaching read route failed.");
    }
}
$filters = ["after" => "", "search" => "", "grade_status" => "all"];
$roster = $teachingPost("/sis/ui/context/roster/" . $teachingSection->id->value . "/", $filters);
$page = json_decode((string) $roster->getBody(), true, flags: JSON_THROW_ON_ERROR);
$exportPath = "/sis/ui/exports/roster/" . $teachingSection->id->value . "/";
if (
    $teachingPost($exportPath, $filters)->getStatusCode() !== 422
    || $teachingPost($exportPath, $filters + ["export_revision" => str_repeat("0", 64)])->getStatusCode() !== 409
) {
    throw new RuntimeException("Roster export accepted a missing or stale review.");
}
$export = $teachingPost($exportPath, $filters + ["export_revision" => $page["export_revision"]]);
if (
    $export->getStatusCode() !== 200 ||
    !str_contains($export->getHeaderLine("Content-Type"), "text/csv") ||
    !str_contains((string) $export->getBody(), "Institutional ID")
) {
    throw new RuntimeException("The explicit roster export route failed.");
}

// Room planning and booking decisions use real provider bindings and the same CSRF pipeline.
$buildingCreated = $teachingPost('/sis/buildings/', ['code' => 'LIB', 'name' => 'Fictional Library']);
if ($buildingCreated->getStatusCode() !== 201) {
    throw new RuntimeException('The building create route failed.');
}
$buildingId = json_decode((string) $buildingCreated->getBody(), true, flags: JSON_THROW_ON_ERROR)['id'];
$buildingResponse = $app->router->match($get->withUri(
    new \Laminas\Diactoros\Uri('https://campus.example.invalid/sis/buildings/' . $buildingId . '/')
));
$buildingRecord = json_decode((string) $buildingResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($buildingResponse->getStatusCode() !== 200 || $teachingPost('/sis/buildings/' . $buildingId . '/edit/', [
    'code' => 'LIB', 'name' => 'Fictional Campus Library', 'revision' => $buildingRecord['revision'],
])->getStatusCode() !== 200) {
    throw new RuntimeException('The building read/edit routes failed.');
}
$roomCreated = $teachingPost('/sis/rooms/', ['code' => 'Fictional.101', 'name' => 'Fictional seminar room',
    'building_id' => $buildingId, 'capacity' => 30]);
if ($roomCreated->getStatusCode() !== 201) {
    throw new RuntimeException("The room create route failed.");
}
$roomId = json_decode((string) $roomCreated->getBody(), true, flags: JSON_THROW_ON_ERROR)["id"];
$roomPath = "/sis/rooms/" . $roomId;
$roomResponse = $app->router->match(
    $get->withUri(new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $roomPath . "/")),
);
$roomRecord = json_decode((string) $roomResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
$planningWindow = ["starts_at" => "2026-08-11T09:00:00+00:00", "ends_at" => "2026-08-11T10:00:00+00:00"];
if (
    $roomResponse->getStatusCode() !== 200 ||
    !isset($roomRecord["revision"]) ||
    $teachingPost($roomPath . "/edit/", [
        "code" => "Fictional.102",
        "name" => "Fictional seminar room",
        "building_id" => $buildingId,
        "capacity" => 25,
        "revision" => $roomRecord["revision"],
    ])->getStatusCode() !== 200 ||
    $teachingPost($roomPath . "/availability/", $planningWindow)->getStatusCode() !== 200 ||
    $teachingPost($roomPath . "/agenda/", $planningWindow)->getStatusCode() !== 200
) {
    throw new RuntimeException("A protected room planning route failed.");
}
$categoryCreated = $teachingPost('/sis/booking-categories/', [
    'code' => 'MEETING', 'name' => 'Fictional office meetings', 'tone' => 'teal',
]);
$bookingCategoryId = json_decode((string) $categoryCreated->getBody(), true, flags: JSON_THROW_ON_ERROR)['id'];
$categoryRead = $app->router->match($get->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid/sis/booking-categories/' . $bookingCategoryId . '/'
)));
if ($categoryCreated->getStatusCode() !== 201 || $categoryRead->getStatusCode() !== 200
    || !str_contains($categoryRead->getHeaderLine('Cache-Control'), 'no-store')
    || $categoryRead->hasHeader('phpdebugbar-id')
    || $teachingPost('/sis/booking-categories/' . $bookingCategoryId . '/edit/', [
        'code' => 'MEETING', 'name' => 'Fictional office meetings', 'tone' => 'teal', 'active' => true, 'version' => 1,
    ])->getStatusCode() !== 409) {
    throw new RuntimeException('Category setup lost its private versioned provider boundary.');
}
foreach (['bookingcategories', 'activebookingcategories'] as $categoryDataset) {
    $response = $teachingPost('/sis/ui/data/' . $categoryDataset . '/', []);
    $items = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR)['items'] ?? [];
    if ($response->getStatusCode() !== 200 || array_column($items, 'id') !== [$bookingCategoryId]) {
        throw new RuntimeException('The protected category directory or choices failed.');
    }
}
$bookingResponse = $teachingPost("/sis/bookings/", [
    "room_id" => $roomId,
    "title" => "Fictional planning meeting",
    "slots" => [$planningWindow],
    "category_id" => $bookingCategoryId,
]);
if ($bookingResponse->getStatusCode() !== 201) {
    throw new RuntimeException("The booking request route failed.");
}
$bookingId = json_decode((string) $bookingResponse->getBody(), true, flags: JSON_THROW_ON_ERROR)["id"];
if (
    $teachingPost("/sis/bookings/" . $bookingId . "/approve/", [])->getStatusCode() !== 422 ||
    $teachingPost("/sis/bookings/" . $bookingId . "/approve/", ["version" => 0])->getStatusCode() !== 200 ||
    $teachingPost("/sis/bookings/" . $bookingId . "/cancel/", [])->getStatusCode() !== 422 ||
    $teachingPost("/sis/bookings/" . $bookingId . "/cancel/", ["version" => 0])->getStatusCode() !== 409 ||
    $teachingPost("/sis/bookings/" . $bookingId . "/cancel/", ["version" => 1])->getStatusCode() !== 200
) {
    throw new RuntimeException("Booking decisions failed to enforce the displayed version.");
}
if ($teachingPost('/sis/bookings/' . $bookingId . '/category/', [
    'category_id' => null, 'version' => 2,
])->getStatusCode() !== 200) {
    throw new RuntimeException('Category assignment failed through the protected booking provider.');
}

// The recurring planner is read-only until its reviewed request is confirmed.
$seriesContextResponse = $app->router->match($get->withUri(
    new \Laminas\Diactoros\Uri('https://campus.example.invalid/sis/bookings/planning/')
));
$seriesContext = json_decode((string) $seriesContextResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
$seriesBody = ['room_id' => $roomId, 'title' => 'Fictional recurring seminar', 'pattern' => [
    'from' => '2026-08-03', 'through' => '2026-08-19', 'start_time' => '10:00', 'end_time' => '11:00',
    'weekdays' => [1, 3], 'interval_weeks' => 1, 'excluded_dates' => [], 'overnight' => false,
    'timezone' => $seriesContext['timezone'],
]];
$seriesEvents = $sis->sql->rows('sis_history_events');
$seriesAudits = $sis->sql->rows('sis_audit');
$seriesReviewResponse = $teachingPost('/sis/bookings/planning/review/', $seriesBody);
$seriesReview = json_decode((string) $seriesReviewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($seriesContextResponse->getStatusCode() !== 200 || $seriesReviewResponse->getStatusCode() !== 200
    || count($seriesReview['items']) !== 6 || $seriesAudits !== $sis->sql->rows('sis_audit')
    || !str_contains($seriesReviewResponse->getHeaderLine('Cache-Control'), 'no-store')
    || str_contains((string) $seriesReviewResponse->getBody(), 'phpdebugbar')) {
    throw new RuntimeException('The recurring booking review lost its private read-only boundary.');
}
$seriesCreated = $teachingPost('/sis/bookings/planning/request/', $seriesBody + [
    'id' => $seriesContext['new_id'], 'revision' => $seriesReview['revision'],
]);
if ($seriesCreated->getStatusCode() !== 201
    || count($sis->sql->rows('sis_booking_slots', ['booking_id' => $seriesContext['new_id']])) !== 6
    || $seriesEvents !== $sis->sql->rows('sis_history_events')) {
    throw new RuntimeException('The recurring booking request failed through the actual provider stack.');
}

$timetableResponse = $teachingPost($roomPath . '/timetable/', ['date' => '2026-08-10']);
$timetable = json_decode((string) $timetableResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($timetableResponse->getStatusCode() !== 200 || count($timetable['days'] ?? []) !== 7
    || ($timetable['totals'] ?? []) !== ['approved' => 0, 'requested' => 2]
    || !str_contains($timetableResponse->getHeaderLine('Cache-Control'), 'no-store')
    || $timetableResponse->hasHeader('phpdebugbar-id')
    || $sis->sql->rows('sis_history_events') !== $seriesEvents
) {
    throw new RuntimeException('The private read-only weekly room route failed.');
}

$seriesPath = '/sis/bookings/' . $seriesContext['new_id'];
$seriesRead = $app->router->match($get->withUri(
    new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $seriesPath . '/')
));
$seriesRecord = json_decode((string) $seriesRead->getBody(), true, flags: JSON_THROW_ON_ERROR);
$meetingPath = $seriesPath . '/occurrences/' . $seriesRecord['occurrences'][2]['id'] . '/cancel/';
$meetingMissingVersion = $teachingPost($meetingPath, []);
$meetingCancelled = $teachingPost($meetingPath, ['version' => 0]);
$meetingRetry = $teachingPost($meetingPath, ['version' => 0]);
$meetingResult = json_decode((string) $meetingRetry->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($meetingMissingVersion->getStatusCode() !== 422 || $meetingCancelled->getStatusCode() !== 200
    || $meetingRetry->getStatusCode() !== 200 || ($meetingResult['version'] ?? null) !== 1
    || $sis->sql->rows('sis_history_events') !== $seriesEvents
    || !str_contains($meetingCancelled->getHeaderLine('Cache-Control'), 'no-store')
    || $meetingCancelled->hasHeader('phpdebugbar-id')) {
    throw new RuntimeException('The individual meeting cancellation lost its private version-checked boundary.');
}

$movePath = $seriesPath . '/occurrences/' . $seriesRecord['occurrences'][3]['id'] . '/reschedule/';
$moveInput = ['room_id' => $roomId, 'starts_at' => '2026-08-12T19:00:00+00:00',
    'ends_at' => '2026-08-12T20:00:00+00:00', 'version' => 1];
$moveReviewResponse = $teachingPost($movePath . 'review/', $moveInput);
$moveReview = json_decode((string) $moveReviewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($moveReviewResponse->getStatusCode() !== 200 || !($moveReview['available'] ?? false)) {
    throw new RuntimeException('The meeting reschedule review failed.');
}
$moveResponse = $teachingPost($movePath . 'confirm/', $moveInput + [
    'id' => $moveReview['new_id'], 'revision' => $moveReview['revision'],
]);
$moveView = $app->router->match($get->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid/sis/bookings/' . $moveReview['new_id'] . '/'
)));
$moveRecord = json_decode((string) $moveView->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($moveResponse->getStatusCode() !== 201 || $moveView->getStatusCode() !== 200
    || ($moveRecord['source_booking_id'] ?? null) !== $seriesContext['new_id']
    || !str_contains($moveResponse->getHeaderLine('Cache-Control'), 'no-store')
    || $moveResponse->hasHeader('phpdebugbar-id') || $sis->sql->rows('sis_history_events') !== $seriesEvents) {
    throw new RuntimeException('The private meeting reschedule lost its connected history or CSRF boundary.');
}

// The campus calendar shares week boundaries and returns complete, private filtered results.
$calendarContextResponse = $app->router->match($get->withUri(
    new \Laminas\Diactoros\Uri('https://campus.example.invalid/sis/calendar/context/')
));
$calendarResponse = $teachingPost('/sis/calendar/view/', ['date' => '2026-08-10',
    'building_id' => $buildingId, 'search' => 'Fictional']);
$calendarPayload = json_decode((string) $calendarResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($calendarContextResponse->getStatusCode() !== 200 || $calendarResponse->getStatusCode() !== 200
    || count($calendarPayload['days'] ?? []) !== 7 || count($calendarPayload['items'] ?? []) !== 1
    || ($calendarPayload['building']['id'] ?? null) !== $buildingId
    || !str_contains($calendarResponse->getHeaderLine('Cache-Control'), 'no-store')
    || $calendarResponse->hasHeader('phpdebugbar-id') || $sis->sql->rows('sis_history_events') !== $seriesEvents) {
    throw new RuntimeException('The private institution booking calendar lost its read-only CSRF boundary.');
}
foreach ([$roomPath . '/timetable/', '/sis/calendar/view/'] as $calendarPath) {
    $response = $teachingPost($calendarPath, ['date' => '2026-08-31', 'view' => 'month']);
    $payload = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
    if ($response->getStatusCode() !== 200 || ($payload['view'] ?? null) !== 'month'
        || ($payload['from'] ?? null) !== '2026-08-01' || ($payload['through'] ?? null) !== '2026-08-31'
        || count($payload['days'] ?? []) !== 31 || count($payload['items'] ?? []) !== 5
        || !str_contains($response->getHeaderLine('Cache-Control'), 'no-store')
        || $response->hasHeader('phpdebugbar-id') || $sis->sql->rows('sis_history_events') !== $seriesEvents) {
        throw new RuntimeException('A monthly booking read lost its complete private read-only boundary.');
    }
    if ($teachingPost($calendarPath, ['date' => '2026-02-30', 'view' => 'month'])->getStatusCode() !== 422
        || $teachingPost($calendarPath, ['date' => '2026-08-10', 'view' => 'year'])->getStatusCode() !== 422) {
        throw new RuntimeException('A booking calendar accepted an invalid date or view.');
    }
}

// Release full event snapshots after each independent comparison in this long-lived test process.
unset($seriesEvents);

// Employment editing, historical reads and decisions also boot through the real providers.
$employeeResponse = $teachingPost("/sis/employees/", [
    "person_id" => $teachingStudent->personId->value,
    "job_title" => "Fictional librarian",
]);
if ($employeeResponse->getStatusCode() !== 201) {
    throw new RuntimeException("The employment create route failed.");
}
$employeeId = json_decode((string) $employeeResponse->getBody(), true, flags: JSON_THROW_ON_ERROR)["id"];
$employeePath = "/sis/employees/" . $employeeId;
$employeeGet = $get->withUri(
    new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $employeePath . "/"),
);
$employeeDetails = $app->router->match($employeeGet);
$employee = json_decode((string) $employeeDetails->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $employeeDetails->getStatusCode() !== 200 ||
    !isset($employee["revision"]) ||
    !str_contains($employeeDetails->getHeaderLine("Cache-Control"), "no-store")
) {
    throw new RuntimeException("The private employment profile route failed.");
}
$timeResponse = $teachingPost("/sis/timesheets/", $planningWindow + [
    "employee_id" => $employeeId,
    "operation_id" => \Domain\Shared\ValueObject\EntityId::generate()->value,
]);
if ($timeResponse->getStatusCode() !== 201) {
    throw new RuntimeException("The time submit route failed.");
}
$timeId = json_decode((string) $timeResponse->getBody(), true, flags: JSON_THROW_ON_ERROR)["id"];
if (
    $teachingPost($employeePath . "/edit/", [
        "job_title" => "Fictional archivist",
        "revision" => $employee["revision"],
    ])->getStatusCode() !== 422 ||
    $teachingPost($employeePath . "/edit/", [
        "job_title" => "Fictional archivist",
        "active" => false,
        "revision" => $employee["revision"],
        "reason" => "Fictional staffing decision",
    ])->getStatusCode() !== 200 ||
    $teachingPost($employeePath . "/time-entries/", [])->getStatusCode() !== 200
) {
    throw new RuntimeException("Employment maintenance or history route failed.");
}
$timeGet = $get->withUri(
    new \Laminas\Diactoros\Uri("https://campus.example.invalid/sis/timesheets/" . $timeId . "/"),
);
if ($app->router->match($timeGet)->getStatusCode() !== 200) {
    throw new RuntimeException("Inactive employment hid historical time.");
}
$previousActor = $sis->access->actor;
$sis->access->actor = $sis->user();
if (
    $teachingPost("/sis/timesheets/" . $timeId . "/decision/", ["approve" => true])->getStatusCode() !==
        422 ||
    $teachingPost("/sis/timesheets/" . $timeId . "/decision/", ["version" => 0])->getStatusCode() !== 422 ||
    $teachingPost("/sis/timesheets/" . $timeId . "/decision/", [
        "approve" => true,
        "version" => 0,
    ])->getStatusCode() !== 200 ||
    $teachingPost("/sis/timesheets/" . $timeId . "/decision/", [
        "approve" => false,
        "version" => 0,
    ])->getStatusCode() !== 409
) {
    throw new RuntimeException("The version-checked historical time decision route failed.");
}
$sis->access->actor = $previousActor;

// Student program maintenance keeps the institutional entry term and runs through real middleware.
$studentPath = "/sis/students/" . $teachingStudent->id->value;
$recordGet = $get->withUri(
    new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $studentPath . "/record/"),
);
$recordResponse = $app->router->match($recordGet);
$studentRecord = json_decode((string) $recordResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $recordResponse->getStatusCode() !== 200 ||
    !isset($studentRecord["revision"]) ||
    !str_contains($recordResponse->getHeaderLine("Cache-Control"), "no-store")
) {
    throw new RuntimeException("The private student record route failed.");
}
$originalPrograms = $teachingPost($studentPath . "/programs/", []);
$originalAssignment = json_decode((string) $originalPrograms->getBody(), true, flags: JSON_THROW_ON_ERROR)[
"items"
][0];
$additionalProgram = \Domain\Shared\ValueObject\EntityId::generate();
$sis->sql->insert("sis_programs", [
    "id" => $additionalProgram->value,
    "code" => "FIX.PROGRAM",
    "title" => "Fictional program",
]);
$assignmentReview = $teachingPost($studentPath . "/programs/assign/review/", [
    "program_id" => $additionalProgram->value, "entry_term_id" => $sis->term->value,
    "revision" => $studentRecord["revision"], "reason" => "Fictional additional program assignment."]);
if ($assignmentReview->getStatusCode() !== 200) {
    throw new RuntimeException("Program assignment review failed.");
}
$assignmentPreview = json_decode((string) $assignmentReview->getBody(), true, flags: JSON_THROW_ON_ERROR);
$assignedResponse = $teachingPost($studentPath . "/programs/assign/commit/", ["review_token" => $assignmentPreview["review_token"]]);
if ($assignedResponse->getStatusCode() !== 201) {
    throw new RuntimeException("Program assignment confirmation failed.");
}
$assignmentId = json_decode((string) $assignedResponse->getBody(), true, flags: JSON_THROW_ON_ERROR)["assignment_id"];
$primaryDecision = static function (string $assignment, string $revision) use ($teachingPost, $studentPath): int {
    $response = $teachingPost($studentPath . "/primary-program/review/", ["assignment_id" => $assignment,
        "revision" => $revision, "reason" => "Fictional primary-program decision."]);
    if ($response->getStatusCode() !== 200) {
        return $response->getStatusCode();
    }
    $preview = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
    return $teachingPost($studentPath . "/primary-program/commit/", ["assignment_id" => $assignment,
        "review_token" => $preview["review_token"]])->getStatusCode();
};
if (
    $primaryDecision($assignmentId, $studentRecord["revision"]) !== 200
) {
    throw new RuntimeException("The primary program route failed.");
}
$fresh = json_decode((string) $app->router->match($recordGet)->getBody(), true, flags: JSON_THROW_ON_ERROR);
$activityDecision = static function (
    bool $active,
    string $revision
) use (
    $teachingPost,
    $studentPath,
    $sis,
): int {
    $review = $teachingPost($studentPath . "/activity/review/", [
        "active" => $active,
        "effective_on" => $sis->clock->now()->format("Y-m-d"),
        "reason" => "Fictional activity smoke decision.",
        "revision" => $revision,
    ]);
    if ($review->getStatusCode() !== 200) {
        return $review->getStatusCode();
    }
    $preview = json_decode((string) $review->getBody(), true, flags: JSON_THROW_ON_ERROR);
    return $teachingPost($studentPath . "/activity/commit/", [
        "review_token" => $preview["review_token"],
    ])->getStatusCode();
};
if (
    $fresh["entry_term"] !== $studentRecord["entry_term"] ||
    $teachingPost($studentPath . "/activity/review/", ["revision" => $fresh["revision"]])->getStatusCode() !==
        422 ||
    $activityDecision(false, $studentRecord["revision"]) !== 409 ||
    $activityDecision(false, $fresh["revision"]) !== 200
) {
    throw new RuntimeException("Student activity or entry-term protection failed.");
}
$inactive = json_decode(
    (string) $app->router->match($recordGet)->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR,
);
if ($activityDecision(true, $inactive["revision"]) !== 200) {
    throw new RuntimeException("Student reactivation failed.");
}
$fresh = json_decode((string) $app->router->match($recordGet)->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $primaryDecision($originalAssignment["id"], $fresh["revision"]) !== 200
) {
    throw new RuntimeException("The original primary program could not be selected.");
}
$programPage = json_decode(
    (string) $teachingPost($studentPath . "/programs/", [])->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR,
);
$selected = array_values(
    array_filter($programPage["items"], static fn($row) => $row["id"] === $assignmentId),
)[0];
$programStatusPath = $studentPath . "/programs/" . $assignmentId . "/status/";
$programStatusReview = $teachingPost($programStatusPath . "review/", ["active" => false,
    "revision" => $selected["revision"], "reason" => "Fictional program closure."]);
if ($programStatusReview->getStatusCode() !== 200) {
    throw new RuntimeException("Program status review failed.");
}
$programStatusToken = json_decode(
    (string) $programStatusReview->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR,
)["review_token"];
if ($teachingPost($programStatusPath . "commit/", ["review_token" => $programStatusToken])->getStatusCode() !== 200) {
    throw new RuntimeException("Program status confirmation failed.");
}

// Restrictions and encrypted notes use the real provider, explicit operation IDs and CSRF protection.
$holdId = \Domain\Shared\ValueObject\EntityId::generate()->value;
$holdData = [
    "operation_id" => $holdId,
    "person_id" => $teachingStudent->personId->value,
    "code" => "ADVISING",
    "severity" => 99,
    "starts_on" => "2026-08-01",
    "ends_on" => "2026-08-20",
    "blocks_staff" => true,
    "note" => "Fictional internal note",
];
if (
    $teachingPost("/sis/restrictions/", $holdData)->getStatusCode() !== 201 ||
    $teachingPost("/sis/restrictions/", $holdData)->getStatusCode() !== 201 ||
    count($sis->sql->rows("sis_restrictions", ["id" => $holdId])) !== 1
) {
    throw new RuntimeException("Restriction creation was not repeatable.");
}
$holdGet = $get->withUri(
    new \Laminas\Diactoros\Uri("https://campus.example.invalid/sis/restrictions/" . $holdId . "/"),
);
$holdResponse = $app->router->match($holdGet);
$hold = json_decode((string) $holdResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
$officesResponse = $teachingPost('/sis/offices/', []);
$officeChoices = json_decode((string) $officesResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
$holdQueue = $teachingPost('/sis/restrictions/queue/', []);
if ($officesResponse->getStatusCode() !== 200 || $holdQueue->getStatusCode() !== 200
    || ($officeChoices['items'][0]['id'] ?? null) !== $sis->office->value
    || $hold['office_id'] !== $sis->office->value
    || $teachingPost('/sis/offices/people/', ['search' => 'Example'])->getStatusCode() !== 200
    || $teachingPost('/sis/offices/accounts/', ['search' => 'Example'])->getStatusCode() !== 200
    || !str_contains($holdQueue->getHeaderLine('Cache-Control'), 'no-store') || $holdQueue->hasHeader('phpdebugbar-id')) {
    throw new RuntimeException('Office-scoped holds or minimal private directories failed to boot.');
}
if (
    $holdResponse->getStatusCode() !== 200 ||
    !isset($hold["revision"]) ||
    !str_contains($holdResponse->getHeaderLine("Cache-Control"), "no-store") ||
    $teachingPost(
        "/sis/persons/" . $teachingStudent->personId->value . "/restrictions/",
        [],
    )->getStatusCode() !== 200 ||
    $teachingPost("/sis/restrictions/" . $holdId . "/end/", ["ends_on" => "2026-08-15"])->getStatusCode() !==
        422 ||
    $teachingPost("/sis/restrictions/" . $holdId . "/end/", [
        "ends_on" => "2026-08-15",
        "revision" => $hold["revision"],
        "operation_id" => \Domain\Shared\ValueObject\EntityId::generate()->value,
        "reason" => "Fictional hold resolution.",
    ])->getStatusCode() !== 200 ||
    $teachingPost("/sis/restrictions/" . $holdId . "/end/", [
        "ends_on" => "2026-08-12",
        "revision" => $hold["revision"],
        "operation_id" => \Domain\Shared\ValueObject\EntityId::generate()->value,
        "reason" => "Fictional hold resolution.",
    ])->getStatusCode() !== 409
) {
    throw new RuntimeException("Restriction reads or stale-save protection failed.");
}
$noteData = [
    "operation_id" => \Domain\Shared\ValueObject\EntityId::generate()->value,
    "note" => "Fictional follow-up",
];
if (
    $teachingPost("/sis/restrictions/" . $holdId . "/notes/append/", $noteData)->getStatusCode() !== 200 ||
    $teachingPost("/sis/restrictions/" . $holdId . "/notes/append/", $noteData)->getStatusCode() !== 200
) {
    throw new RuntimeException("A staff note could not be appended repeatably.");
}
$notesResponse = $teachingPost("/sis/restrictions/" . $holdId . "/notes/", []);
$holdHistory = $teachingPost('/sis/restrictions/' . $holdId . '/history/', ['cursor' => '']);
$holdHistoryBody = json_decode((string) $holdHistory->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $holdHistory->getStatusCode() !== 200
    || array_column($holdHistoryBody['items'] ?? [], 'action') !== ['placed', 'ended']
    || !str_contains($holdHistory->getHeaderLine('Cache-Control'), 'no-store')
    || $holdHistory->hasHeader('phpdebugbar-id')
    || str_contains((string) $holdHistory->getBody(), 'Fictional hold resolution.')
) {
    throw new RuntimeException('Private, curated restriction history failed.');
}
$notes = json_decode((string) $notesResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $notesResponse->getStatusCode() !== 200 ||
    count($notes["items"] ?? []) !== 3 ||
    str_contains(
        json_encode($sis->sql->rows("sis_restriction_notes"), JSON_THROW_ON_ERROR),
        "Fictional follow-up",
    )
) {
    throw new RuntimeException("Encrypted staff-note storage or authorized read failed.");
}
$sis->access->staff = false;
if (
    $app->router->match($holdGet)->getStatusCode() !== 403 ||
    $teachingPost('/sis/restrictions/' . $holdId . '/history/', [])->getStatusCode() !== 403 ||
    $teachingPost("/sis/restrictions/" . $holdId . "/notes/", [])->getStatusCode() !== 403
) {
    throw new RuntimeException("Student ownership exposed internal restriction notes.");
}
$sis->access->staff = true;

// A separate capability and the existing protected hold stream govern reviewed office handoffs.
$holdHandoffOffice = \Domain\Shared\ValueObject\EntityId::generate()->value;
if ($teachingPost('/sis/offices/' . $holdHandoffOffice . '/save/', [
    'code' => 'HANDOFF', 'name' => 'Fictional receiving office', 'active' => true, 'revision' => -1,
])->getStatusCode() !== 200) {
    throw new RuntimeException('The handoff receiving office could not be set up.');
}
$holdHandoffPath = '/sis/restrictions/' . $holdId . '/handoff/';
$holdHandoffReview = $teachingPost($holdHandoffPath . 'review/', [
    'to_office_id' => $holdHandoffOffice, 'reason' => 'Fictional reviewed handoff.',
]);
$holdHandoffBody = json_decode((string) $holdHandoffReview->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($holdHandoffReview->getStatusCode() !== 200 || !isset($holdHandoffBody['review_token'])
    || !str_contains($holdHandoffReview->getHeaderLine('Cache-Control'), 'no-store')
    || $holdHandoffReview->hasHeader('phpdebugbar-id')) {
    throw new RuntimeException('The private handoff review did not boot.');
}
$holdHandoffPayload = ['review_token' => $holdHandoffBody['review_token'], 'acknowledge_access' => true];
if ($teachingPost($holdHandoffPath . 'confirm/', $holdHandoffPayload)->getStatusCode() !== 200
    || $teachingPost($holdHandoffPath . 'confirm/', $holdHandoffPayload)->getStatusCode() !== 200) {
    throw new RuntimeException('The reviewed handoff was not safely repeatable.');
}
$holdReturnReview = $teachingPost($holdHandoffPath . 'review/', [
    'to_office_id' => $sis->office->value, 'reason' => 'Fictional return handoff.',
]);
$holdReturnBody = json_decode((string) $holdReturnReview->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($holdReturnReview->getStatusCode() !== 200 || $teachingPost($holdHandoffPath . 'confirm/', [
    'review_token' => $holdReturnBody['review_token'], 'acknowledge_access' => true,
])->getStatusCode() !== 200 || $teachingPost('/sis/offices/' . $holdHandoffOffice . '/save/', [
    'code' => 'HANDOFF', 'name' => 'Fictional receiving office', 'active' => false, 'revision' => 0,
])->getStatusCode() !== 200) {
    throw new RuntimeException('The recorded return handoff or office retirement failed.');
}

// Follow-up stays in the existing office record and private browser transport.
$holdWorkPath = "/sis/restrictions/" . $holdId . "/follow-up/";
$holdWorkRequest = new \Qubus\Http\ServerRequest([], [], $holdWorkPath, "GET");
$holdWorkResponse = $app->router->match($holdWorkRequest);
$holdWork = json_decode(
    (string) $holdWorkResponse->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR,
);
if (
    $holdWorkResponse->getStatusCode() !== 200 ||
    !str_contains(
        $holdWorkResponse->getHeaderLine("Cache-Control"),
        "no-store",
    ) ||
    $holdWorkResponse->hasHeader("phpdebugbar-id")
) {
    throw new RuntimeException(
        "The private office follow-up could not be read.",
    );
}
$holdWorkPayload = [
    "office_id" => $holdWork["office_id"],
    "work_revision" => $holdWork["work_revision"],
    "assigned_user_id" => null,
    "follow_up_on" => "2026-08-12",
];
if (
    $teachingPost(
        $holdWorkPath . "save/",
        $holdWorkPayload,
    )->getStatusCode() !== 200 ||
    $teachingPost(
        $holdWorkPath . "save/",
        $holdWorkPayload,
    )->getStatusCode() !== 200 ||
    $teachingPost($holdWorkPath . "people/", [
        "search" => "",
    ])->getStatusCode() !== 200
) {
    throw new RuntimeException(
        "The private follow-up paths did not preserve repeat saves.",
    );
}
$holdMissingDate = $holdWorkPayload;
unset($holdMissingDate["follow_up_on"]);
if (
    $teachingPost(
        $holdWorkPath . "save/",
        $holdMissingDate,
    )->getStatusCode() !== 422
) {
    throw new RuntimeException(
        "An omitted follow-up date silently cleared saved work.",
    );
}
$holdWorkAfter = json_decode(
    (string) $app->router->match($holdWorkRequest)->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR,
);
if ($holdWorkAfter["follow_up_on"] !== "2026-08-12") {
    throw new RuntimeException("The saved follow-up date was lost.");
}

// Transfer catalog maintenance and reviewed awards use the same provider and protected browser transport.
$institutionResponse = $teachingPost("/sis/external-institutions/", [
    "code" => "EXT.1",
    "name" => "Fictional College",
]);
$institutionId = json_decode((string) $institutionResponse->getBody(), true, flags: JSON_THROW_ON_ERROR)[
"id"
];
$externalResponse = $teachingPost("/sis/external-courses/", [
    "institution_id" => $institutionId,
    "code" => "MATH.101",
    "title" => "External algebra",
]);
$externalId = json_decode((string) $externalResponse->getBody(), true, flags: JSON_THROW_ON_ERROR)["id"];
$sis->sql->insert("sis_grades", [
    "id" => \Domain\Shared\ValueObject\EntityId::generate()->value,
    "code" => "TR",
    "points_milli" => 0,
    "passes" => 1,
    "counts_gpa" => 0,
]);
$equivalencyResponse = $teachingPost("/sis/transfer-equivalencies/", [
    "institution_id" => $institutionId,
    "external_course_id" => $externalId,
    "course_id" => $teachingSection->courseId->value,
    "starts_on" => "2020-01-01",
    "minimum_grade_rank" => 2,
    "credits_milli" => 3000,
    "awarded_grade" => "tr",
]);
$equivalencyId = json_decode((string) $equivalencyResponse->getBody(), true, flags: JSON_THROW_ON_ERROR)[
"id"
];
$transferPath = "/sis/ui/transfer/equivalencies/" . $equivalencyId . "/";
$transferGet = $get->withUri(new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $transferPath));
$transferResponse = $app->router->match($transferGet);
$reviewed = json_decode((string) $transferResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
$awardData = [
    "operation_id" => \Domain\Shared\ValueObject\EntityId::generate()->value,
    "student_id" => $teachingStudent->id->value,
    "institution_id" => $institutionId,
    "equivalency_id" => $equivalencyId,
    "term_id" => $sis->term->value,
    "completed_on" => "2026-05-01",
    "grade_rank" => 2,
    "course_version_id" => $sis->publishCourse($teachingSection->courseId)->value,
];
$courseChoicesPath = "/sis/transfer-equivalencies/" . $equivalencyId . "/course-versions/";
$sis->access->staff = false;
$sis->access->grants = ["sis:transfer:manage", "sis:student:read"];
$choiceResponse = $teachingPost($courseChoicesPath, []);
$choiceData = json_decode((string) $choiceResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $choiceResponse->getStatusCode() !== 200 ||
    !in_array($awardData["course_version_id"], array_column($choiceData["items"] ?? [], "version_id"), true) ||
    str_contains((string) $choiceResponse->getBody(), "actor_id") ||
    str_contains((string) $choiceResponse->getBody(), '"reason"')
) {
    throw new RuntimeException("Curated course choices failed transfer-office provider boundaries.");
}
$awardPath = "/sis/transfer-awards/";
$confirmation = $awardData + ["revision" => $reviewed["revision"]];
$studentFacts = static fn(): array => [
    EventStoreFixture::historyDigest($sis->sql),
    $sis->sql->rows("sis_academic_credits", ["student_id" => $teachingStudent->id->value]),
];
$beforeAward = $studentFacts();
foreach ([["sis:transfer:manage"], ["sis:student:read"]] as $grants) {
    $sis->access->grants = $grants;
    if (
        $teachingPost($courseChoicesPath, [])->getStatusCode() !== 403 ||
        $teachingPost($awardPath, $confirmation)->getStatusCode() !== 403 ||
        $beforeAward !== $studentFacts()
    ) {
        throw new RuntimeException("A single duty allowed transfer award access or changed protected facts.");
    }
}

$sis->access->grants = ["sis:transfer:manage", "sis:student:read"];
$withoutPublication = $confirmation;
unset($withoutPublication["course_version_id"]);
$withoutReference = $confirmation;
unset($withoutReference["operation_id"]);
if (
    $institutionResponse->getStatusCode() !== 201 ||
    $externalResponse->getStatusCode() !== 201 ||
    $equivalencyResponse->getStatusCode() !== 201 ||
    $transferResponse->getStatusCode() !== 200 ||
    !isset($reviewed["revision"]) ||
    $reviewed["awarded_grade"] !== "TR" ||
    !str_contains($transferResponse->getHeaderLine("Cache-Control"), "no-store") ||
    $teachingPost($awardPath, $withoutPublication)->getStatusCode() !== 422 ||
    $teachingPost($awardPath, $withoutReference)->getStatusCode() !== 422 ||
    $teachingPost($awardPath, $awardData)->getStatusCode() !== 422 ||
    $beforeAward !== $studentFacts()
) {
    throw new RuntimeException("An incomplete transfer confirmation succeeded or changed protected facts.");
}
$acceptedAward = $teachingPost($awardPath, $confirmation);
if ($acceptedAward->getStatusCode() !== 201 || $beforeAward === $studentFacts()) {
    throw new RuntimeException("Transfer staff with both duties could not confirm a reviewed award.");
}
$acceptedBody = (string) $acceptedAward->getBody();
$sis->access->staff = true;
$sis->access->grants = [];
$editedEquivalency = $teachingPost($transferPath . "edit/", [
    "starts_on" => "2020-01-01",
    "minimum_grade_rank" => 2,
    "credits_milli" => 3125,
    "awarded_grade" => "TR",
    "revision" => $reviewed["revision"],
]);
if ($editedEquivalency->getStatusCode() !== 200) {
    throw new RuntimeException("The later reviewed catalog edit failed.");
}
$afterEdit = $studentFacts();
$newReference = array_replace($confirmation, [
    "operation_id" => \Domain\Shared\ValueObject\EntityId::generate()->value,
]);
$sis->access->staff = false;
$sis->access->grants = ["sis:transfer:manage"];
if ($teachingPost($awardPath, $confirmation)->getStatusCode() !== 403 || $afterEdit !== $studentFacts()) {
    throw new RuntimeException("An earlier confirmation bypassed current transfer award duties.");
}
$sis->access->grants = ["sis:transfer:manage", "sis:student:read"];
$retryAward = $teachingPost($awardPath, $confirmation);
if (
    $retryAward->getStatusCode() !== 201 ||
    (string) $retryAward->getBody() !== $acceptedBody ||
    $teachingPost($awardPath, $newReference)->getStatusCode() !== 409 ||
    $afterEdit !== $studentFacts() ||
    $teachingPost($transferPath . "awards/", [])->getStatusCode() !== 200 ||
    $teachingPost("/sis/ui/transfer/institutions/" . $institutionId . "/children/", [])->getStatusCode() !== 200
) {
    throw new RuntimeException("Transfer recovery or stale catalog revision handling failed.");
}
$sis->access->grants = [];
$sis->access->staff = false;
if (
    $app->router->match($transferGet)->getStatusCode() !== 403 ||
    $teachingPost($transferPath . "awards/", [])->getStatusCode() !== 403
) {
    throw new RuntimeException("A student owner accessed registrar transfer administration.");
}
$sis->access->staff = true;

// Report definitions, bounded execution and page CSV use the real provider and browser CSRF envelope.
$reportResponse = $teachingPost("/sis/reports/", [
    "name" => "Fictional inactive cohort",
    "program_id" => $sis->program->value,
    "term_id" => $sis->term->value,
    "active" => false,
]);
$reportId = json_decode((string) $reportResponse->getBody(), true, flags: JSON_THROW_ON_ERROR)["id"];
$reportPath = "/sis/reports/" . $reportId . "/";
$reportGet = $get->withUri(new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $reportPath));
$reportMetadataResponse = $app->router->match($reportGet);
$reportMetadata = json_decode((string) $reportMetadataResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
$reportPageResponse = $teachingPost($reportPath . "run/", ["after" => ""]);
$reportPage = json_decode((string) $reportPageResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $teachingPost($reportPath . "export/", [])->getStatusCode() !== 422
    || $teachingPost($reportPath . "export/", ["export_revision" => str_repeat("0", 64)])->getStatusCode() !== 409
) {
    throw new RuntimeException("Student report accepted a missing or stale review.");
}
$reportCsvResponse = $teachingPost($reportPath . "export/", [
    "after" => "",
    "export_revision" => $reportPage["export_revision"],
]);
if (
    $reportResponse->getStatusCode() !== 201 ||
    $reportMetadataResponse->getStatusCode() !== 200 ||
    $reportMetadata["active"] !== false ||
    !$reportMetadata["can_run"] ||
    !$reportMetadata["can_manage"] ||
    $reportPageResponse->getStatusCode() !== 200 ||
    $reportPage["limit"] !== 50 ||
    count($reportPage["items"]) > 50 ||
    !array_key_exists("next_after", $reportPage) ||
    $reportCsvResponse->getStatusCode() !== 200 ||
    !str_starts_with($reportCsvResponse->getHeaderLine("Content-Type"), "text/csv") ||
    !str_contains($reportCsvResponse->getHeaderLine("Content-Disposition"), "student-report-page.csv") ||
    !str_contains($reportMetadataResponse->getHeaderLine("Cache-Control"), "no-store") ||
    $teachingPost($reportPath . "run/", ["after" => "not-a-ulid"])->getStatusCode() !== 422
) {
    throw new RuntimeException("Report metadata, bounded pages, CSV or cursor validation failed.");
}
$sis->access->staff = false;
if (
    $app->router->match($reportGet)->getStatusCode() !== 403 ||
    $teachingPost($reportPath . "run/", [])->getStatusCode() !== 403 ||
    $teachingPost($reportPath . "export/", [])->getStatusCode() !== 403
) {
    throw new RuntimeException("Owning a report bypassed execution or management permission.");
}
$sis->access->staff = true;

// A reviewed registration group resolves through real providers, CSRF and the typed browser transport.
$batchStudent = $sis->student();
$batchData = [
    "section_id" => $teachingSection->id->value,
    "student_ids" => [$teachingStudent->id->value, $batchStudent->id->value],
];
$batchReviewResponse = $teachingPost("/sis/registration-batches/review/", $batchData);
$batchReview = json_decode((string) $batchReviewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $batchReviewResponse->getStatusCode() !== 200 ||
    !isset($batchReview["revision"], $batchReview["operation_id"]) ||
    count($batchReview["students"] ?? []) !== 2 ||
    $teachingPost("/sis/registration-batches/commit/", $batchData)->getStatusCode() !== 422
) {
    throw new RuntimeException("The registration group could not be reviewed through the provider.");
}
$batchCommit = $batchData + [
    "revision" => $batchReview["revision"],
    "review_token" => $batchReview["review_token"],
    "operation_id" => $batchReview["operation_id"],
];
$batchCommitted = $teachingPost("/sis/registration-batches/commit/", $batchCommit);
$batchResult = json_decode((string) $batchCommitted->getBody(), true, flags: JSON_THROW_ON_ERROR);
$batchRepeated = $teachingPost("/sis/registration-batches/commit/", $batchCommit);
$batchGet = $get->withUri(
    new \Laminas\Diactoros\Uri(
        "https://campus.example.invalid/sis/registration-batches/" . $batchReview["operation_id"] . "/",
    ),
);
$batchReceipt = $app->router->match($batchGet);
if (
    $batchCommitted->getStatusCode() !== 200 ||
    ($batchResult["created"] ?? null) !== 1 ||
    ($batchResult["existing"] ?? null) !== 1 ||
    $batchRepeated->getStatusCode() !== 200 ||
    json_decode((string) $batchRepeated->getBody(), true, flags: JSON_THROW_ON_ERROR) !== $batchResult ||
    $batchReceipt->getStatusCode() !== 200 ||
    !str_contains($batchReceipt->getHeaderLine("Cache-Control"), "no-store")
) {
    throw new RuntimeException("Registration batch confirmation or repeatable receipt failed.");
}
$batchActor = $sis->access->actor;
$sis->access->actor = $sis->user();
if ($app->router->match($batchGet)->getStatusCode() !== 403) {
    throw new RuntimeException("Another staff member read the private registration receipt.");
}
$sis->access->actor = $batchActor;
$sis->access->staff = false;
if (
    $app->router->match($batchGet)->getStatusCode() !== 403 ||
    $teachingPost("/sis/registration-batches/review/", $batchData)->getStatusCode() !== 403 ||
    $teachingPost("/sis/registration-batches/commit/", $batchCommit)->getStatusCode() !== 403
) {
    throw new RuntimeException("Receipt ownership bypassed current registration permission.");
}
$sis->access->staff = true;

// Guided hiatus cases coordinate metadata, effective-dated course changes and activity through real DI/CSRF.
$caseStudent = $sis->student();
$caseSection = $sis->section(20, 0);
$sis->service->register($caseStudent->id, $caseSection->id, true);
$casePath = "/sis/students/" . $caseStudent->id->value;
$caseDraft = [
    "code" => "W",
    "starts_on" => $sis->clock->now()->format("Y-m-d"),
    "note" => "Fictional registrar case",
];
$caseReviewResponse = $teachingPost($casePath . "/hiatus-workflow/review/", $caseDraft);
$caseReview = json_decode((string) $caseReviewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $caseReviewResponse->getStatusCode() !== 200 ||
    !isset($caseReview["revision"], $caseReview["operation_id"]) ||
    !$caseReview["defaults"]["deactivate"] ||
    count($caseReview["defaults"]["section_ids"]) !== 1
) {
    throw new RuntimeException("The guided hiatus plan did not resolve through its provider.");
}
$caseCommit = $caseDraft + [
    "deactivate" => true,
    "section_ids" => [$caseSection->id->value],
    "revision" => $caseReview["revision"],
    "operation_id" => $caseReview["operation_id"],
    "review_token" => $caseReview["review_token"],
];
$caseCommitted = $teachingPost($casePath . "/hiatus-workflow/commit/", $caseCommit);
$caseRepeated = $teachingPost($casePath . "/hiatus-workflow/commit/", $caseCommit);
$caseBody = json_decode((string) $caseCommitted->getBody(), true, flags: JSON_THROW_ON_ERROR);
$caseGet = $get->withUri(
    new \Laminas\Diactoros\Uri(
        "https://campus.example.invalid" . $casePath . "/hiatuses/" . $caseReview["operation_id"] . "/",
    ),
);
$caseViewResponse = $app->router->match($caseGet);
$caseView = json_decode((string) $caseViewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $caseCommitted->getStatusCode() !== 201 ||
    $caseRepeated->getStatusCode() !== 201 ||
    json_decode((string) $caseRepeated->getBody(), true, flags: JSON_THROW_ON_ERROR) !== $caseBody ||
    $caseBody["impact"]["student_active"] !== false ||
    count($caseBody["impact"]["course_changes"]) !== 1 ||
    $caseViewResponse->getStatusCode() !== 200 ||
    $caseView["comment"] !== "Fictional registrar case" ||
    !str_contains($caseViewResponse->getHeaderLine("Cache-Control"), "no-store") ||
    $teachingPost($casePath . "/hiatuses/", [])->getStatusCode() !== 200 ||
    $teachingPost($casePath . "/hiatuses/" . $caseView["id"] . "/history/", [])->getStatusCode() !== 200
) {
    throw new RuntimeException("Guided hiatus confirmation, repeatable outcomes or private history failed.");
}
$caseEnd = [
    "operation_id" => \Domain\Shared\ValueObject\EntityId::generate()->value,
    "ends_on" => "2026-12-01",
    "revision" => $caseView["revision"],
    "note" => "Fictional end date",
];
if (
    $teachingPost($casePath . "/hiatuses/" . $caseView["id"] . "/end/", $caseEnd)->getStatusCode() !== 200 ||
    $teachingPost($casePath . "/hiatuses/" . $caseView["id"] . "/end/", $caseEnd)->getStatusCode() !== 200 ||
    $teachingPost($casePath . "/hiatuses/" . $caseView["id"] . "/end/", [
        "operation_id" => \Domain\Shared\ValueObject\EntityId::generate()->value,
        "ends_on" => "2026-12-02",
        "revision" => $caseView["revision"],
        "note" => "Fictional stale amendment",
    ])->getStatusCode() !== 409
) {
    throw new RuntimeException("Hiatus amendment revisions or retry handling failed.");
}
$sis->access->staff = false;
if (
    $app->router->match($caseGet)->getStatusCode() !== 403 ||
    $teachingPost($casePath . "/hiatuses/", [])->getStatusCode() !== 403 ||
    $teachingPost($casePath . "/hiatuses/" . $caseView["id"] . "/history/", [])->getStatusCode() !== 403 ||
    $teachingPost($casePath . "/hiatus-workflow/review/", $caseDraft)->getStatusCode() !== 403
) {
    throw new RuntimeException("Ordinary student access exposed private staff hiatus cases.");
}
$sis->access->staff = true;

// Return review/confirmation uses the real registrar service and preserves the withdrawal history.
$returnHiatus = new \Domain\Student\StudentHiatus(
    \Domain\Shared\ValueObject\EntityId::generate(),
    $caseStudent->id,
    \Domain\Student\Enum\HiatusCode::Leave,
    new \Domain\Shared\ValueObject\DateRange($sis->clock->now()->modify("-2 days")->setTime(0, 0)),
);
$app->make(\Domain\Student\Service\HiatusService::class)->create($returnHiatus, "Fictional return fixture");
$returnPath = $casePath . "/hiatuses/" . $returnHiatus->id->value;
$returnReviewResponse = $teachingPost($returnPath . "/return/review/", [
    "return_on" => $sis->clock->now()->format("Y-m-d"),
]);
$returnReview = json_decode((string) $returnReviewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($returnReviewResponse->getStatusCode() !== 200 || !isset($returnReview["revision"])) {
    throw new RuntimeException("The return review did not resolve through the real provider.");
}
$returnData = [
    "return_on" => $returnReview["return_on"],
    "revision" => $returnReview["revision"],
    "operation_id" => $returnReview["operation_id"],
    "review_token" => $returnReview["review_token"],
    "reactivate" => true,
    "note" => "Fictional registrar return",
];
$returnCommit = $teachingPost($returnPath . "/return/commit/", $returnData);
$returnRetry = $teachingPost($returnPath . "/return/commit/", $returnData);
$returnGet = $get->withUri(
    new \Laminas\Diactoros\Uri(
        "https://campus.example.invalid" . $returnPath . "/returns/" . $returnReview["operation_id"] . "/",
    ),
);
if (
    $returnCommit->getStatusCode() !== 201 ||
    $returnRetry->getStatusCode() !== 201 ||
    !$sis->admissions->student($caseStudent->id)->active ||
    $app->router->match($returnGet)->getStatusCode() !== 200
) {
    throw new RuntimeException("A real return confirmation or repeatable receipt failed.");
}
$sis->access->staff = false;
if ($app->router->match($returnGet)->getStatusCode() !== 403) {
    throw new RuntimeException("Student access exposed a registrar return receipt.");
}
$sis->access->staff = true;

// Catalog plans use the same CSRF-protected envelope and provider aliases.
$catalogWorkflow = $app->make(\Domain\Catalog\Service\OfferingService::class);
$catalogCourse = $sis->section();
$catalogRows = [
    [
        "id" => \Domain\Shared\ValueObject\EntityId::generate()->value,
        "course_id" => $catalogCourse->courseId->value,
        "code" => "FICTIONAL.26FA.A",
        "capacity" => 20,
        "delivery_mode" => "online",
        "faculty_user_id" => null,
        "fee_minor" => 0,
        "currency" => "USD",
        "web_registration" => true,
    ],
];
$catalogDraft = ["term_id" => $sis->term->value, "sections" => $catalogRows];
$catalogReviewed = $teachingPost("/sis/catalog/offerings/review/", $catalogDraft);
$catalogReview = json_decode((string) $catalogReviewed->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($catalogReviewed->getStatusCode() !== 200 || !isset($catalogReview["revision"])) {
    throw new RuntimeException("The offering plan did not resolve through the provider.");
}
$catalogSaved = $teachingPost(
    "/sis/catalog/offerings/save/",
    $catalogDraft + [
        "revision" => $catalogReview["revision"],
        "operation_id" => $catalogReview["operation_id"],
    ],
);
if (
    $sis->registration->section(new \Domain\Shared\ValueObject\EntityId($catalogRows[0]["id"]))
        ->deliveryMode !== \Domain\Registration\Enum\DeliveryMode::Online
) {
    throw new RuntimeException("The offering controller lost its online delivery mode.");
}
$catalogOperationPath = "/sis/catalog/offerings/" . $catalogReview["operation_id"];
$catalogPublications = $app->make(\Domain\Catalog\Service\CoursePublicationService::class);
$catalogDefinitionReview = $catalogPublications->review(
    $catalogCourse->courseId,
    "Fictional catalog approval",
);
$catalogDefinition = $catalogPublications->publish(
    $catalogCourse->courseId,
    $catalogDefinitionReview["review_token"],
);
$catalogPublicationSetup = $teachingPost($catalogOperationPath . "/publication-setup/", []);
if (
    $catalogPublicationSetup->getStatusCode() !== 200 ||
    !str_contains($catalogPublicationSetup->getHeaderLine("Cache-Control"), "no-store")
) {
    throw new RuntimeException("Offering publication setup did not resolve privately.");
}
$catalogChoice = ["section_id" => $catalogRows[0]["id"], "version_id" => $catalogDefinition["operation_id"]];
if (
    $teachingPost($catalogOperationPath . "/publication-review/", [
        "course_versions" => [],
        "reason" => "Fictional missing choice",
    ])->getStatusCode() !== 422 ||
    $teachingPost($catalogOperationPath . "/publication-review/", [
        "course_versions" => [$catalogChoice, $catalogChoice],
        "reason" => "Fictional duplicate choice",
    ])->getStatusCode() !== 422
) {
    throw new RuntimeException("Offering publication accepted missing or duplicate choices.");
}
$catalogNoCsrf = new \Qubus\Http\ServerRequest(
    [],
    [],
    "https://campus.example.invalid" . $catalogOperationPath . "/publication-review/",
    "POST",
)->withParsedBody(["course_versions" => [$catalogChoice], "reason" => "Fictional offering approval"]);
if ($app->router->match($catalogNoCsrf)->getStatusCode() !== 403) {
    throw new RuntimeException("Offering publication bypassed CSRF.");
}
$catalogDates = [
    "section_id" => $catalogRows[0]["id"],
    "instruction_starts_on" => "2026-09-01",
    "instruction_ends_on" => "2026-11-30",
];
$catalogBadDates = [
    [$catalogDates, $catalogDates],
    [
        $catalogDates,
        [
            "section_id" => \Domain\Shared\ValueObject\EntityId::generate()->value,
            "instruction_starts_on" => "2026-09-01",
            "instruction_ends_on" => "2026-11-30",
        ],
    ],
];
foreach ($catalogBadDates as $badDates) {
    if (
        $teachingPost($catalogOperationPath . "/publication-review/", [
            "course_versions" => [$catalogChoice],
            "section_dates" => $badDates,
            "reason" => "Fictional invalid dates",
        ])->getStatusCode() !== 422
    ) {
        throw new RuntimeException("Offering publication accepted duplicate or unrelated section dates.");
    }
}
$catalogPublication = $teachingPost($catalogOperationPath . "/publication-review/", [
    "section_dates" => [$catalogDates],
    "course_versions" => [
        ["section_id" => $catalogRows[0]["id"], "version_id" => $catalogDefinition["operation_id"]],
    ],
    "reason" => "Fictional offering approval",
]);
$catalogPublishReview = json_decode(
    (string) $catalogPublication->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR,
);
if (
    $catalogSaved->getStatusCode() !== 201 ||
    $catalogPublication->getStatusCode() !== 200 ||
    $teachingPost($catalogOperationPath . "/publish/", [
        "review_token" => $catalogPublishReview["review_token"],
    ])->getStatusCode() !== 200 ||
    $teachingPost("/sis/catalog/offerings/", [])->getStatusCode() !== 200
) {
    throw new RuntimeException("Catalog draft creation, publication or saved plan listing failed.");
}
$catalogPublishedResponse = $teachingPost($catalogOperationPath . "/publish/", [
    "review_token" => $catalogPublishReview["review_token"],
]);
if (
    $catalogPublishedResponse->getStatusCode() !== 200 ||
    !str_contains($catalogPublishedResponse->getHeaderLine("Cache-Control"), "no-store") ||
    $sis->sql->one("sis_section_course_versions", ["id" => $catalogRows[0]["id"]])["course_version_id"] !==
        $catalogDefinition["operation_id"]
) {
    throw new RuntimeException("Offering publication did not retain a private, repeatable version binding.");
}
$catalogRetainedOffering = new \Infrastructure\Persistence\Repository\SqlSectionVersionRepository(
    $sis->sql,
)->selected(new \Domain\Shared\ValueObject\EntityId($catalogRows[0]["id"]));
$catalogPublishedReceipt = json_decode(
    (string) $catalogPublishedResponse->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR,
);
if (
    $catalogRetainedOffering === null ||
    $catalogRetainedOffering->definition->data["instruction_starts_on"] !== "2026-09-01" ||
    $catalogRetainedOffering->definition->data["instruction_ends_on"] !== "2026-11-30" ||
    $catalogPublishedReceipt["review"]["sections"][0]["section_version_id"] !==
        $catalogRetainedOffering->publication->value
) {
    throw new RuntimeException(
        "Offering activation did not retain the reviewed instructional period and reference.",
    );
}
$cloneReviewGet = $get->withUri(
    new \Laminas\Diactoros\Uri(
        "https://campus.example.invalid/sis/courses/" . $catalogCourse->courseId->value . "/clone/review/",
    ),
);
$cloneReviewed = $app->router->match($cloneReviewGet);
$cloneReview = json_decode((string) $cloneReviewed->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $cloneReviewed->getStatusCode() !== 200 ||
    $teachingPost("/sis/courses/" . $catalogCourse->courseId->value . "/clone/commit/", [
        "operation_id" => $cloneReview["operation_id"],
        "revision" => $cloneReview["revision"],
        "code" => "FICTIONAL.102",
        "title" => "Fictional clone",
        "credits_milli" => 3000,
        "prerequisites" => [],
    ])->getStatusCode() !== 201
) {
    throw new RuntimeException("Course cloning failed through the real provider.");
}

// Academic hand-offs share progress while finance decisions and notes stay in the finance boundary.
$handoffPath = $casePath . "/hiatuses/" . $caseView["id"] . "/finance-review/";
$handoffResponse = $teachingPost($handoffPath, []);
$handoff = json_decode((string) $handoffResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($handoffResponse->getStatusCode() !== 201 || !isset($handoff["id"])) {
    throw new RuntimeException("The registrar-to-finance hand-off did not resolve through the provider.");
}
$financeChangePath = "/sis/finance-reviews/" . $handoff["id"];
$financeChange = [
    "operation_id" => \Domain\Shared\ValueObject\EntityId::generate()->value,
    "version" => 0,
    "action" => "claim",
    "note" => "Fictional private finance review",
];
if (
    $teachingPost($financeChangePath . "/change/", $financeChange)->getStatusCode() !== 200 ||
    $teachingPost("/sis/finance-reviews/", [])->getStatusCode() !== 200 ||
    $teachingPost($financeChangePath . "/history/", [])->getStatusCode() !== 200
) {
    throw new RuntimeException("The finance queue or private decision history failed.");
}
$sis->access->staff = false;
$sis->access->grants = ["sis:registration:manage"];
$handoffProgress = $app->router->match(
    $get->withUri(new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $handoffPath)),
);
if (
    $handoffProgress->getStatusCode() !== 200 ||
    str_contains((string) $handoffProgress->getBody(), "private finance") ||
    $teachingPost($financeChangePath . "/history/", [])->getStatusCode() !== 403
) {
    throw new RuntimeException("Registrar visibility exposed private finance decisions.");
}
$sis->access->staff = true;
$sis->access->grants = [];

// Official documents require preparation, protected downloads and separately recorded delivery evidence.
$officialRequest = \Domain\Shared\ValueObject\EntityId::generate();
$officialStudent = $sis->student();
$originalActor = $sis->access->actor;
$sis->access->actor = $sis->admissions->person($officialStudent->personId)->ownerUserId;
$campus->service->requestTranscript($officialRequest, $officialStudent->id, "pickup", "");
$sis->access->actor = $originalActor;
$officialPath = "/sis/transcript-requests/" . $officialRequest->value;
$officialReviewResponse = $teachingPost($officialPath . "/review/", []);
$officialReview = json_decode((string) $officialReviewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($officialReviewResponse->getStatusCode() !== 200 || !isset($officialReview["revision"])) {
    throw new RuntimeException(
        "Official transcript preparation could not resolve through the real provider.",
    );
}
$officialPrepare = [
    "operation_id" => $officialReview["operation_id"],
    "revision" => $officialReview["revision"],
    "review_token" => $officialReview["review_token"],
    "release_reviewed" => true,
];
$officialPrepared = $teachingPost($officialPath . "/prepare/", $officialPrepare);
$officialDocumentPath = $officialPath . "/documents/" . $officialReview["operation_id"];
$officialPdf = $teachingPost($officialDocumentPath . "/pdf/", []);
$officialHtml = $app->router->match(
    $get->withUri(
        new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $officialDocumentPath . "/view/"),
    ),
);
if (
    $officialPrepared->getStatusCode() !== 201 ||
    $officialPdf->getStatusCode() !== 200 ||
    !str_starts_with((string) $officialPdf->getBody(), "%PDF-") ||
    !str_contains($officialPdf->getHeaderLine("Cache-Control"), "no-store") ||
    $officialHtml->getStatusCode() !== 200 ||
    !str_contains((string) $officialHtml->getBody(), "Fictional University")
) {
    throw new RuntimeException("Protected transcript PDF or accessible document view failed.");
}
$officialDelivery = [
    "operation_id" => \Domain\Shared\ValueObject\EntityId::generate()->value,
    "version" => 1,
    "delivered_at" => $sis->clock
        ->now()
        ->modify("-1 minute")
        ->format(DATE_ATOM),
    "evidence" => "Fictional collection evidence",
];
$officialDeliveryReviewResponse = $teachingPost($officialDocumentPath . "/delivery-review/", $officialDelivery);
$officialDeliveryReview = json_decode((string) $officialDeliveryReviewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
$officialDelivery["operation_id"] = $officialDeliveryReview["operation_id"];
$officialDelivery["review_token"] = $officialDeliveryReview["review_token"];
if (
    $teachingPost($officialDocumentPath . "/deliver/", $officialDelivery)->getStatusCode() !== 200 ||
    $teachingPost($officialDocumentPath . "/deliver/", $officialDelivery)->getStatusCode() !== 200
) {
    throw new RuntimeException("Official transcript fulfillment or delivery retry failed.");
}
$sis->access->staff = false;
$sis->access->grants = ["sis:transcript:manage"];
if ($teachingPost($officialDocumentPath . "/pdf/", [])->getStatusCode() !== 403) {
    throw new RuntimeException("Official transcript documents bypassed academic read permission.");
}
$sis->access->staff = true;
$sis->access->grants = [];

// Catalog-year defaults and explicit corrections resolve through the provider and protected typed envelope.
$calendarTypeId = \Domain\Shared\ValueObject\EntityId::generate()->value;
$typeSetup = [
    "version" => -1,
    "code" => "LEGACY",
    "name_pattern" => "Fall {{START_YEAR}}",
    "code_pattern" => "{{START_YEAR}}FA",
    "kind" => "non_standard",
    "active" => true,
    "starts_on_year" => "START_YEAR",
    "starts_on_month_day" => "08-01",
    "ends_on_year" => "START_YEAR",
    "ends_on_month_day" => "12-20",
    "add_drop_ends_on_year" => "START_YEAR",
    "add_drop_ends_on_month_day" => "08-15",
];
$templateExample = $teachingPost(
    "/sis/term-types/" . $calendarTypeId . "/preview/",
    $typeSetup + ["start_year" => 2028],
);
$templateExampleData = json_decode((string) $templateExample->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $templateExample->getStatusCode() !== 200 ||
    $templateExampleData["code"] !== "2028FA" ||
    $templateExampleData["starts_on"] !== "2028-08-01" ||
    $sis->sql->rows("sis_term_types") !== []
) {
    throw new RuntimeException(
        "Protected term template preview changed configuration or used different generation rules.",
    );
}
if ($teachingPost("/sis/term-types/" . $calendarTypeId . "/save/", $typeSetup)->getStatusCode() !== 200) {
    throw new RuntimeException("Term type setup failed.");
}
$yearPreview = $teachingPost("/sis/academic-years/review/", ["start_year" => 2026]);
$yearPlan = json_decode((string) $yearPreview->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($yearPreview->getStatusCode() !== 200) {
    throw new RuntimeException("Academic year preview failed.");
}
$yearSaved = $teachingPost("/sis/academic-years/create/", [
    "id" => $yearPlan["id"],
    "operation_id" => $yearPlan["operation_id"],
    "start_year" => 2026,
    "terms" => array_map(
        static fn(array $t): array => ["term_type_id" => $t["term_type_id"], "id" => $t["id"]],
        $yearPlan["terms"],
    ),
    "revision" => $yearPlan["revision"],
]);
if ($yearSaved->getStatusCode() !== 201) {
    throw new RuntimeException("Academic year creation failed.");
}
// Empty searches browse the available academic years without weakening required text fields.
$degreeYearChoices = $teachingPost("/sis/academic-years/", ["search" => ""]);
$degreeYearRows = json_decode((string) $degreeYearChoices->getBody(), true, flags: JSON_THROW_ON_ERROR);
$degreeYearSearch = $teachingPost("/sis/academic-years/", ["search" => "2026"]);
$degreeYearSearchRows = json_decode((string) $degreeYearSearch->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $degreeYearChoices->getStatusCode() !== 200 ||
    $degreeYearSearch->getStatusCode() !== 200 ||
    !in_array($yearPlan["id"], array_column($degreeYearRows["items"], "id"), true) ||
    ($degreeYearSearchRows["items"][0]["id"] ?? null) !== $yearPlan["id"]
) {
    throw new RuntimeException(
        "Degree-builder academic-year choices did not resolve through the actual router.",
    );
}
// Requirement authoring uses the actual provider, shared journal and existing academic year.
$requirementProgramPath = "/sis/programs/" . $sis->program->value . "/degree-audits/";
$requirementOpenedResponse = $teachingPost($requirementProgramPath . "open/", [
    "academic_year_id" => $yearPlan["id"],
]);
$requirementOpened = json_decode(
    (string) $requirementOpenedResponse->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR,
);
if (
    $requirementOpenedResponse->getStatusCode() !== 200 ||
    !isset($requirementOpened["id"]) ||
    !str_contains($requirementOpenedResponse->getHeaderLine("Cache-Control"), "no-store")
) {
    throw new RuntimeException("Degree requirement builder did not resolve privately.");
}
$requirementPath = "/sis/degree-audits/" . $requirementOpened["id"] . "/";
$app->configContainer->setConfigKey('assistance', ['enabled' => false]);
$degreeAssistancePath = $requirementPath . 'assistance/';
$degreeAssistanceResponse = $app->router->match($get->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $degreeAssistancePath)));
$degreeAssistance = json_decode((string) $degreeAssistanceResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($degreeAssistanceResponse->getStatusCode() !== 200 || $degreeAssistance['enabled'] !== false ||
    !str_contains($degreeAssistanceResponse->getHeaderLine('Cache-Control'), 'no-store') ||
    $teachingPost($degreeAssistancePath, ['consent' => false, 'revision' => $degreeAssistance['revision']])->getStatusCode() !== 422 ||
    $teachingPost($degreeAssistancePath, ['consent' => true, 'revision' => $degreeAssistance['revision']])->getStatusCode() !== 503) {
    throw new RuntimeException('Degree assistance lost private routes, provider binding or CSRF protection.');
}
$sis->access->staff = false;
$sis->access->grants = ['sis:catalog:manage', 'sis:ai:section:readiness'];
if ($teachingPost($degreeAssistancePath, ['consent' => true, 'revision' => $degreeAssistance['revision']])->getStatusCode() !== 403) {
    throw new RuntimeException('Section assistance granted degree assistance.');
}
$sis->access->staff = true;
$sis->access->grants = [];
$requirementDefinition = $requirementOpened["definition"];
$requirementDefinition["min_credits_milli"] = 3000;
$requirementDefinition["policies"] = [
    "group_reuse" => "one_group",
    "repeat_credit" => "highest_earned",
    "repeat_gpa" => "all_eligible",
    "transfer_overall_gpa" => "exclude",
    "waiver" => "waive_required_course_everywhere",
];
$groupId = \Domain\Shared\ValueObject\EntityId::generate()->value;
$groupDefinition = [
    "name" => "Fictional shared core",
    "min_credits_milli" => 3000,
    "min_gpa_milli" => null,
    "courses" => [
        ["course_id" => $catalogCourse->courseId->value, "version_id" => $catalogDefinition["operation_id"]],
    ],
    "rules" => [
        [
            "id" => \Domain\Shared\ValueObject\EntityId::generate()->value,
            "mode" => "all",
            "minimum_courses" => 1,
            "course_ids" => [$catalogCourse->courseId->value],
        ],
    ],
];
$groupNoCsrf = new \Qubus\Http\ServerRequest(
    [],
    [],
    "https://campus.example.invalid/sis/course-groups/create/",
    "POST",
);
if (
    $app->router
        ->match($groupNoCsrf->withParsedBody(["id" => $groupId, "definition" => $groupDefinition]))
        ->getStatusCode() !== 403
) {
    throw new RuntimeException("Independent group creation bypassed CSRF.");
}
$groupCreated = $teachingPost("/sis/course-groups/create/", [
    "id" => $groupId,
    "definition" => $groupDefinition,
]);
$groupReviewResponse = $teachingPost("/sis/course-groups/" . $groupId . "/review/", [
    "reason" => "Fictional shared group approval",
]);
$groupReview = json_decode((string) $groupReviewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $groupCreated->getStatusCode() !== 201 ||
    $groupReviewResponse->getStatusCode() !== 200 ||
    !isset($groupReview["review_token"])
) {
    throw new RuntimeException("Independent course group provider failed.");
}
$groupPublishedResponse = $teachingPost("/sis/course-groups/" . $groupId . "/publish/", [
    "review_token" => $groupReview["review_token"],
]);
$groupPublished = json_decode((string) $groupPublishedResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $groupPublishedResponse->getStatusCode() !== 200 ||
    $teachingPost("/sis/course-groups/page/", ["published_only" => true, "search" => ""])->getStatusCode() !== 200 ||
    !str_contains($groupPublishedResponse->getHeaderLine("Cache-Control"), "no-store")
) {
    throw new RuntimeException("Course group publication did not use the protected provider.");
}
$gradeScaleDefinition = [
    "grades" => [
        [
            "code" => "A+",
            "min_score_milli" => 97000,
            "max_score_milli" => 100000,
            "points_milli" => 4000,
            "passes" => true,
            "counts_gpa" => true,
        ],
    ],
];
$gradeScaleNoCsrf = new \Qubus\Http\ServerRequest(
    [],
    [],
    "https://campus.example.invalid/sis/grading-scales/global/review/",
    "POST",
);
if (
    $app->router
        ->match(
            $gradeScaleNoCsrf->withParsedBody([
                "definition" => $gradeScaleDefinition,
                "reason" => "Fictional no CSRF",
            ]),
        )
        ->getStatusCode() !== 403
) {
    throw new RuntimeException("Global grading setup bypassed CSRF.");
}
$overlappingScale = ["grades" => [
    ["code" => "D", "min_score_milli" => 65000, "max_score_milli" => 66000,
        "points_milli" => 1000, "passes" => true, "counts_gpa" => true],
    ["code" => "F", "min_score_milli" => 0, "max_score_milli" => 65000,
        "points_milli" => 0, "passes" => false, "counts_gpa" => true],
]];
$readScaleRevision = static function (string $path) use ($app, $get): string {
    $uri = new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $path);
    $response = $app->router->match($get->withUri($uri));
    return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR)["revision"];
};
$scaleRevision = $readScaleRevision("/sis/grading-scales/global/");
$scaleEventsBefore = $sis->sql->rows("sis_history_events");
$overlapResponse = $teachingPost("/sis/grading-scales/global/review/", [
    "revision" => $scaleRevision,
    "definition" => $overlappingScale, "reason" => "Fictional boundary check",
]);
$overlapBody = json_decode((string) $overlapResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
$missingReasonResponse = $teachingPost("/sis/grading-scales/global/review/", [
    "revision" => $scaleRevision,
    "definition" => $gradeScaleDefinition,
]);
$missingReasonBody = json_decode((string) $missingReasonResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $overlapResponse->getStatusCode() !== 422 ||
    ($overlapBody["errors"][0]["field"] ?? null) !== "definition.grades.1.max_score_milli" ||
    !str_contains($overlapBody["errors"][0]["message"] ?? "", "F and D both include 65%") ||
    !str_contains($overlapResponse->getHeaderLine("Cache-Control"), "no-store") ||
    $missingReasonResponse->getStatusCode() !== 422 ||
    ($missingReasonBody["errors"][0]["field"] ?? null) !== "reason" ||
    $sis->sql->rows("sis_history_events") !== $scaleEventsBefore
) {
    throw new RuntimeException("Global grading validation hid field errors or wrote rejected policy history.");
}
$gradeScaleReviewResponse = $teachingPost("/sis/grading-scales/global/review/", [
    "revision" => $scaleRevision,
    "definition" => $gradeScaleDefinition,
    "reason" => "Fictional global grading setup",
]);
$gradeScaleReview = json_decode(
    (string) $gradeScaleReviewResponse->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR,
);
if (
    $gradeScaleReviewResponse->getStatusCode() !== 200 ||
    !isset($gradeScaleReview["review_token"]) ||
    $teachingPost("/sis/grading-scales/global/commit/", [
        "review_token" => $gradeScaleReview["review_token"],
    ])->getStatusCode() !== 200
) {
    throw new RuntimeException("Global grade scale did not resolve through the provider.");
}
$gradeScaleDefinition["grades"][0]["points_milli"] = 5000;
$programGradePath = "/sis/programs/" . $sis->program->value . "/grading-scale/";
$programGradeReview = json_decode(
    (string) $teachingPost($programGradePath . "review/", [
        "revision" => $readScaleRevision($programGradePath),
        "definition" => $gradeScaleDefinition,
        "reason" => "Fictional program grading setup",
    ])->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR,
);
if (
    !isset($programGradeReview["review_token"]) ||
    $teachingPost($programGradePath . "commit/", [
        "review_token" => $programGradeReview["review_token"],
    ])->getStatusCode() !== 200
) {
    throw new RuntimeException("Program grade override did not resolve through the provider.");
}
$gradingStudent = $sis->student();
$gradingSection = $sis->section(20, 0, $sis->access->actor);
$gradingEnrollment = $sis->service->register($gradingStudent->id, $gradingSection->id);
$gradeChoicesPath =
"/sis/sections/" .
$gradingSection->id->value .
"/students/" .
$gradingStudent->id->value .
"/grade-choices/";
$gradeChoicesNoCsrf = new \Qubus\Http\ServerRequest(
    [],
    [],
    "https://campus.example.invalid" . $gradeChoicesPath,
    "POST",
);
if ($app->router->match($gradeChoicesNoCsrf)->getStatusCode() !== 403) {
    throw new RuntimeException("Student-scoped grade selection bypassed CSRF.");
}
if (
    $teachingPost($gradeChoicesPath, [])->getStatusCode() !== 422 ||
    $teachingPost($gradeChoicesPath, ["enrollment_id" => $gradingStudent->id->value])->getStatusCode() !== 409
) {
    throw new RuntimeException("Grade choices ignored a missing or stale enrollment reference.");
}
$gradeChoicesResponse = $teachingPost($gradeChoicesPath, ["enrollment_id" => $gradingEnrollment->id->value]);
$gradeChoices = json_decode((string) $gradeChoicesResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $gradeChoicesResponse->getStatusCode() !== 200 ||
    ($gradeChoices["items"][0]["points_milli"] ?? null) !== 5000 ||
    !str_contains($gradeChoicesResponse->getHeaderLine("Cache-Control"), "no-store")
) {
    throw new RuntimeException("Student grading policy did not resolve privately through the provider.");
}
$finalGradeBase = "/sis/sections/" . $gradingSection->id->value . "/final-grades/";
$initialGradeData = [
    'student_id' => $gradingStudent->id->value,
    'grade_id' => $gradeChoices['items'][0]['id'],
    'version' => 0,
    'initial_only' => true,
];
$initialGradeFacts = EventStoreFixture::historyDigest($sis->sql);
if (
    $teachingPost($finalGradeBase . 'review/', $initialGradeData)->getStatusCode() !== 422 ||
    $teachingPost(
        $finalGradeBase . 'review/',
        $initialGradeData + ['enrollment_id' => \Domain\Shared\ValueObject\EntityId::generate()->value],
    )->getStatusCode() !== 409 ||
    $initialGradeFacts !== EventStoreFixture::historyDigest($sis->sql)
) {
    throw new RuntimeException('A grade review omitted or ignored the displayed registration.');
}
$gradeReviewResponse = $teachingPost($finalGradeBase . "review/", [
    "student_id" => $gradingStudent->id->value,
    'enrollment_id' => $gradingEnrollment->id->value,
    "grade_id" => $gradeChoices["items"][0]["id"],
    "version" => 0,
    'initial_only' => true,
]);
$gradeReview = json_decode((string) $gradeReviewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $gradeReviewResponse->getStatusCode() !== 200 ||
    !isset($gradeReview["review_token"]) ||
    $teachingPost($finalGradeBase . "commit/", [
        "student_id" => $gradingStudent->id->value,
        "review_token" => $gradeReview["review_token"],
    ])->getStatusCode() !== 200
) {
    throw new RuntimeException(
        "A published program grade could not be reviewed and committed through the provider.",
    );
}
$gradeHistory = json_decode(
    (string) $teachingPost(
        "/sis/sections/" .
            $gradingSection->id->value .
            "/students/" .
            $gradingStudent->id->value .
            "/grade-history/",
        ["enrollment_id" => $gradingEnrollment->id->value],
    )->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR,
);
if (
    count($gradeHistory["items"] ?? []) !== 2 ||
    isset($gradeHistory["items"][1]["reason"]) ||
    isset($gradeHistory["items"][1]["actor_id"])
) {
    throw new RuntimeException("Curated academic history exposed protected event context.");
}
$gradedCredit = $sis->sql->one("sis_academic_credits", ["source_id" => $gradingEnrollment->id->value]);
if ((int) $gradedCredit["grade_points_milli"] !== 15000) {
    throw new RuntimeException("Program grading points were replaced by the global scale.");
}
unset($scaleEventsBefore);

// Browser transport and domain authority are both rechecked for consequential grade changes.
$gradeCorrectionData = [
    "student_id" => $gradingStudent->id->value,
    'enrollment_id' => $gradingEnrollment->id->value,
    "grade_id" => $gradeChoices["items"][0]["id"],
    "version" => 1,
    "reason" => "Fictional assessment correction.",
];
if ($teachingPost($finalGradeBase . 'review/', $gradeCorrectionData + ['initial_only' => true])->getStatusCode() !== 409) {
    throw new RuntimeException('The initial-grade worksheet prepared an amendment.');
}
$correctionNoCsrf = new \Qubus\Http\ServerRequest(
    [],
    [],
    "https://campus.example.invalid" . $finalGradeBase . "review/",
    "POST",
);
if ($app->router->match($correctionNoCsrf->withParsedBody($gradeCorrectionData))->getStatusCode() !== 403) {
    throw new RuntimeException("Grade correction bypassed CSRF.");
}
$sis->access->staff = false;
$sis->access->grants = [];
if ($teachingPost($finalGradeBase . "review/", $gradeCorrectionData)->getStatusCode() !== 403) {
    throw new RuntimeException("Assigned faculty amended a grade without independent authority.");
}
$sis->access->grants = ["sis:gradebook:amend", "sis:student:read"];
$correctionResponse = $teachingPost($finalGradeBase . "review/", $gradeCorrectionData);
$correction = json_decode((string) $correctionResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $correctionResponse->getStatusCode() !== 200 ||
    !isset($correction["review_token"]) ||
    !str_contains($correctionResponse->getHeaderLine("Cache-Control"), "no-store")
) {
    throw new RuntimeException("Registrar correction review failed.");
}
$sis->access->grants = [];
if (
    $teachingPost($finalGradeBase . "commit/", [
        "student_id" => $gradingStudent->id->value,
        "review_token" => $correction["review_token"],
    ])->getStatusCode() !== 403
) {
    throw new RuntimeException("Revoked correction authority committed a grade.");
}
$sis->access->grants = ["sis:gradebook:amend", "sis:student:read"];
if (
    $teachingPost($finalGradeBase . "commit/", [
        "student_id" => $gradingStudent->id->value,
        "review_token" => $correction["review_token"],
    ])->getStatusCode() !== 200
) {
    throw new RuntimeException("Authorized registrar correction failed.");
}
$sis->access->staff = true;
$sis->access->grants = [];
$completionBase = "/sis/sections/" . $gradingSection->id->value . "/students/" . $gradingStudent->id->value . "/completion-date/";
$completionData = ["enrollment_id" => $gradingEnrollment->id->value, "version" => 2, "completed_on" => "2026-08-09", "reason" => "Fictional verified completion date."];
$completionNoCsrf = new \Qubus\Http\ServerRequest([], [], "https://campus.example.invalid" . $completionBase . "review/", "POST");
if ($app->router->match($completionNoCsrf->withParsedBody($completionData))->getStatusCode() !== 403) {
    throw new RuntimeException("Completion-date review bypassed CSRF.");
}
$completionReviewResponse = $teachingPost($completionBase . "review/", $completionData);
$completionReview = json_decode((string) $completionReviewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($completionReviewResponse->getStatusCode() !== 200 || !isset($completionReview["review_token"]) ||
    !str_contains($completionReviewResponse->getHeaderLine("Cache-Control"), "no-store")) {
    throw new RuntimeException("Completion-date review failed its real provider/privacy boundary.");
}
$completionCommit = ["review_token" => $completionReview["review_token"]];
if ($teachingPost($completionBase . "commit/", $completionCommit)->getStatusCode() !== 200 ||
    $teachingPost($completionBase . "commit/", $completionCommit)->getStatusCode() !== 200) {
    throw new RuntimeException("Completion-date confirmation or original retry failed.");
}
$sis->access->staff = false;
$sis->access->grants = ["sis:gradebook:manage", "sis:student:read"];
if ($teachingPost($completionBase . "commit/", $completionCommit)->getStatusCode() !== 403) {
    throw new RuntimeException("Ordinary faculty confirmed a registrar completion-date decision.");
}
$sis->access->staff = true;
$sis->access->grants = [];
$chronologyBase =
"/sis/sections/" .
$gradingSection->id->value .
"/students/" .
$gradingStudent->id->value .
"/academic-dates/";
$chronologyData = [
    "enrollment_id" => $gradingEnrollment->id->value,
    "version" => 3,
    "academic_on" => "2026-01-12",
    "completed_on" => "2026-08-10",
    "reason" => "Fictional complete source chronology.",
];
$chronologyRequest = new \Qubus\Http\ServerRequest(
    [],
    [],
    "https://campus.example.invalid" . $chronologyBase . "review/",
    "POST",
);
if ($app->router->match($chronologyRequest->withParsedBody($chronologyData))->getStatusCode() !== 403) {
    throw new RuntimeException("Combined academic dates bypassed CSRF.");
}
$missingChronologyDate = $chronologyData;
unset($missingChronologyDate["academic_on"]);
if ($teachingPost($chronologyBase . "review/", $missingChronologyDate)->getStatusCode() !== 422) {
    throw new RuntimeException("An omitted chronology input was silently treated as an explicit clear.");
}
$chronologyResponse = $teachingPost($chronologyBase . "review/", $chronologyData);
$chronologyReview = json_decode((string) $chronologyResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $chronologyResponse->getStatusCode() !== 200 ||
    !isset($chronologyReview["review_token"]) ||
    !str_contains($chronologyResponse->getHeaderLine("Cache-Control"), "no-store")
) {
    throw new RuntimeException("Combined academic dates failed the provider/privacy boundary.");
}
$chronologyCommit = ["review_token" => $chronologyReview["review_token"]];
$chronologyNoCsrf = $chronologyRequest->withUri(
    new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $chronologyBase . "commit/"),
);
if ($app->router->match($chronologyNoCsrf->withParsedBody($chronologyCommit))->getStatusCode() !== 403) {
    throw new RuntimeException("Combined academic confirmation bypassed CSRF.");
}
$chronologySaved = $teachingPost($chronologyBase . "commit/", $chronologyCommit);
$chronologyRetry = $teachingPost($chronologyBase . "commit/", $chronologyCommit);
if (
    $chronologySaved->getStatusCode() !== 200 ||
    $chronologyRetry->getStatusCode() !== 200 ||
    (string) $chronologySaved->getBody() !== (string) $chronologyRetry->getBody()
) {
    throw new RuntimeException("Combined academic confirmation failed its original-result retry.");
}
$sis->access->staff = false;
$sis->access->grants = ["sis:gradebook:manage", "sis:student:read"];
if (
    $teachingPost($chronologyBase . "commit/", $chronologyCommit)->getStatusCode() !== 403 ||
    $teachingPost($chronologyBase . "review/", $chronologyData)->getStatusCode() !== 403
) {
    throw new RuntimeException("Ordinary faculty gained registrar chronology access.");
}
$sis->access->staff = true;
$sis->access->grants = [];
$removedGradeApi = $teachingPost("/sis/grade-definitions/", [
    "code" => "UNSAFE",
    "points_milli" => 4000,
    "passes" => true,
    "counts_gpa" => true,
]);
if (
    in_array($removedGradeApi->getStatusCode(), [200, 201], true) ||
    $sis->sql->rows("sis_grades", ["code" => "UNSAFE"]) !== []
) {
    throw new RuntimeException("The earlier independent grade write API is still active.");
}
$modernGroupId = \Domain\Shared\ValueObject\EntityId::generate()->value;
$groupView = json_decode(
    (string) $app->router
        ->match(
            $get->withUri(
                new \Laminas\Diactoros\Uri(
                    "https://campus.example.invalid/sis/course-groups/" . $groupId . "/",
                ),
            ),
        )
        ->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR,
);
$modernDefinition = $groupDefinition;
unset($modernDefinition["min_gpa_milli"]);
$modernDefinition["requirement_type"] = "courses";
$modernDefinition["min_credits_milli"] = 0;
$modernDefinition["min_courses"] = 1;
$modernDefinition["min_course_grade_points_milli"] = null;
$modernDefinition["grade_scale_program_id"] = null;
$modernDefinition["max_course_grade_points_milli"] = $groupView["grade_point_scale"]["maximum_milli"];
$modernCreated = $teachingPost("/sis/course-groups/create/", [
    "id" => $modernGroupId,
    "definition" => $modernDefinition,
]);
$modernReview = json_decode(
    (string) $teachingPost("/sis/course-groups/" . $modernGroupId . "/review/", [
        "reason" => "Fictional course-count group",
    ])->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR,
);
if (
    $modernCreated->getStatusCode() !== 201 ||
    !isset($modernReview["review_token"]) ||
    $teachingPost("/sis/course-groups/" . $modernGroupId . "/publish/", [
        "review_token" => $modernReview["review_token"],
    ])->getStatusCode() !== 200
) {
    throw new RuntimeException(
        "Course-count group and automatic grading scale did not resolve through the provider.",
    );
}
$inlineAttempt = $requirementDefinition;
$inlineAttempt["courses"] = $groupDefinition["courses"];
$inlineAttempt["groups"] = [
    ["id" => \Domain\Shared\ValueObject\EntityId::generate()->value] +
    array_diff_key($groupDefinition, ["courses" => true]),
];
if (
    $teachingPost($requirementPath . "save/", [
        "revision" => 0,
        "definition" => $inlineAttempt,
    ])->getStatusCode() !== 422
) {
    throw new RuntimeException("The degree API accepted new embedded group authoring.");
}
$requirementDefinition["groups"] = [
    ["group_id" => $groupId, "version_id" => $groupPublished["operation_id"]],
];
$requirementNoCsrf = new \Qubus\Http\ServerRequest(
    [],
    [],
    "https://campus.example.invalid" . $requirementPath . "save/",
    "POST",
);
if (
    $app->router
        ->match($requirementNoCsrf->withParsedBody(["revision" => 0, "definition" => $requirementDefinition]))
        ->getStatusCode() !== 403
) {
    throw new RuntimeException("Degree requirement editing bypassed CSRF.");
}
if (
    $teachingPost($requirementPath . "save/", [
        "revision" => 0,
        "definition" => $requirementDefinition,
    ])->getStatusCode() !== 200
) {
    throw new RuntimeException("Degree requirement draft could not be saved.");
}
$requirementReviewResponse = $teachingPost($requirementPath . "review/", [
    "reason" => "Fictional degree requirement approval",
]);
$requirementReview = json_decode(
    (string) $requirementReviewResponse->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR,
);
if ($requirementReviewResponse->getStatusCode() !== 200 || !isset($requirementReview["review_token"])) {
    throw new RuntimeException("Degree requirement publication did not resolve.");
}
$requirementPublished = $teachingPost($requirementPath . "publish/", [
    "review_token" => $requirementReview["review_token"],
]);
$requirementRetry = $teachingPost($requirementPath . "publish/", [
    "review_token" => $requirementReview["review_token"],
]);
if (
    $requirementPublished->getStatusCode() !== 200 ||
    (string) $requirementRetry->getBody() !== (string) $requirementPublished->getBody() ||
    $teachingPost($requirementPath . "versions/", [])->getStatusCode() !== 200
) {
    throw new RuntimeException("Degree requirement publication was not repeatable.");
}
$sis->access->staff = false;
$sis->access->grants = ["sis:student:read", "sis:registration:manage"];
if (
    $teachingPost("/sis/course-groups/page/", ["published_only" => false])->getStatusCode() !== 403 ||
    $teachingPost("/sis/course-groups/" . $groupId . "/review/", [
        "reason" => "Forbidden",
    ])->getStatusCode() !== 403 ||
    $teachingPost($requirementProgramPath . "page/", [])->getStatusCode() !== 403 ||
    $teachingPost($requirementPath . "versions/", [])->getStatusCode() !== 403 ||
    $teachingPost($requirementPath . "publish/", [
        "review_token" => $requirementReview["review_token"],
    ])->getStatusCode() !== 403
) {
    throw new RuntimeException("Academic read or registration access exposed degree requirement authoring.");
}
$sis->access->staff = true;
$sis->access->grants = [];

$matriculation = $app->make(\Domain\Admissions\Service\AdmissionsService::class);
$catalogPerson = $sis->legacyPerson($sis->user(), "Fictional", "Cohort");
$applicationIdentity = \Domain\Shared\ValueObject\EntityId::generate();
$directApplicationData = ["application_id" => $applicationIdentity->value, "person_id" => $catalogPerson->id->value,
    "program_id" => $sis->program->value, "entry_term_id" => $sis->term->value];
$directApplicationResponse = $teachingPost("/sis/applications/", $directApplicationData);
$directApplicationResult = json_decode((string) $directApplicationResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($directApplicationResponse->getStatusCode() !== 201 || ($directApplicationResult["id"] ?? null) !== $applicationIdentity->value) {
    throw new RuntimeException("Direct application submission did not resolve through the real providers and CSRF pipeline.");
}
$catalogApplication = $sis->admissions->application($applicationIdentity);
$admissionDecisionPath = "/sis/applications/" . $catalogApplication->id->value . "/decision/";
$admissionEventsBefore = $sis->sql->rows("sis_history_events");
$admissionReviewResponse = $teachingPost($admissionDecisionPath . "review/", [
    "decision" => "accept", "reason" => "Fictional protected acceptance reason",
]);
$admissionReview = json_decode((string) $admissionReviewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $admissionReviewResponse->getStatusCode() !== 200 || !isset($admissionReview["review_token"])
    || $sis->sql->rows("sis_history_events") !== $admissionEventsBefore
) {
    throw new RuntimeException("Admissions decision preview failed or recorded events before confirmation.");
}
$admissionCommitResponse = $teachingPost($admissionDecisionPath . "commit/", ["review_token" => $admissionReview["review_token"]]);
if ($admissionCommitResponse->getStatusCode() !== 200) {
    throw new RuntimeException("Admissions confirmation did not resolve through the real provider and CSRF pipeline.");
}
$admissionHistoryRequest = new \Qubus\Http\ServerRequest([], [], "https://campus.example.invalid" . $admissionDecisionPath . "history/", "GET");
$admissionHistoryResponse = $app->router->match($admissionHistoryRequest);
$admissionHistory = json_decode((string) $admissionHistoryResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $admissionHistoryResponse->getStatusCode() !== 200 || ($admissionHistory["decision"]["status"] ?? null) !== "accepted"
    || !str_contains($admissionHistoryResponse->getHeaderLine("Cache-Control"), "no-store")
    || str_contains((string) $admissionHistoryResponse->getBody(), "Fictional protected acceptance reason")
) {
    throw new RuntimeException("Admissions decision history did not retain its private, curated envelope.");
}
$sis->access->staff = false;
$sis->access->grants = ["sis:student:read", "sis:registration:manage"];
if (
    $app->router->match($admissionHistoryRequest)->getStatusCode() !== 403
    || $teachingPost($admissionDecisionPath . "commit/", ["review_token" => $admissionReview["review_token"]])->getStatusCode() !== 403
) {
    throw new RuntimeException("Student read or registrar permissions exposed admissions decision authority.");
}
$sis->access->staff = true;
$sis->access->grants = [];
$matriculationPath = "/sis/applications/" . $catalogApplication->id->value . "/matriculate/";
$matriculationBefore = $sis->sql->rows("sis_history_events");
$matriculationReview = json_decode((string) $teachingPost($matriculationPath . "review/", [
    "reason" => " Fictional confirmed matriculation ",
])->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (!isset($matriculationReview["review_token"])
    || ($matriculationReview['reason'] ?? null) !== 'Fictional confirmed matriculation'
    || $sis->sql->rows("sis_history_events") !== $matriculationBefore) {
    throw new RuntimeException("Matriculation review failed or wrote history before confirmation.");
}
$matriculationCommit = $teachingPost($matriculationPath . "commit/", ["review_token" => $matriculationReview["review_token"]]);
$matriculationReceipt = json_decode((string) $matriculationCommit->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($matriculationCommit->getStatusCode() !== 201 || !isset($matriculationReceipt["student_id"])) {
    throw new RuntimeException("Reviewed matriculation did not resolve through the real provider and CSRF pipeline.");
}
$catalogStudent = $sis->admissions->student(new \Domain\Shared\ValueObject\EntityId($matriculationReceipt["student_id"]));
$admissionEventsAfterMatriculation = $sis->sql->rows("sis_history_events");
if (
    $teachingPost("/sis/applications/", $directApplicationData)->getStatusCode() !== 201
    || $sis->sql->rows("sis_history_events") !== $admissionEventsAfterMatriculation
) {
    throw new RuntimeException("A direct submission retry changed a later matriculation.");
}
if (
    $teachingPost($admissionDecisionPath . "commit/", ["review_token" => $admissionReview["review_token"]])->getStatusCode() !== 200
    || $sis->sql->rows("sis_history_events") !== $admissionEventsAfterMatriculation
    || $sis->admissions->application($catalogApplication->id)->status->value !== "matriculated"
) {
    throw new RuntimeException("An acceptance retry changed a later matriculation.");
}
$matriculationHistoryRequest = new \Qubus\Http\ServerRequest([], [], "https://campus.example.invalid" . $matriculationPath . "history/", "GET");
$matriculationHistoryResponse = $app->router->match($matriculationHistoryRequest);
$matriculationHistory = json_decode((string) $matriculationHistoryResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $matriculationHistoryResponse->getStatusCode() !== 200 || ($matriculationHistory["history_recorded"] ?? null) !== true
    || !str_contains($matriculationHistoryResponse->getHeaderLine("Cache-Control"), "no-store")
    || str_contains((string) $matriculationHistoryResponse->getBody(), "Fictional confirmed matriculation")
) {
    throw new RuntimeException("Matriculation history did not retain its private, curated envelope.");
}
$matriculationAfter = $sis->sql->rows("sis_history_events");
if (
    $teachingPost($matriculationPath . "commit/", ["review_token" => $matriculationReview["review_token"]])->getStatusCode() !== 201
    || $sis->sql->rows("sis_history_events") !== $matriculationAfter
) {
    throw new RuntimeException("Matriculation confirmation retry changed the recorded history.");
}
$sis->access->staff = false;
$sis->access->grants = ["sis:student:read", "sis:registration:manage"];
if (
    $app->router->match($matriculationHistoryRequest)->getStatusCode() !== 403
    || $teachingPost($matriculationPath . "commit/", ["review_token" => $matriculationReview["review_token"]])->getStatusCode() !== 403
) {
    throw new RuntimeException("Academic read or registrar access exposed admissions matriculation.");
}
$sis->access->staff = true;
$sis->access->grants = [];
$catalogAssignments = json_decode(
    (string) $teachingPost("/sis/students/" . $catalogStudent->id->value . "/programs/", [])->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR,
);
$catalogAssignment = $catalogAssignments["items"][0];
$studentCatalogPath =
"/sis/students/" . $catalogStudent->id->value . "/programs/" . $catalogAssignment["id"] . "/catalog/";
$catalogInfo = $teachingPost($studentCatalogPath, []);
if (
    $catalogAssignment["catalog_year"] !== "2026-2027" ||
    $catalogInfo->getStatusCode() !== 200 ||
    $teachingPost($studentCatalogPath . "history/", [])->getStatusCode() !== 200
) {
    throw new RuntimeException("Automatic matriculation catalog assignment or private history failed.");
}
$cohortChoices = $teachingPost($studentCatalogPath . 'choices/', []);
if ($cohortChoices->getStatusCode() !== 200 ||
    !str_contains($cohortChoices->getHeaderLine('Cache-Control'), 'no-store')) {
    throw new RuntimeException('Cohort choices lost their provider or private-response boundary.');
}
$sameCohort = json_decode((string) $catalogInfo->getBody(), true, flags: JSON_THROW_ON_ERROR);
$cohortReviewData = ['catalog_id' => $sameCohort['current']['catalog_id'],
    'version' => $sameCohort['version'], 'note' => 'Fictional unchanged curriculum.'];
if ($teachingPost($studentCatalogPath . 'review/', $cohortReviewData)->getStatusCode() !== 422 ||
    $teachingPost($studentCatalogPath . 'commit/', $cohortReviewData)->getStatusCode() !== 422) {
    throw new RuntimeException('Cohort decisions accepted unchanged inputs or a missing confirmation proof.');
}
foreach (['choices', 'review', 'commit'] as $cohortAction) {
    $noCsrf = $post->withUri(new \Laminas\Diactoros\Uri(
        'https://campus.example.invalid' . $studentCatalogPath . $cohortAction . '/'))
        ->withBody(new \Laminas\Diactoros\Stream('php://temp', 'w+'));
    $noCsrf->getBody()->write(http_build_query(['_workspace_json' => json_encode($cohortReviewData)]));
    $noCsrf->getBody()->rewind();
    if ($app->router->match($noCsrf)->getStatusCode() !== 403) {
        throw new RuntimeException('Cohort routes bypassed framework CSRF.');
    }
}
$sis->access->staff = false;
$sis->access->grants = ["sis:student:read"];
if ($teachingPost($studentCatalogPath . "history/", [])->getStatusCode() !== 403) {
    throw new RuntimeException("Academic read alone exposed private catalog-change reasons.");
}
foreach (['choices', 'review', 'commit'] as $cohortAction) {
    $deniedCohortData = $cohortReviewData + ['operation_id' => \Domain\Shared\ValueObject\EntityId::generate()->value,
        'review_token' => 'fictional-unaccepted-cohort-proof'];
    if ($teachingPost($studentCatalogPath . $cohortAction . '/', $deniedCohortData)->getStatusCode() !== 403) {
        throw new RuntimeException('Student read authority exposed registrar cohort decisions.');
    }
}
$sis->access->staff = true;
$sis->access->grants = [];

unset($admissionEventsBefore, $matriculationBefore, $admissionEventsAfterMatriculation, $matriculationAfter);

// Student requirement decisions use the actual provider, cohort scope and private envelope.
$studentRequirementPath =
"/sis/students/" .
$catalogStudent->id->value .
"/programs/" .
$catalogAssignment["id"] .
"/degree-requirements/";
$studentChoices = $teachingPost($studentRequirementPath . "choices/", []);
if ($studentChoices->getStatusCode() !== 200) {
    throw new RuntimeException("Student requirement choices did not resolve.");
}
$requirementReceipt = json_decode(
    (string) $requirementPublished->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR,
);
$studentRequirementReviewResponse = $teachingPost($studentRequirementPath . "review/", [
    "template_id" => $requirementOpened["id"],
    "requirements_version_id" => $requirementReceipt["operation_id"],
    "pursuit_started_on" => "2026-08-01",
    "reason" => "Fictional student requirement assignment",
]);
$studentRequirementReview = json_decode(
    (string) $studentRequirementReviewResponse->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR,
);
if (
    $studentRequirementReviewResponse->getStatusCode() !== 200 ||
    !isset($studentRequirementReview["review_token"])
) {
    throw new RuntimeException("Student requirement review failed through the actual provider.");
}
$studentRequirementNoCsrf = new \Qubus\Http\ServerRequest(
    [],
    [],
    "https://campus.example.invalid" . $studentRequirementPath . "assign/",
    "POST",
);
if (
    $app->router
        ->match(
            $studentRequirementNoCsrf->withParsedBody([
                "review_token" => $studentRequirementReview["review_token"],
            ]),
        )
        ->getStatusCode() !== 403
) {
    throw new RuntimeException("Student requirement assignment bypassed CSRF.");
}
$studentRequirementAssigned = $teachingPost($studentRequirementPath . "assign/", [
    "review_token" => $studentRequirementReview["review_token"],
]);
if (
    $studentRequirementAssigned->getStatusCode() !== 200 ||
    (string) $teachingPost($studentRequirementPath . "assign/", [
        "review_token" => $studentRequirementReview["review_token"],
    ])->getBody() !== (string) $studentRequirementAssigned->getBody() ||
    !str_contains($studentRequirementAssigned->getHeaderLine("Cache-Control"), "no-store")
) {
    throw new RuntimeException("Private student requirement assignment was not retry safe.");
}
$sis->access->staff = false;
$sis->access->grants = ["sis:student:read"];
$studentRequirementRead = $app->router->match(
    $get->withUri(new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $studentRequirementPath)),
);
$studentRequirementReadBody = json_decode(
    (string) $studentRequirementRead->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR,
);
if (
    $studentRequirementRead->getStatusCode() !== 200 ||
    !isset($studentRequirementReadBody["requirements"]["group_details"][$groupId]) ||
    !str_contains($studentRequirementRead->getHeaderLine("Cache-Control"), "no-store") ||
    $teachingPost($studentRequirementPath . "choices/", [])->getStatusCode() !== 403 ||
    $teachingPost($studentRequirementPath . "assign/", [
        "review_token" => $studentRequirementReview["review_token"],
    ])->getStatusCode() !== 403
) {
    throw new RuntimeException("Student reads exposed requirement assignment authority.");
}
// Academic-work paging resolves through the real provider, preserving the private CSRF envelope.
$academicWorkResponse = $teachingPost($studentRequirementPath . "academic-work/", []);
$academicWorkBody = json_decode((string) $academicWorkResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
$academicWorkNoCsrf = new \Qubus\Http\ServerRequest(
    [],
    [],
    "https://campus.example.invalid" . $studentRequirementPath . "academic-work/",
    "POST",
);
if (
    $academicWorkResponse->getStatusCode() !== 200 ||
    !is_array($academicWorkBody["items"] ?? null) ||
    !str_contains($academicWorkResponse->getHeaderLine("Cache-Control"), "no-store") ||
    $app->router->match($academicWorkNoCsrf)->getStatusCode() !== 403
) {
    throw new RuntimeException("Private academic-work paging failed provider or CSRF checks.");
}
$academicMatchResponse = $teachingPost($studentRequirementPath . "academic-work/matches/", []);
$academicMatchBody = json_decode((string) $academicMatchResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
$academicMatchNoCsrf = $academicWorkNoCsrf->withUri(new \Laminas\Diactoros\Uri(
    "https://campus.example.invalid" . $studentRequirementPath . "academic-work/matches/",
));
if (
    $academicMatchResponse->getStatusCode() !== 200 ||
    ($academicMatchBody["matches_context"]["requirements_version_id"] ?? null) !== $requirementReceipt["operation_id"] ||
    !str_contains($academicMatchResponse->getHeaderLine("Cache-Control"), "no-store") ||
    $app->router->match($academicMatchNoCsrf)->getStatusCode() !== 403
) {
    throw new RuntimeException("Private course matching failed provider, selection or CSRF checks.");
}
$academicInputResponse = $teachingPost($studentRequirementPath . "academic-work/verify/", []);
$academicInputBody = json_decode((string) $academicInputResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
$academicInputNoCsrf = $academicWorkNoCsrf->withUri(new \Laminas\Diactoros\Uri(
    "https://campus.example.invalid" . $studentRequirementPath . "academic-work/verify/",
));
if (
    $academicInputResponse->getStatusCode() !== 200 ||
    ($academicInputBody["status"] ?? null) !== "verified" ||
    !is_int($academicInputBody["current_record_count"] ?? null) ||
    ($academicInputBody["read_mode"] ?? null) !== "academic_verification" ||
    ($academicInputBody["student_id"] ?? null) !== $catalogStudent->id->value ||
    ($academicInputBody["assignment_id"] ?? null) !== $catalogAssignment["id"] ||
    array_keys($academicInputBody) !== ["student_id", "assignment_id", "read_mode", "status", "current_record_count"] ||
    !str_contains($academicInputResponse->getHeaderLine("Cache-Control"), "no-store") ||
    $app->router->match($academicInputNoCsrf)->getStatusCode() !== 403
) {
    throw new RuntimeException("Private academic input verification failed provider, privacy or CSRF checks.");
}
$academicCalculationResponse = $teachingPost($studentRequirementPath . "academic-work/calculations/", []);
$academicCalculationBody = json_decode((string) $academicCalculationResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
$academicCalculationNoCsrf = $academicWorkNoCsrf->withUri(new \Laminas\Diactoros\Uri(
    "https://campus.example.invalid" . $studentRequirementPath . "academic-work/calculations/",
));
if (
    $academicCalculationResponse->getStatusCode() !== 200 ||
    ($academicCalculationBody["status"] ?? null) !== "review" ||
    ($academicCalculationBody["context"]["requirements_version_id"] ?? null) !== $requirementReceipt["operation_id"] ||
    !is_array($academicCalculationBody["totals"] ?? null) ||
    isset($academicCalculationBody["references"]) ||
    !str_contains($academicCalculationResponse->getHeaderLine("Cache-Control"), "no-store") ||
    $app->router->match($academicCalculationNoCsrf)->getStatusCode() !== 403
) {
    throw new RuntimeException("Private academic calculations failed provider, selection, privacy or CSRF checks.");
}
$groupAllocationResponse = $teachingPost($studentRequirementPath . "academic-work/allocation/", []);
$groupAllocationBody = json_decode((string) $groupAllocationResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
$groupAllocationNoCsrf = $academicWorkNoCsrf->withUri(new \Laminas\Diactoros\Uri(
    "https://campus.example.invalid" . $studentRequirementPath . "academic-work/allocation/",
));
if (
    $groupAllocationResponse->getStatusCode() !== 200 ||
    ($groupAllocationBody["status"] ?? null) !== "review" ||
    ($groupAllocationBody["context"]["requirements_version_id"] ?? null) !== $requirementReceipt["operation_id"] ||
    !is_array($groupAllocationBody["groups"] ?? null) ||
    isset($groupAllocationBody["references"]) ||
    !str_contains($groupAllocationResponse->getHeaderLine("Cache-Control"), "no-store") ||
    $app->router->match($groupAllocationNoCsrf)->getStatusCode() !== 403
) {
    throw new RuntimeException("Private group allocation failed provider, selection, privacy or CSRF checks.");
}
$degreeProgressResponse = $teachingPost($studentRequirementPath . "progress/", []);
$degreeProgressBody = json_decode((string) $degreeProgressResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
$degreeProgressNoCsrf = $academicWorkNoCsrf->withUri(new \Laminas\Diactoros\Uri(
    "https://campus.example.invalid" . $studentRequirementPath . "progress/",
));
if (
    $degreeProgressResponse->getStatusCode() !== 200 ||
    ($degreeProgressBody["status"] ?? null) !== "review" ||
    ($degreeProgressBody["context"]["requirements_version_id"] ?? null) !== $requirementReceipt["operation_id"] ||
    count($degreeProgressBody["minimums"] ?? []) !== 4 ||
    !is_array($degreeProgressBody["allocation"] ?? null) ||
    !is_array($degreeProgressBody["work_summary"] ?? null) ||
    isset($degreeProgressBody["references"]) ||
    isset($degreeProgressBody["graduation_eligible"]) ||
    !str_contains($degreeProgressResponse->getHeaderLine("Cache-Control"), "no-store") ||
    $app->router->match($degreeProgressNoCsrf)->getStatusCode() !== 403
) {
    throw new RuntimeException("Private degree progress failed provider, selection, privacy or CSRF checks.");
}
$sis->access->grants = [];
if (
    $teachingPost($studentRequirementPath . "progress/", [])->getStatusCode() !== 403 ||
    $teachingPost($studentRequirementPath . "academic-work/allocation/", [])->getStatusCode() !== 403 ||
    $teachingPost($studentRequirementPath . "academic-work/calculations/", [])->getStatusCode() !== 403 ||
    $teachingPost($studentRequirementPath . "academic-work/verify/", [])->getStatusCode() !== 403 ||
    $teachingPost($studentRequirementPath . "academic-work/matches/", [])->getStatusCode() !== 403 ||
    $teachingPost($studentRequirementPath . "academic-work/", [])->getStatusCode() !== 403
) {
    throw new RuntimeException("Academic-work paging exposed another student's records.");
}
$sis->access->staff = true;
$sis->access->grants = [];

// Course waivers use the same protected event table and independent office permission.
$adjustmentPath = str_replace("degree-requirements/", "degree-adjustments/", $studentRequirementPath);
$adjustmentReviewResponse = $teachingPost($adjustmentPath . "review/", [
    "definition" => ["kind" => "waiver", "course_id" => $catalogCourse->courseId->value],
    "reason" => "Fictional registrar waiver",
]);
$adjustmentReview = json_decode(
    (string) $adjustmentReviewResponse->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR,
);
if ($adjustmentReviewResponse->getStatusCode() !== 200 || !isset($adjustmentReview["review_token"])) {
    throw new RuntimeException("Student exception controller could not resolve.");
}
$adjustmentNoCsrf = new \Qubus\Http\ServerRequest(
    [],
    [],
    "https://campus.example.invalid" . $adjustmentPath . "commit/",
    "POST",
);
if (
    $app->router
        ->match($adjustmentNoCsrf->withParsedBody(["review_token" => $adjustmentReview["review_token"]]))
        ->getStatusCode() !== 403
) {
    throw new RuntimeException("Student exception bypassed CSRF.");
}
$adjustmentCommit = $teachingPost($adjustmentPath . "commit/", [
    "review_token" => $adjustmentReview["review_token"],
]);
if (
    $adjustmentCommit->getStatusCode() !== 200 ||
    (string) $teachingPost($adjustmentPath . "commit/", [
        "review_token" => $adjustmentReview["review_token"],
    ])->getBody() !== (string) $adjustmentCommit->getBody()
) {
    throw new RuntimeException("Student exception commit was not retry safe.");
}
$sis->access->staff = false;
$sis->access->grants = ["sis:student:read"];
$adjustmentView = $app->router->match(
    $get->withUri(new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $adjustmentPath)),
);
$adjustmentData = json_decode((string) $adjustmentView->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $adjustmentView->getStatusCode() !== 200 ||
    count($adjustmentData["items"] ?? []) !== 1 ||
    !str_contains($adjustmentView->getHeaderLine("Cache-Control"), "no-store") ||
    $teachingPost($adjustmentPath . "commit/", [
        "review_token" => $adjustmentReview["review_token"],
    ])->getStatusCode() !== 403 ||
    $teachingPost($adjustmentPath . "history/", [])->getStatusCode() !== 200
) {
    throw new RuntimeException(
        "Student exception reads leaked approval authority or failed private routing.",
    );
}
$previewResponse = $app->router->match(
    $get->withUri(new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $adjustmentPath . "preview/")),
);
$previewBody = (string) $previewResponse->getBody();
$previewData = json_decode($previewBody, true, flags: JSON_THROW_ON_ERROR);
if (
    $previewResponse->getStatusCode() !== 200 ||
    ($previewData["requirements"]["version_id"] ?? null) !== $adjustmentData["selection"]["requirements_version_id"] ||
    count($previewData["effective_minimums"]["waived_course_ids"] ?? []) !== 1 ||
    !str_contains($previewResponse->getHeaderLine("Cache-Control"), "no-store") ||
    str_contains($previewBody, "Fictional registrar waiver")
) {
    throw new RuntimeException("Adjusted requirements preview failed private, authorized routing.");
}
$sis->access->staff = true;
$sis->access->grants = [];

// Published substitutions are selected without granting catalog-editor authority.
$sis->access->staff = true;
$sis->access->grants = [];
$replacementId = \Domain\Shared\ValueObject\EntityId::generate();
$sis->registration->addCourse(
    new \Domain\Catalog\Course($replacementId, "EXC.201", "Fictional replacement", 4000),
);
$replacementPublisher = $app->make(\Domain\Catalog\Service\CoursePublicationService::class);
$replacementPlan = $replacementPublisher->review($replacementId, "Fictional replacement publication");
$replacementReceipt = $replacementPublisher->publish($replacementId, $replacementPlan["review_token"]);
$waiverRevoke = json_decode(
    (string) $teachingPost($adjustmentPath . "revoke-review/", [
        "adjustment_id" => $adjustmentReview["adjustment"]["adjustment_id"],
        "reason" => "Fictional substitution instead",
    ])->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR,
);
if (
    $teachingPost($adjustmentPath . "commit/", [
        "review_token" => $waiverRevoke["review_token"],
    ])->getStatusCode() !== 200
) {
    throw new RuntimeException("Waiver revocation failed before substitution.");
}
$sis->access->staff = false;
$sis->access->grants = ["sis:student:read", "sis:degree-audit:adjust"];
$replacementChoices = $teachingPost($adjustmentPath . "replacement-courses/", ["search" => "EXC.201"]);
$unfilteredReplacements = $teachingPost($adjustmentPath . "replacement-courses/", ["search" => ""]);
$replacementVersions = $teachingPost(
    $adjustmentPath . "replacement-courses/" . $replacementId->value . "/versions/",
    [],
);
if (
    $replacementChoices->getStatusCode() !== 200 ||
    $unfilteredReplacements->getStatusCode() !== 200 ||
    $replacementVersions->getStatusCode() !== 200
) {
    throw new RuntimeException("Protected replacement selectors failed to resolve.");
}
$substitutionReviewResponse = $teachingPost($adjustmentPath . "review/", [
    "definition" => [
        "kind" => "substitution",
        "course_id" => $catalogCourse->courseId->value,
        "replacement_course_id" => $replacementId->value,
        "replacement_version_id" => $replacementReceipt["operation_id"],
    ],
    "reason" => "Fictional substitution approval",
]);
$substitutionReview = json_decode(
    (string) $substitutionReviewResponse->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR,
);
if (
    $substitutionReviewResponse->getStatusCode() !== 200 ||
    !isset($substitutionReview["review_token"]) ||
    $teachingPost($adjustmentPath . "commit/", [
        "review_token" => $substitutionReview["review_token"],
    ])->getStatusCode() !== 200
) {
    throw new RuntimeException("Published student substitution failed through its provider.");
}
$sis->access->staff = true;
$sis->access->grants = [];

// A registrar can reserve a curriculum course for its retained group through the existing private API.
$placementView = json_decode((string) $app->router->match($get->withUri(new \Laminas\Diactoros\Uri(
        "https://campus.example.invalid" . $adjustmentPath)))->getBody(), true, flags: JSON_THROW_ON_ERROR);
$placementGroup = $placementView["courses"][0]["placement_groups"][0]["id"];
$sis->access->staff = false;
$sis->access->grants = ["sis:degree-audit:adjust", "sis:student:read"];
$placementReviewResponse = $teachingPost($adjustmentPath . "review/", [
    "definition" => ["kind" => "placement", "course_id" => $catalogCourse->courseId->value, "group_id" => $placementGroup],
    "reason" => "Fictional reviewed group placement.",
]);
$placementReview = json_decode((string) $placementReviewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($placementReviewResponse->getStatusCode() !== 200 || !isset($placementReview["review_token"])) {
    throw new RuntimeException("Placement preference review failed the real provider boundary.");
}
$placementCommit = ["review_token" => $placementReview["review_token"]];
$placementSaved = $teachingPost($adjustmentPath . "commit/", $placementCommit);
$placementRetry = $teachingPost($adjustmentPath . "commit/", $placementCommit);
if ($placementSaved->getStatusCode() !== 200 || (string) $placementSaved->getBody() !== (string) $placementRetry->getBody()) {
    throw new RuntimeException("Placement preference confirmation/retry failed.");
}
$sis->access->grants = ["sis:student:read"];
if ($teachingPost($adjustmentPath . "commit/", $placementCommit)->getStatusCode() !== 403) {
    throw new RuntimeException("Student-read authority alone approved a placement preference.");
}
$sis->access->staff = true;
$sis->access->grants = [];

$exportStudioPage = require __DIR__ . '/ReportPageFixture.php';

// Scheduling uses the same provider, private endpoints, source duties, saves and CSV path.
foreach (['meetings', 'rooms'] as $scheduleSource) {
    $scheduleDefinition = [
        'dataset' => $scheduleSource,
        'columns' => [
            ['field' => 'room_name', 'label' => 'Room', 'aggregate' => 'none'],
            ['field' => 'starts_at', 'label' => 'Starts UTC', 'aggregate' => 'none'],
        ],
        'filters' => ['condition' => 'AND', 'rules' => [
            ['id' => 'starts_at', 'operator' => 'greater_or_equal', 'value' => '2026-01-01 00:00:00'],
        ]],
    ];
    $scheduleId = \Domain\Shared\ValueObject\EntityId::generate()->value;
    $schedulePreview = $teachingPost('/sis/report-studio/preview/', [
        'definition' => $scheduleDefinition, 'offset' => 0,
    ]);
    $scheduleSave = $teachingPost('/sis/report-studio/save/', [
        'report_id' => $scheduleId, 'operation_id' => $scheduleId, 'version' => -1,
        'name' => 'Fictional scheduling source', 'definition' => $scheduleDefinition,
    ]);
    $scheduleCsv = $exportStudioPage($scheduleId);
    if ($schedulePreview->getStatusCode() !== 200 || $scheduleSave->getStatusCode() !== 201 ||
        $scheduleCsv->getStatusCode() !== 200 ||
        !str_contains($scheduleCsv->getHeaderLine('Cache-Control'), 'no-store') ||
        !str_contains((string) $scheduleCsv->getBody(), 'Starts UTC')) {
        throw new RuntimeException('The scheduling report did not preserve private provider/CSV behavior.');
    }
    $sis->access->staff = false;
    $sis->access->grants = ['sis:reporting:run', 'sis:reporting:manage', 'sis:catalog:manage'];
    if ($teachingPost('/sis/report-studio/' . $scheduleId . '/run/', ['offset' => 0])->getStatusCode() !== 403) {
        throw new RuntimeException('Academic/reporting authority bypassed scheduling source authority.');
    }
    $sis->access->staff = true;
    $sis->access->grants = [];
}

// Posting and account detail summaries share protected endpoints and independent finance authority.
foreach (['postings', 'accounts'] as $postingSource) {
    $postingDefinition = [
        'dataset' => $postingSource,
        'columns' => [
            ['field' => 'currency', 'label' => 'Currency', 'aggregate' => 'none'],
            ['field' => 'posting_amount', 'label' => 'Posting amount', 'aggregate' => 'sum'],
        ],
        'filters' => ['condition' => 'AND', 'rules' => [
            ['id' => 'posting_reversed', 'operator' => 'equal', 'value' => false],
        ]],
    ];
    $postingId = \Domain\Shared\ValueObject\EntityId::generate()->value;
    $postingPreview = $teachingPost('/sis/report-studio/preview/', ['definition' => $postingDefinition, 'offset' => 0]);
    $postingSave = $teachingPost('/sis/report-studio/save/', [
        'report_id' => $postingId, 'operation_id' => $postingId, 'version' => -1,
        'name' => 'Fictional posting totals', 'definition' => $postingDefinition,
    ]);
    $postingCsv = $exportStudioPage($postingId);
    if (
        $postingPreview->getStatusCode() !== 200 || $postingSave->getStatusCode() !== 201 ||
        $postingCsv->getStatusCode() !== 200 || !str_contains($postingCsv->getHeaderLine('Cache-Control'), 'no-store')
    ) {
        throw new RuntimeException('Financial posting reports failed private provider or CSV checks.');
    }
    $sis->access->staff = false;
    $sis->access->grants = ['sis:reporting:run', 'sis:student:read'];
    if ($teachingPost('/sis/report-studio/' . $postingId . '/run/', ['offset' => 0])->getStatusCode() !== 403) {
        throw new RuntimeException('Student/reporting authority bypassed posting finance permission.');
    }
    $sis->access->staff = true;
    $sis->access->grants = [];
}

// Per-column predicates share the existing private save/run/export routes and authorize hidden sources.
$conditionalDefinition = [
    'dataset' => 'sections',
    'columns' => [[
        'field' => 'section_code', 'label' => 'Sections with active registrations', 'aggregate' => 'count_distinct',
        'conditions' => ['condition' => 'AND', 'rules' => [
            ['id' => 'enrollment_status', 'operator' => 'in', 'value' => ['A', 'N']],
        ]],
    ]],
];
$conditionalId = \Domain\Shared\ValueObject\EntityId::generate()->value;
$conditionalPreview = $teachingPost('/sis/report-studio/preview/', [
    'definition' => $conditionalDefinition, 'offset' => 0,
]);
$conditionalSave = $teachingPost('/sis/report-studio/save/', [
    'report_id' => $conditionalId, 'operation_id' => $conditionalId, 'version' => -1,
    'name' => 'Fictional conditional summary', 'definition' => $conditionalDefinition,
]);
$conditionalCsv = $exportStudioPage($conditionalId);
if (
    $conditionalPreview->getStatusCode() !== 200 || $conditionalSave->getStatusCode() !== 201 ||
    $conditionalCsv->getStatusCode() !== 200 ||
    !str_contains($conditionalCsv->getHeaderLine('Cache-Control'), 'no-store') ||
    json_decode((string) $conditionalPreview->getBody(), true)['conditional_columns'] !==
        ['Sections with active registrations']
) {
    throw new RuntimeException('Conditional summaries failed the real provider/private CSV boundary.');
}
$sis->access->staff = false;
$sis->access->grants = ['sis:reporting:run', 'sis:reporting:manage', 'sis:catalog:manage'];
if ($teachingPost('/sis/report-studio/' . $conditionalId . '/run/', ['offset' => 0])->getStatusCode() !== 403) {
    throw new RuntimeException('A conditional summary bypassed hidden student-source permission.');
}
$sis->access->staff = true;
$sis->access->grants = [];

// Joined Report Studio plans remain typed, private and independently authorized at execution.
$studioDefinition = [
    "dataset" => "programs",
    "columns" => [
        ["field" => "institutional_id", "label" => "Student ID", "aggregate" => "none"],
        ["field" => "full_name", "label" => "Name", "aggregate" => "none"],
        ["field" => "catalog_year", "label" => "Catalog year", "aggregate" => "none"],
    ],
    "filters" => [
        "condition" => "AND",
        "rules" => [["id" => "catalog_year", "operator" => "equal", "value" => "2026-2027"]],
    ],
    "joins" => [],
    "distinct" => false,
];
// Grouped related-record checks remain ordinary private report configuration, with the same source duties.
$studioDefinition['existence'] = [
    'registration' => ['mode' => 'any', 'filters' => null],
    'registration_term' => ['mode' => 'none', 'filters' => null],
];
$studioDefinition['existence_logic'] = ['condition' => 'OR', 'rules' => [
    ['relation' => 'registration'], ['relation' => 'registration_term'],
]];
$studioDefinition['record_selection'] = ['registration' => [
    'date_field' => 'registration_term_starts_on', 'direction' => 'latest', 'ties' => 'one',
]];
$studioPreview = $teachingPost("/sis/report-studio/preview/", [
    "definition" => $studioDefinition,
    "offset" => 0,
]);
$studioReport = \Domain\Shared\ValueObject\EntityId::generate()->value;
$studioSaved = $teachingPost("/sis/report-studio/save/", [
    "report_id" => $studioReport,
    "operation_id" => $studioReport,
    "version" => -1,
    "name" => "Fictional catalog cohorts",
    "definition" => $studioDefinition,
]);
if (
    $studioPreview->getStatusCode() !== 200 ||
    $studioSaved->getStatusCode() !== 201 ||
    $teachingPost("/sis/report-studio/" . $studioReport . "/run/", ["offset" => 0])->getStatusCode() !==
        200 ||
    $teachingPost("/sis/report-studio/" . $studioReport . "/export/", ["offset" => 0])->getStatusCode() !==
        422 ||
    $exportStudioPage($studioReport)->getStatusCode() !== 200
) {
    throw new RuntimeException(
        "The joined report builder did not resolve through its provider and protected envelope.",
    );
}
$sis->access->staff = false;
$sis->access->grants = ["sis:reporting:run"];
if (
    $teachingPost("/sis/report-studio/" . $studioReport . "/run/", ["offset" => 0])->getStatusCode() !== 403
) {
    throw new RuntimeException("Report execution granted its own underlying student-data permission.");
}
$sis->access->staff = true;
$sis->access->grants = [];

// Financial reports use the same protected routes, without replay or financial writes.
$balanceReportDefinition = ['dataset' => 'accounts', 'columns' => [
    ['field' => 'term_code', 'label' => 'Billing term', 'aggregate' => 'none'],
    ['field' => 'currency', 'label' => 'Currency', 'aggregate' => 'none'],
    ['field' => 'charges', 'label' => 'Charges', 'aggregate' => 'sum'],
    ['field' => 'payments', 'label' => 'Payments', 'aggregate' => 'sum'],
    ['field' => 'refunds', 'label' => 'Refunds', 'aggregate' => 'sum'],
    ['field' => 'balance', 'label' => 'Balance', 'aggregate' => 'sum'],
]];
$balanceReportEvents = $sis->sql->rows('sis_history_events');
$balanceReportRequest = $get->withMethod('POST')->withHeader('Accept', 'application/json')->withUri(
    new \Laminas\Diactoros\Uri(
        'https://campus.example.invalid/sis/report-studio/preview/'
    )
)->withParsedBody(['definition' => $balanceReportDefinition, 'offset' => 0]);
if ($app->router->match($balanceReportRequest)->getStatusCode() !== 403) {
    throw new RuntimeException('A financial report bypassed browser CSRF protection.');
}
$balanceReportPreview = $teachingPost('/sis/report-studio/preview/', [
    'definition' => $balanceReportDefinition, 'offset' => 0,
]);
if (
    $balanceReportPreview->getStatusCode() !== 200 || $balanceReportPreview->hasHeader('phpdebugbar-id')
    || !str_contains($balanceReportPreview->getHeaderLine('Cache-Control'), 'no-store')
    || $sis->sql->rows('sis_history_events') !== $balanceReportEvents
) {
    throw new RuntimeException('Financial report preview lost its private, read-only boundary.');
}
$sis->access->staff = false;
$sis->access->grants = ['sis:reporting:manage', 'sis:reporting:run', 'sis:student:read'];
if (
    $teachingPost('/sis/report-studio/preview/', ['definition' => $balanceReportDefinition,
    'offset' => 0])->getStatusCode() !== 403
) {
    throw new RuntimeException('Student access alone disclosed account balances.');
}
$sis->access->staff = true;
$sis->access->grants = [];
unset($balanceReportEvents);

// Staff person and access directories use the same real provider, JSON envelope and CSRF pipeline.
$personRow = $sis->sql->rows("sis_persons")[0];
$profileRequest = $get->withUri(
    new \Laminas\Diactoros\Uri(
        "https://campus.example.invalid/sis/ui/people/" . $personRow["id"] . "/profile/",
    ),
);
$profileResponse = $app->router->match($profileRequest);
$profile = json_decode((string) $profileResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($profileResponse->getStatusCode() !== 200 || !isset($profile["revision"])) {
    throw new RuntimeException("The person profile editor could not resolve through the provider.");
}
$profileWrite = $post
    ->withUri($profileRequest->getUri())
    ->withBody(new \Laminas\Diactoros\Stream("php://temp", "w+"));
$profileWrite->getBody()->write(
    http_build_query([
        "_workspace_json" => json_encode([
            "given_name" => $personRow["given_name"],
            "family_name" => $personRow["family_name"],
            "directory_restricted" => false,
            "reason" => "Fictional reviewed profile correction.",
            "revision" => $profile["revision"],
        ]),
    ]),
);
$profileWrite->getBody()->rewind();
if ($app->router->match($profileWrite)->getStatusCode() !== 403) {
    throw new RuntimeException("A person edit bypassed CSRF.");
}
$profileWrite->getBody()->rewind();
if (
    $app->router->match($profileWrite->withHeader("X-CSRF-Token", "fictionalcsrftoken"))->getStatusCode() !==
        200 ||
    (int) $sis->sql->one("sis_persons", ["id" => $personRow["id"]])["directory_restricted"] !== 0
) {
    throw new RuntimeException("A protected typed profile edit failed.");
}
// A real Person editor failure correlates to one private PHP diagnostic without exposing record identifiers.
$profileHead = $sis->sql->one('sis_history_streams', [
    'stream_type' => 'person_profile', 'aggregate_id' => $personRow['id'],
]);
$sis->sql->update('sis_history_streams', [
    'sealed_anchor' => 'fictional-private-corrupted-anchor',
], ['id' => $profileHead['id']]);
$beforeIncident = EventStoreFixture::historyDigest($sis->sql);
$logPath = tempnam(sys_get_temp_dir(), 'etsis-incident-');
if ($logPath === false) {
    throw new RuntimeException('Could not create the private incident test sink.');
}
$originalLog = ini_set('error_log', $logPath);
try {
    $response = $app->router->match($profileRequest->withHeader('X-ETSIS-Incident', 'fictional-untrusted-reference'));
    $reference = $response->getHeaderLine('X-ETSIS-Incident');
    $body = (string) $response->getBody();
    $logged = (string) file_get_contents($logPath);
    if (
        $response->getStatusCode() !== 500 ||
        !preg_match('/^[0-9a-f]{32}$/D', $reference) ||
        !str_contains($body, $reference) ||
        !str_contains($response->getHeaderLine('Cache-Control'), 'no-store') ||
        $response->hasHeader('phpdebugbar-id') ||
        $beforeIncident !== EventStoreFixture::historyDigest($sis->sql) ||
        !str_contains(
            $logged,
            'etsis.protected_history_failure incident=' . $reference
                . ' failure_kind=journal_integrity chain_check=stream_head',
        )
    ) {
        throw new RuntimeException('The real Person incident did not correlate to a private PHP diagnostic.');
    }
    $privateLogValues = [
        $personRow['id'], $profileHead['id'], 'fictional-private-corrupted-anchor',
        'fictional-untrusted-reference', '/sis/ui/people/',
    ];
    foreach ([...$privateLogValues, 'journal_integrity', 'stream_head'] as $private) {
        if (str_contains($body, $private)) {
            throw new RuntimeException('A protected Person diagnostic leaked details to the browser.');
        }
    }
    foreach ($privateLogValues as $private) {
        if (str_contains($logged, $private)) {
            throw new RuntimeException('An incident log included private or untrusted details.');
        }
    }
} finally {
    if (is_string($originalLog)) {
        ini_set('error_log', $originalLog);
    }
    unlink($logPath);
    $sis->sql->update('sis_history_streams', [
        'sealed_anchor' => $profileHead['sealed_anchor'],
    ], ['id' => $profileHead['id']]);
}
$healthyProfile = $app->router->match($profileRequest);
if ($healthyProfile->getStatusCode() !== 200 || $healthyProfile->hasHeader('X-ETSIS-Incident')) {
    throw new RuntimeException('A healthy Person editor returned an incident.');
}
$directoryRequest = $post
    ->withUri(new \Laminas\Diactoros\Uri("https://campus.example.invalid/sis/access/directory/roles/"))
    ->withHeader("X-CSRF-Token", "fictionalcsrftoken")
    ->withBody(new \Laminas\Diactoros\Stream("php://temp", "w+"));
$directoryRequest
    ->getBody()
    ->write(http_build_query(["_workspace_json" => json_encode(["search" => "", "limit" => 2])]));
$directoryRequest->getBody()->rewind();
$directoryResponse = $app->router->match($directoryRequest);
if (
    $directoryResponse->getStatusCode() !== 200 ||
    !str_contains($directoryResponse->getHeaderLine("Cache-Control"), "no-store") ||
    count(json_decode((string) $directoryResponse->getBody(), true, flags: JSON_THROW_ON_ERROR)["items"]) !==
        2
) {
    throw new RuntimeException("The bounded access directory did not resolve through the provider.");
}

// Exercise Vihzhuo's real block renderer and theme inheritance, using only an in-memory CMS.
$config = $app->configContainer->array("vihzhuo");
$builder = new \Application\Service\CodefyPageBuilder($config);
global $phpb_db;
$phpb_db->query(
    "CREATE TABLE settings (id INTEGER PRIMARY KEY, setting VARCHAR(50), value TEXT, is_array INTEGER)",
);
$phpb_db->query(
    "CREATE TABLE page_translations (id INTEGER PRIMARY KEY, page_id INTEGER, locale VARCHAR(8), route VARCHAR(191))",
);
\Vihzhuo\Core\HttpContext::setRequest($get);
$page = new \Vihzhuo\Page();
$page->setData([
    "id" => "fixture",
    "layout" => "portal",
    "data" => \Application\Service\CampusPageTemplate::data(),
]);
$page->setTranslations([
    "en" => ["meta_title" => "Fictional page", "meta_description" => "", "route" => "/"],
]);
foreach (["campus-harbor", "campus-quad", "campus-horizon"] as $slug) {
    $theme = new \Application\Service\WebsiteTheme($config["theme"], $slug);
    $blocks = $theme->getThemeBlocks();
    $foreachItems = [
        "campus-hero",
        "campus-pathways",
        "campus-courses",
        "campus-news",
        "campus-events",
        "campus-programs",
        "campus-invitation",
    ];
    foreach ($foreachItems as $block) {
        if (!isset($blocks[$block]) || ($blocks[$block]->isPhpBlock() && $blocks[$block]->get("cache") !== false)) {
            throw new RuntimeException("Native campus block registration or privacy failed.");
        }
    }
    $html = new \Vihzhuo\Modules\GrapesJS\PageRenderer($theme, $page)->render();
    if (
        !str_contains($html, "/themes/" . $slug . "/css/theme.css") ||
        !str_contains($html, "Public fixture") ||
        str_contains($html, "Campus-only fixture") ||
        str_contains($html, "[block slug=")
    ) {
        throw new RuntimeException(
            "Vihzhuo did not render its native portal blocks or inherited layout safely.",
        );
    }
    $editor = new \Vihzhuo\Modules\GrapesJS\Block\BlockRenderer($theme, $page, true);
    $html = $editor->renderWithSlug("campus-courses", [
        "settings" => ["attributes" => ["heading" => "<script>fictional</script>"]],
    ]);
    if (
        !str_contains($html, "&lt;script&gt;fictional&lt;/script&gt;") ||
        !str_contains($html, "<phpb-block")
    ) {
        throw new RuntimeException("Editable native block settings were not safely escaped.");
    }
}
// The signature endpoint can resolve before constructing any HTTP kernel or parsing a JSON request body.
$webhook = $app->make(\Application\Http\Controller\PaymentWebhookController::class);
if ($webhook->receive('{"amount_total":12345}', "")->getStatusCode() !== 400) {
    throw new RuntimeException("An unsigned payment notification was accepted.");
}

$phpb_db->query("CREATE TABLE pages (id INTEGER PRIMARY KEY)");
$phpb_db->query("CREATE TABLE uploads (id INTEGER PRIMARY KEY)");
$empty = new \Vihzhuo\Page();
$empty->setData(["id" => "empty-fixture", "layout" => "portal"]);
$empty->setTranslations(["en" => ["meta_title" => "Fictional new portal page", "route" => "/fixture"]]);
$editor = new \Application\Service\PageEditor();
\Codefy\Framework\Http\RequestContext::set($get);
$response = $editor->renderPageBuilder($empty);
if (
    $response->getStatusCode() !== 200 ||
    $empty->getBuilderData() !== \Application\Service\CampusPageTemplate::data() ||
    count($editor->getPageComponents($empty)[0]) !== 7
) {
    throw new RuntimeException("An empty portal page did not offer an editable starter.");
}

// Posted transfer corrections resolve through the real provider, CSRF pipeline and nested student routes.
$sis->access->staff = true;
$postedTransfer = $sis->sql->one("sis_transfer_awards", ["equivalency_id" => $equivalencyId]);
$correctionPath =
"/sis/students/" . $postedTransfer["student_id"] . "/transfer-awards/" . $postedTransfer["id"] . "/";
$correctionRequest = $get->withUri(
    new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $correctionPath),
);
if ($app->router->match($correctionRequest)->getStatusCode() !== 200) {
    throw new RuntimeException("The transfer award controller could not resolve.");
}
$correctionData = [
    "action" => "amend",
    "credits_milli" => 2500,
    "awarded_grade" => "TR",
    "reason" => "Fictional registrar correction",
    "effective_on" => "2026-08-01",
];
$correctionPreview = $teachingPost($correctionPath . "preview/", $correctionData);
$correctionReview = json_decode((string) $correctionPreview->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $correctionPreview->getStatusCode() !== 200 ||
    ($correctionReview["after"]["completed_milli"] ?? null) !== 2500
) {
    throw new RuntimeException("Transfer correction preview failed.");
}
$correctionOperation = $correctionReview["operation_id"];
$correctionPayload = $correctionData + [
    "operation_id" => $correctionOperation,
    "revision" => $correctionReview["revision"],
    "review_token" => $correctionReview["review_token"],
];
$correctionSaved = $teachingPost($correctionPath . "confirm/", $correctionPayload);
$correctionRetry = $teachingPost($correctionPath . "confirm/", $correctionPayload);
if (
    $correctionSaved->getStatusCode() !== 200 ||
    (string) $correctionSaved->getBody() !== (string) $correctionRetry->getBody() ||
    $teachingPost($correctionPath . "history/", [])->getStatusCode() !== 200 ||
    $app->router
        ->match(
            $get->withUri(
                new \Laminas\Diactoros\Uri(
                    "https://campus.example.invalid" .
                        $correctionPath .
                        "changes/" .
                        $correctionOperation .
                        "/",
                ),
            ),
        )
        ->getStatusCode() !== 200
) {
    throw new RuntimeException("Transfer correction confirmation, retry or history failed.");
}
$transferHistoryResponse = $teachingPost($correctionPath . "history/", []);
$transferHistory = json_decode(
    (string) $transferHistoryResponse->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR,
);
if (
    ($transferHistory["items"][0]["history_source"] ?? null) !== "journal" ||
    !str_starts_with($transferHistory["items"][0]["effective_at"] ?? "", "2026-08-01") ||
    !str_contains($transferHistoryResponse->getHeaderLine("Cache-Control"), "no-store")
) {
    throw new RuntimeException("Transfer history did not use its protected effective-dated journal.");
}
$correctionNoCsrf = new \Qubus\Http\ServerRequest(
    [],
    [],
    "https://campus.example.invalid" . $correctionPath . "preview/",
    "POST",
);
if ($app->router->match($correctionNoCsrf->withParsedBody($correctionData))->getStatusCode() !== 403) {
    throw new RuntimeException("Transfer correction bypassed CSRF.");
}
$sis->access->staff = false;
$sis->access->grants = ["sis:transfer:manage"];
if (
    $app->router->match($correctionRequest)->getStatusCode() !== 403 ||
    $teachingPost($correctionPath . "history/", [])->getStatusCode() !== 403
) {
    throw new RuntimeException("Transfer catalog access exposed protected correction history.");
}
$sis->access->staff = true;

// Transfer academic dates share real providers and browser privacy guards.
$periodPath = $correctionPath . "source-period/";
$transferPostingTerm = \Domain\Shared\ValueObject\EntityId::generate();
$sis->sql->insert("sis_terms", [
    "id" => $transferPostingTerm->value, "code" => "TR.POST",
    "starts_on" => "2027-01-04", "ends_on" => "2027-05-20", "add_drop_ends_on" => "2027-01-15",
]);
$periodData = [
    "term_id" => $transferPostingTerm->value,
    "academic_on" => $postedTransfer["completed_on"],
    "completed_on" => new DateTimeImmutable($postedTransfer["completed_on"])->modify("+1 day")->format("Y-m-d"),
    "version" => 1,
    "reason" => "Fictional confirmed sending dates.",
];
$periodNoCsrf = new \Qubus\Http\ServerRequest([], [], "https://campus.example.invalid" . $periodPath . "review/", "POST");
if ($app->router->match($periodNoCsrf->withParsedBody($periodData))->getStatusCode() !== 403) {
    throw new RuntimeException("Transfer period review bypassed CSRF.");
}
$periodReviewResponse = $teachingPost($periodPath . "review/", $periodData);
$periodReview = json_decode((string) $periodReviewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($periodReviewResponse->getStatusCode() !== 200 || !isset($periodReview["review_token"]) ||
    !str_contains($periodReviewResponse->getHeaderLine("Cache-Control"), "no-store")) {
    throw new RuntimeException("Transfer source-period review failed its provider/privacy boundary.");
}
$periodCommit = ["review_token" => $periodReview["review_token"]];
$periodSaved = $teachingPost($periodPath . "commit/", $periodCommit);
$periodRetry = $teachingPost($periodPath . "commit/", $periodCommit);
$periodHistoryResponse = $teachingPost($periodPath . "history/", []);
$periodHistory = json_decode((string) $periodHistoryResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($periodSaved->getStatusCode() !== 200 || (string) $periodSaved->getBody() !== (string) $periodRetry->getBody() ||
    $periodHistoryResponse->getStatusCode() !== 200 || !str_contains($periodHistoryResponse->getHeaderLine("Cache-Control"), "no-store") ||
    str_contains((string) $periodHistoryResponse->getBody(), "Fictional confirmed sending dates") ||
    ($periodHistory["items"][array_key_last($periodHistory["items"])]["action"] ?? null) !== "posting_term_changed" ||
    ($periodHistory["items"][array_key_last($periodHistory["items"])]["completed_on"] ?? null) !== $periodData["completed_on"] ||
    $sis->sql->one("sis_transfer_awards", ["id" => $postedTransfer["id"]])["term_id"] !== $transferPostingTerm->value) {
    throw new RuntimeException("Source period confirmation, retry or curated history failed.");
}
$sis->access->staff = false;
$sis->access->grants = ["sis:transfer:manage"];
if ($teachingPost($periodPath . "history/", [])->getStatusCode() !== 403 ||
    $teachingPost($periodPath . "commit/", $periodCommit)->getStatusCode() !== 403) {
    throw new RuntimeException("Transfer-only authority exposed source history or confirmed a period decision.");
}
$sis->access->staff = true;

// Existing transfer acceptance reviews use real providers, private transport and the same event store.
$acceptedPath = $correctionPath . "accepted-course/";
$nextAccepted = $sis->publishCourse($teachingSection->courseId);
$replacementReceivingCourse = $sis->section(20, 0)->courseId;
$replacementPublication = $sis->publishCourse($replacementReceivingCourse);
$sis->access->staff = false;
$sis->access->grants = ["sis:transfer:manage", "sis:student:read"];
$acceptedChoices = $teachingPost($acceptedPath . "choices/", []);
$acceptedVersion = $sis->sql->one("sis_academic_credits", ["id" => $postedTransfer["credit_id"]])["version"];
$acceptedReviewResponse = $teachingPost($acceptedPath . "review/", [
    "course_version_id" => $nextAccepted->value, "version" => (int) $acceptedVersion,
    "effective_on" => $sis->clock->now()->format("Y-m-d"), "reason" => "Fictional accepted course review.",
]);
$acceptedReview = json_decode((string) $acceptedReviewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($acceptedChoices->getStatusCode() !== 200 || $acceptedReviewResponse->getStatusCode() !== 200 ||
    !isset($acceptedReview["review_token"])) {
    throw new RuntimeException("Transfer acceptance choices/review failed real provider wiring.");
}
$acceptedData = ["review_token" => $acceptedReview["review_token"]];
$acceptedCommit = $teachingPost($acceptedPath . "commit/", $acceptedData);
$acceptedRetry = $teachingPost($acceptedPath . "commit/", $acceptedData);
$acceptedHistoryResponse = $teachingPost($acceptedPath . "history/", []);
$acceptedHistory = json_decode((string) $acceptedHistoryResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($acceptedCommit->getStatusCode() !== 200 || (string) $acceptedCommit->getBody() !== (string) $acceptedRetry->getBody() ||
    $acceptedHistoryResponse->getStatusCode() !== 200 ||
    !in_array("course_accepted", array_column($acceptedHistory["items"] ?? [], "action"), true) ||
    str_contains((string) $acceptedHistoryResponse->getBody(), "Fictional accepted course review")) {
    throw new RuntimeException("Transfer acceptance confirmation/retry or curated history failed.");
}
$courseSearchResponse = $teachingPost($acceptedPath . "search/", ["search" => "CS-"]);
$courseSearch = json_decode((string) $courseSearchResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($courseSearchResponse->getStatusCode() !== 200 || !is_array($courseSearch["items"] ?? null) ||
    !str_contains($courseSearchResponse->getHeaderLine("Cache-Control"), "no-store")) {
    throw new RuntimeException("Registrar receiving-course search lost its provider/privacy boundary.");
}
$searchWithoutCsrf = new \Qubus\Http\ServerRequest([], [], "https://campus.example.invalid" . $acceptedPath . "search/", "POST");
if ($app->router->match($searchWithoutCsrf->withParsedBody(["search" => "CS-"]))->getStatusCode() !== 403) {
    throw new RuntimeException("Receiving-course search bypassed browser CSRF protection.");
}
$replacementVersion = (int) $sis->sql->one("sis_academic_credits", ["id" => $postedTransfer["credit_id"]])["version"];
$replacementChoices = $teachingPost($acceptedPath . "choices/", ["course_id" => $replacementReceivingCourse->value]);
$replacementResponse = $teachingPost($acceptedPath . "review/", [
    "course_id" => $replacementReceivingCourse->value, "course_version_id" => $replacementPublication->value,
    "version" => $replacementVersion, "effective_on" => $sis->clock->now()->format("Y-m-d"),
    "reason" => "Fictional receiving-course replacement.",
]);
$replacementReview = json_decode((string) $replacementResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($replacementChoices->getStatusCode() !== 200 || $replacementResponse->getStatusCode() !== 200 ||
    ($replacementReview["replacement"] ?? null) !== true) {
    throw new RuntimeException("Receiving-course replacement review failed its real provider boundary.");
}
$replacementData = ["review_token" => $replacementReview["review_token"]];
$replacementSaved = $teachingPost($acceptedPath . "commit/", $replacementData);
$replacementRetry = $teachingPost($acceptedPath . "commit/", $replacementData);
$replacementHistory = $teachingPost($acceptedPath . "history/", []);
if ($replacementSaved->getStatusCode() !== 200 || (string) $replacementSaved->getBody() !== (string) $replacementRetry->getBody() ||
    $sis->sql->one("sis_academic_credits", ["id" => $postedTransfer["credit_id"]])["course_id"] !== $replacementReceivingCourse->value ||
    !str_contains((string) $replacementHistory->getBody(), "course_replaced") ||
    str_contains((string) $replacementHistory->getBody(), "Fictional receiving-course replacement")) {
    throw new RuntimeException("Receiving-course replacement/retry or curated history failed.");
}
$sis->access->grants = ["sis:transfer:manage"];
foreach (["search", "choices", "history", "commit"] as $acceptedAction) {
    if ($teachingPost($acceptedPath . $acceptedAction . "/", $acceptedData)->getStatusCode() !== 403) {
        throw new RuntimeException("Transfer-only access exposed protected course-acceptance decisions.");
    }
}
$sis->access->staff = true;

// Registrar enrollment history is private, curated and protected by browser CSRF.
$sis->access->staff = true;
$registrationHistoryPath = "/sis/students/" . $teachingStudent->id->value . "/registration-history/";
$registrationHistoryResponse = $teachingPost($registrationHistoryPath, []);
$registrationHistory = json_decode(
    (string) $registrationHistoryResponse->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR,
);
if (
    $registrationHistoryResponse->getStatusCode() !== 200 ||
    count($registrationHistory["items"] ?? []) !== 1 ||
    ($registrationHistory["items"][0]["items"][0]["section_sequence"] ?? null) !== 1 ||
    !str_contains($registrationHistoryResponse->getHeaderLine("Cache-Control"), "no-store")
) {
    throw new RuntimeException("Registrar enrollment history did not resolve privately.");
}
if (
    str_contains(json_encode($registrationHistory, JSON_THROW_ON_ERROR), '"eligibility"') ||
    str_contains(json_encode($registrationHistory, JSON_THROW_ON_ERROR), '"actor_id"')
) {
    throw new RuntimeException("Registration history exposed protected event payloads.");
}
$registrationHistoryNoCsrf = new \Qubus\Http\ServerRequest(
    [],
    [],
    "https://campus.example.invalid" . $registrationHistoryPath,
    "POST",
);
if ($app->router->match($registrationHistoryNoCsrf)->getStatusCode() !== 403) {
    throw new RuntimeException("Registration history bypassed CSRF.");
}
$sis->access->staff = false;
$sis->access->grants = ["sis:student:read"];
if ($teachingPost($registrationHistoryPath, [])->getStatusCode() !== 403) {
    throw new RuntimeException("Student academic access exposed restricted enrollment history.");
}
$sis->access->staff = true;
$sis->access->grants = [];

// Course drops resolve through the real DI/router/CSRF pipeline and keep replay receipts after deletion.
$sis->access->staff = true;
$dropStudent = $sis->student();
$dropSection = $sis->section();
$dropEnrollment = $sis->service->register($dropStudent->id, $dropSection->id, true);
$dropPath = "/sis/students/" . $dropStudent->id->value . "/sections/" . $dropSection->id->value . "/drop-review/";
if (
    $teachingPost($dropPath, [])->getStatusCode() !== 422
    || $teachingPost($dropPath, ["enrollment_id" => $dropStudent->id->value])->getStatusCode() !== 409
) {
    throw new RuntimeException("The drop review did not verify the selected enrollment.");
}
$dropReviewResponse = $teachingPost($dropPath, ["enrollment_id" => $dropEnrollment->id->value]);
$dropReview = json_decode((string) $dropReviewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($dropReviewResponse->getStatusCode() !== 200) {
    throw new RuntimeException("Drop review did not resolve.");
}
$dropCommand = array_intersect_key(
    $dropReview,
    array_flip([
        "student_id",
        "section_id",
        "enrollment_id",
        "version",
        "operation_id",
        "revision",
        "effective_on",
    ]),
);
$dropSaved = $teachingPost("/sis/registrations/drop/", $dropCommand);
$dropRetry = $teachingPost("/sis/registrations/drop/", $dropCommand);
$dropReceiptResponse = $app->router->match(
    $get->withUri(
        new \Laminas\Diactoros\Uri(
            "https://campus.example.invalid/sis/course-drops/" . $dropReview["operation_id"] . "/",
        ),
    ),
);
$expectDropStatus = static function (
    int $expected,
    \Psr\Http\Message\ResponseInterface $response,
    string $step,
): void {
    if ($response->getStatusCode() !== $expected) {
        throw new RuntimeException(
            $step . " expected HTTP " . $expected . ", received HTTP " . $response->getStatusCode(),
        );
    }
};
$expectDropStatus(200, $dropSaved, "Drop confirmation");
$expectDropStatus(200, $dropRetry, "Drop retry");
$expectDropStatus(200, $dropReceiptResponse, "Drop receipt");
if (
    (string) $dropSaved->getBody() !== (string) $dropRetry->getBody() ||
    !str_contains($dropReceiptResponse->getHeaderLine("Cache-Control"), "no-store")
) {
    throw new RuntimeException("Drop retry or privacy failed.");
}
$expectDropStatus(
    422,
    $teachingPost("/sis/registrations/drop/", [
        "student_id" => $dropStudent->id->value,
        "section_id" => $dropSection->id->value,
    ]),
    "Missing reviewed drop command",
);
$dropPolicyPath = "/sis/terms/" . $sis->term->value . "/drop-policy/";
if (
    $app->router
        ->match($get->withUri(new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $dropPolicyPath)))
        ->getStatusCode() !== 200 ||
    $teachingPost($dropPolicyPath . "review/", [
        "version" => -1,
        "windows" => [["through" => null, "grade_code" => "MISSING"]],
        "reason" => "Fictional policy review",
    ])->getStatusCode() !== 422
) {
    throw new RuntimeException("Drop policy provider or validation failed.");
}

// Report requests use the real providers, typed browser transport, CSRF and private response pipeline.
$sis->access->staff = true;
$reportRequestId = \Domain\Shared\ValueObject\EntityId::generate()->value;
$reportRequestData = [
    "operation_id" => $reportRequestId,
    "title" => "Fictional registrar question",
    "question" => "How many students are in each fictional program?",
    "purpose" => "Plan fictional course offerings.",
];
$reportRequestCreated = $teachingPost("/sis/report-requests/", $reportRequestData);
$reportRequestRetry = $teachingPost("/sis/report-requests/", $reportRequestData);
$reportRequestPath = "/sis/report-requests/" . $reportRequestId . "/";
if (
    $reportRequestCreated->getStatusCode() !== 201 ||
    (string) $reportRequestCreated->getBody() !== (string) $reportRequestRetry->getBody() ||
    $teachingPost("/sis/report-requests/page/", ["queue" => true, "status" => "open"])->getStatusCode() !==
        200 ||
    $app->router
        ->match(
            $get->withUri(new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $reportRequestPath)),
        )
        ->getStatusCode() !== 200
) {
    throw new RuntimeException("Report request creation, retry, queue or provider resolution failed.");
}
$reportClaim = $teachingPost($reportRequestPath . "actions/", [
    "operation_id" => \Domain\Shared\ValueObject\EntityId::generate()->value,
    "version" => 0,
    "action" => "claim",
]);
$reportForRequest = $app
    ->make(\Domain\Reporting\Service\ReportService::class)
    ->create("Fictional request answer", null, null, null);
$reportDeliveryPreview = $teachingPost($reportRequestPath . "delivery-review/", [
    "report_id" => $reportForRequest->id->value,
]);
$reportDeliveryPlan = json_decode(
    (string) $reportDeliveryPreview->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR,
);
if ($reportClaim->getStatusCode() !== 200 || $reportDeliveryPreview->getStatusCode() !== 200) {
    throw new RuntimeException("Report claim or handoff review failed.");
}
$reportDeliveryBody = [
    "operation_id" => $reportDeliveryPlan["operation_id"],
    "version" => $reportDeliveryPlan["version"],
    "action" => "deliver",
    "note" => "Fictional reviewed report answer",
    "report_id" => $reportForRequest->id->value,
    "delivery_revision" => $reportDeliveryPlan["delivery_revision"],
];
$reportDelivered = $teachingPost($reportRequestPath . "actions/", $reportDeliveryBody);
$reportDeliveredAgain = $teachingPost($reportRequestPath . "actions/", $reportDeliveryBody);
if (
    $reportDelivered->getStatusCode() !== 200 ||
    (string) $reportDelivered->getBody() !== (string) $reportDeliveredAgain->getBody() ||
    $teachingPost($reportRequestPath . "history/", [])->getStatusCode() !== 200 ||
    $app->router
        ->match(
            $get->withUri(
                new \Laminas\Diactoros\Uri(
                    "https://campus.example.invalid" .
                        $reportRequestPath .
                        "receipts/" .
                        $reportDeliveryPlan["operation_id"] .
                        "/",
                ),
            ),
        )
        ->getStatusCode() !== 200
) {
    throw new RuntimeException("Report handoff, immutable receipt or conversation history failed.");
}
$sis->access->staff = false;
$sis->access->grants = ["sis:reporting:run"];
if (
    $teachingPost("/sis/report-requests/page/", ["queue" => true])->getStatusCode() !== 403 ||
    $teachingPost($reportRequestPath . "delivery-review/", [
        "report_id" => $reportForRequest->id->value,
    ])->getStatusCode() !== 403
) {
    throw new RuntimeException("Report requester accessed specialist actions.");
}
$sis->access->staff = true;

// Offering templates resolve through the real providers and CSRF/private typed transport.
$sis->access->staff = true;
$templateDefaults = [
    [
        "course_id" => $teachingSection->courseId->value,
        "code" => "FIX.TEMPLATE.A",
        "capacity" => 20,
        "faculty_user_id" => null,
        "fee_minor" => 1250,
        "currency" => "USD",
        "delivery_mode" => "online",
        "web_registration" => true,
    ],
];
$templateDraft = ["version" => -1, "name" => "Fictional reusable offerings", "sections" => $templateDefaults];
$templateReviewResponse = $teachingPost("/sis/catalog/offering-templates/review/", $templateDraft);
$templateReview = json_decode((string) $templateReviewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($templateReviewResponse->getStatusCode() !== 200) {
    throw new RuntimeException("Template review could not resolve.");
}
$templatePath = "/sis/catalog/offering-templates/" . $templateReview["id"] . "/";
$templateCommand = $templateDraft + [
    "operation_id" => $templateReview["operation_id"],
    "revision" => $templateReview["revision"],
];
$templateSaved = $teachingPost($templatePath . "save/", $templateCommand);
$templateRetry = $teachingPost($templatePath . "save/", $templateCommand);
if (
    $templateSaved->getStatusCode() !== 200 ||
    (string) $templateSaved->getBody() !== (string) $templateRetry->getBody() ||
    $teachingPost("/sis/catalog/offering-templates/page/", ["active" => true, "search" => ""])->getStatusCode() !== 200 ||
    $teachingPost($templatePath . "prepare/", [
        "version" => 0,
        "term_id" => $sis->term->value,
    ])->getStatusCode() !== 200 ||
    $teachingPost($templatePath . "history/", [])->getStatusCode() !== 200 ||
    $app->router
        ->match($get->withUri(new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $templatePath)))
        ->getStatusCode() !== 200 ||
    $app->router
        ->match(
            $get->withUri(
                new \Laminas\Diactoros\Uri(
                    "https://campus.example.invalid" .
                        $templatePath .
                        "receipts/" .
                        $templateReview["operation_id"] .
                        "/",
                ),
            ),
        )
        ->getStatusCode() !== 200
) {
    throw new RuntimeException("Template save, retry, preparation, history or receipt failed.");
}
$withSourceIdentity = $templateDraft;
$withSourceIdentity["sections"][0]["term_id"] = $sis->term->value;
if ($teachingPost("/sis/catalog/offering-templates/review/", $withSourceIdentity)->getStatusCode() !== 422) {
    throw new RuntimeException("A template accepted a source term identity.");
}
$templateStatus = $teachingPost($templatePath . "status/", [
    "operation_id" => \Domain\Shared\ValueObject\EntityId::generate()->value,
    "version" => 0,
    "active" => false,
    "note" => "Fictional retirement.",
]);
if (
    $templateStatus->getStatusCode() !== 200 ||
    $teachingPost($templatePath . "prepare/", [
        "version" => 0,
        "term_id" => $sis->term->value,
    ])->getStatusCode() !== 409
) {
    throw new RuntimeException("Retired template preparation was permitted.");
}
$sis->access->staff = false;
$sis->access->grants = ["sis:registration:manage"];
if (
    $app->router
        ->match($get->withUri(new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $templatePath)))
        ->getStatusCode() !== 403 ||
    $teachingPost("/sis/catalog/offering-templates/page/", ["active" => true])->getStatusCode() !== 403
) {
    throw new RuntimeException("Registration permission exposed template configuration.");
}
$sis->access->staff = true;

// Course publication uses the real provider, shared journal, CSRF and private responses.
$publicationCourse = $sis->section()->courseId->value;
$publicationPath = "/sis/courses/" . $publicationCourse . "/publication/";
$sis->access->staff = true;
$subjectResponse = $teachingPost("/sis/catalog/subjects/save/", [
    "code" => "FICTIONAL",
    "title" => "Fictional subject",
    "active" => true,
]);
$subjectSaved = json_decode((string) $subjectResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
$subjectCoursePath = "/sis/courses/" . $publicationCourse . "/subject/";
$subjectCourseResponse = $app->router->match(
    $get->withUri(new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $subjectCoursePath)),
);
$subjectCourse = json_decode((string) $subjectCourseResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $subjectResponse->getStatusCode() !== 200 ||
    $subjectCourseResponse->getStatusCode() !== 200 ||
    $teachingPost($subjectCoursePath, [
        "subject_id" => $subjectSaved["id"],
        "revision" => $subjectCourse["revision"],
    ])->getStatusCode() !== 200 ||
    $teachingPost("/sis/catalog/subjects/", ["search" => "FICTIONAL"])->getStatusCode() !== 200
) {
    throw new RuntimeException("Subject routes did not resolve through protected providers.");
}
$subjectSearches = [[], ["search" => ""], ["search" => "   "], ["search" => " FICTIONAL "]];
foreach ($subjectSearches as $subjectSearch) {
    $subjectPage = $teachingPost("/sis/catalog/subjects/", $subjectSearch);
    $subjectRows = json_decode((string) $subjectPage->getBody(), true, flags: JSON_THROW_ON_ERROR);
    if (
        $subjectPage->getStatusCode() !== 200 ||
        !str_contains($subjectPage->getHeaderLine("Cache-Control"), "no-store") ||
        !in_array($subjectSaved["id"], array_column($subjectRows["items"] ?? [], "id"), true)
    ) {
        throw new RuntimeException("Subject browsing rejected an empty or valid search.");
    }
}
$invalidSubjectSearches = [false, [], str_repeat("x", 101), "bad\nsearch"];
foreach ($invalidSubjectSearches as $subjectSearch) {
    if ($teachingPost("/sis/catalog/subjects/", ["search" => $subjectSearch])->getStatusCode() !== 422) {
        throw new RuntimeException("Subject browsing accepted an invalid search.");
    }
}
$sis->access->staff = false;
$sis->access->grants = ["sis:registration:manage"];
if (
    $teachingPost("/sis/catalog/subjects/", ["search" => ""])->getStatusCode() !== 403 ||
    $teachingPost("/sis/catalog/subjects/save/", [
        "code" => "DENIED",
        "title" => "Denied",
        "active" => true,
    ])->getStatusCode() !== 403 ||
    $teachingPost($subjectCoursePath, [
        "subject_id" => null,
        "revision" => $subjectCourse["revision"],
    ])->getStatusCode() !== 403 ||
    $app->router
        ->match(
            $get->withUri(new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $subjectCoursePath)),
        )
        ->getStatusCode() !== 403
) {
    throw new RuntimeException("Registration permission exposed catalog subject setup.");
}
$sis->access->staff = true;
$sis->access->grants = [];
$classificationChoices = [];
foreach (["department", "academic_level", "course_level"] as $classificationKind) {
    $classificationBase = "/sis/catalog/classifications/" . $classificationKind . "/";
    $savedClassification = $teachingPost($classificationBase . "save/", [
        "code" => "FICTIONAL", "title" => "Fictional " . $classificationKind, "active" => true,
    ]);
    $classificationRow = json_decode((string) $savedClassification->getBody(), true, flags: JSON_THROW_ON_ERROR);
    $classificationPage = $teachingPost($classificationBase . "page/", ["search" => ""]);
    $classificationRows = json_decode((string) $classificationPage->getBody(), true, flags: JSON_THROW_ON_ERROR);
    if (
        $savedClassification->getStatusCode() !== 200 || $classificationPage->getStatusCode() !== 200 ||
        ($classificationRows["items"][0]["id"] ?? null) !== $classificationRow["id"]
    ) {
        throw new RuntimeException("Classification setup or empty-search browsing failed through the actual router.");
    }
    $classificationChoices[$classificationKind . "_id"] = $classificationRow["id"];
}
$classificationPath = "/sis/courses/" . $publicationCourse . "/classifications/";
$classificationGet = $get->withUri(new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $classificationPath));
$classificationResponse = $app->router->match($classificationGet);
$classificationState = json_decode((string) $classificationResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $classificationResponse->getStatusCode() !== 200 ||
    !str_contains($classificationResponse->getHeaderLine("Cache-Control"), "no-store") ||
    $teachingPost($classificationPath, $classificationChoices + ["revision" => $classificationState["revision"]])->getStatusCode() !== 200 ||
    $teachingPost($classificationPath, ["revision" => $classificationState["revision"]])->getStatusCode() !== 422 ||
    $teachingPost("/sis/catalog/classifications/unknown/page/", ["search" => ""])->getStatusCode() !== 422
) {
    throw new RuntimeException("Course classifications did not preserve their typed/private route boundaries.");
}
$sis->access->staff = false;
$sis->access->grants = ["sis:registration:manage"];
if (
    $app->router->match($classificationGet)->getStatusCode() !== 403 ||
    $teachingPost("/sis/catalog/classifications/department/page/", ["search" => ""])->getStatusCode() !== 403 ||
    $teachingPost("/sis/catalog/classifications/department/save/", ["code" => "NO", "title" => "Denied", "active" => true])->getStatusCode() !== 403 ||
    $teachingPost($classificationPath, $classificationChoices + ["revision" => $classificationState["revision"]])->getStatusCode() !== 403
) {
    throw new RuntimeException("Registration authority exposed classification setup.");
}
$sis->access->staff = true;
$sis->access->grants = [];
$publicationBefore = $sis->sql->rows("sis_history_events");
$unverifiedPublication = new \Qubus\Http\ServerRequest(
    [],
    [],
    "https://campus.example.invalid" . $publicationPath . "review/",
    "POST",
)
    ->withHeader("Content-Type", "application/x-www-form-urlencoded")
    ->withHeader("Accept", "application/json")
    ->withAttribute(
        \Codefy\Framework\Http\Middleware\Csrf\CsrfTokenMiddleware::CSRF_SESSION_ATTRIBUTE,
        "fictionalcsrftoken",
    )
    ->withParsedBody(["reason" => "Fictional academic catalog publication\nApproved fictional revision."]);
if (
    $app->router->match($unverifiedPublication)->getStatusCode() !== 403 ||
    $sis->sql->rows("sis_history_events") !== $publicationBefore
) {
    throw new RuntimeException("Course publication bypassed CSRF.");
}
$courseTextPath = "/sis/courses/" . $publicationCourse . "/text/";
$courseTextResponse = $app->router->match(
    $get->withUri(new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $courseTextPath)),
);
$courseText = json_decode((string) $courseTextResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $courseTextResponse->getStatusCode() !== 200 ||
    !str_contains($courseTextResponse->getHeaderLine("Cache-Control"), "no-store") ||
    $teachingPost($courseTextPath, [
        "revision" => $courseText["revision"],
        'course_number' => '001A',
        "transcript_title" => "Fictional short title",
        "description" => "Fictional first paragraph.\nA second paragraph.",
    ])->getStatusCode() !== 200
) {
    throw new RuntimeException(
        "Course text draft editing did not resolve through protected provider bindings.",
    );
}
unset($publicationBefore);

// Optional assistance resolves through the real provider without making any upstream request.
$assistancePath = "/sis/courses/" . $publicationCourse . "/assistance/";
$app->configContainer->setConfigKey("assistance", ["enabled" => false]);
$assistanceResponse = $app->router->match(
    $get->withUri(new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $assistancePath)),
);
$assistancePreview = json_decode((string) $assistanceResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $assistanceResponse->getStatusCode() !== 200 || $assistancePreview["enabled"] !== false ||
    !str_contains($assistanceResponse->getHeaderLine("Cache-Control"), "no-store") ||
    $teachingPost($assistancePath, ["task" => "readiness", "consent" => false, "revision" => $assistancePreview["revision"]])->getStatusCode() !== 422 ||
    $teachingPost($assistancePath, ["task" => "readiness", "consent" => true, "revision" => $assistancePreview["revision"]])->getStatusCode() !== 503
) {
    throw new RuntimeException("Optional assistance failed protected provider/CSRF/disabled checks.");
}
foreach (["rewrite", "expand"] as $textTask) {
    if ($teachingPost($assistancePath, ["task" => $textTask, "consent" => true, "revision" => $assistancePreview["revision"]])->getStatusCode() !== 503) {
        throw new RuntimeException("Optional text assistance did not resolve through the protected route.");
    }
}
$sis->access->staff = false;
$sis->access->grants = ["sis:catalog:manage"];
if ($teachingPost($assistancePath, ["task" => "description", "consent" => true, "revision" => $assistancePreview["revision"]])->getStatusCode() !== 403) {
    throw new RuntimeException("Catalog editing alone granted access to an AI action.");
}
$sis->access->staff = true;
$sis->access->grants = [];
$expiredCourseReview = json_decode(
    (string) $teachingPost($publicationPath . "review/", [
        "reason" => "Fictional expiring course approval",
    ])->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR,
);
$courseEventsBeforeExpiry = $sis->sql->rows("sis_history_events");
$sis->clock->time = $sis->clock->time->modify("+20 minutes");
$expiredCourseResponse = $teachingPost($publicationPath . "commit/", [
    "review_token" => $expiredCourseReview["review_token"],
]);
if (
    $expiredCourseResponse->getStatusCode() !== 409 ||
    !str_contains($expiredCourseResponse->getHeaderLine("Cache-Control"), "no-store") ||
    $sis->sql->rows("sis_history_events") !== $courseEventsBeforeExpiry
) {
    throw new RuntimeException("An expired course review was not rejected privately without new events.");
}
$publicationReviewResponse = $teachingPost($publicationPath . "review/", [
    "reason" => "Fictional academic catalog publication\nApproved fictional revision.",
]);
$publicationReview = json_decode(
    (string) $publicationReviewResponse->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR,
);
if (
    $publicationReviewResponse->getStatusCode() !== 200 ||
    !isset($publicationReview["review_token"]) ||
    ($publicationReview["kind"] ?? null) !== "course-publication-review" ||
    !is_int($publicationReview["expires_at"] ?? null) ||
    array_key_exists("effective_at", $publicationReview) ||
    !str_contains($publicationReviewResponse->getHeaderLine("Cache-Control"), "no-store")
) {
    throw new RuntimeException("Course publication review did not resolve privately through the provider.");
}
$sis->clock->time = $sis->clock->time->modify("+2 minutes");
$publicationSaved = $teachingPost($publicationPath . "commit/", [
    "review_token" => $publicationReview["review_token"],
]);
$sis->clock->time = $sis->clock->time->modify("+21 minutes");
$publicationRetry = $teachingPost($publicationPath . "commit/", [
    "review_token" => $publicationReview["review_token"],
]);
$publicationPage = $teachingPost($publicationPath . "page/", []);
$publishedDefinitions = json_decode((string) $publicationPage->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $publishedDefinitions["items"][0]["definition"]["subject"]["code"] !== "FICTIONAL" ||
    new DateTimeImmutable($publishedDefinitions["items"][0]["effective_at"])->getTimestamp() !==
        $sis->clock->now()->modify("-21 minutes")->getTimestamp() ||
    $publishedDefinitions["items"][0]["definition"]['course_number'] !== '001A' ||
    $publishedDefinitions["items"][0]["definition"]["transcript_title"] !== "Fictional short title"
) {
    throw new RuntimeException("Course publication did not retain the reviewed catalog text.");
}

if (
    $publicationSaved->getStatusCode() !== 200 ||
    $publicationRetry->getStatusCode() !== 200 ||
    (string) $publicationSaved->getBody() !== (string) $publicationRetry->getBody() ||
    count(json_decode((string) $publicationPage->getBody(), true, flags: JSON_THROW_ON_ERROR)["items"]) !== 1
) {
    throw new RuntimeException("Course publication failed to preserve an idempotent, readable definition.");
}
$bindingSection = new \Domain\Registration\Section(
    \Domain\Shared\ValueObject\EntityId::generate(),
    new \Domain\Shared\ValueObject\EntityId($publicationCourse),
    $sis->term,
    null,
    "FICTIONAL.BOUND.A",
    20,
    true,
    true,
    new \Domain\Finance\ValueObject\Money(0, "USD"),
    \Domain\Registration\Enum\DeliveryMode::Hybrid,
);
$sis->registration->addSection($bindingSection);
$bindingPath = "/sis/sections/" . $bindingSection->id->value . "/course-definition/";
$bindingUnverified = $unverifiedPublication->withUri(
    new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $bindingPath . "review/"),
);
if ($app->router->match($bindingUnverified)->getStatusCode() !== 403) {
    throw new RuntimeException("Section course binding bypassed CSRF.");
}
$bindingReviewResponse = $teachingPost($bindingPath . "review/", [
    "version_id" => $publishedDefinitions["items"][0]["version_id"],
    "reason" => "Fictional offering setup",
]);
$bindingReview = json_decode((string) $bindingReviewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $bindingReviewResponse->getStatusCode() !== 200 ||
    !isset($bindingReview["review_token"]) ||
    !str_contains($bindingReviewResponse->getHeaderLine("Cache-Control"), "no-store")
) {
    throw new RuntimeException("Section course binding did not resolve privately through the provider.");
}
$bindingSaved = $teachingPost($bindingPath . "commit/", ["review_token" => $bindingReview["review_token"]]);
$bindingRetry = $teachingPost($bindingPath . "commit/", ["review_token" => $bindingReview["review_token"]]);
$bindingShown = json_decode(
    (string) $teachingPost($bindingPath . "page/", [])->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR,
);
if (
    $bindingSaved->getStatusCode() !== 200 ||
    $bindingRetry->getStatusCode() !== 200 ||
    (string) $bindingSaved->getBody() !== (string) $bindingRetry->getBody() ||
    $bindingShown["bound"]["version_id"] !== $publishedDefinitions["items"][0]["version_id"]
) {
    throw new RuntimeException("Section course binding did not retain an idempotent definition.");
}
unset($courseEventsBeforeExpiry);

// Section publications use the actual router/providers and keep browser CSRF and private reads.
$sectionPublicationPath = '/sis/sections/' . $bindingSection->id->value . '/publication/';
$sectionAssistancePath = '/sis/sections/' . $bindingSection->id->value . '/assistance/';
$sectionAssistanceResponse = $app->router->match($get->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $sectionAssistancePath)));
$sectionAssistance = json_decode((string) $sectionAssistanceResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($sectionAssistanceResponse->getStatusCode() !== 200 || $sectionAssistance['enabled'] !== false ||
    !str_contains($sectionAssistanceResponse->getHeaderLine('Cache-Control'), 'no-store') ||
    $teachingPost($sectionAssistancePath, ['consent' => false, 'revision' => $sectionAssistance['revision']])->getStatusCode() !== 422 ||
    $teachingPost($sectionAssistancePath, ['consent' => true, 'revision' => $sectionAssistance['revision']])->getStatusCode() !== 503) {
    throw new RuntimeException('Section assistance did not preserve provider, CSRF and private response boundaries.');
}
$sis->access->staff = false;
$sis->access->grants = ['sis:catalog:manage', 'sis:ai:course:readiness'];
if ($teachingPost($sectionAssistancePath, ['consent' => true, 'revision' => $sectionAssistance['revision']])->getStatusCode() !== 403) {
    throw new RuntimeException('Course assistance granted section assistance.');
}
$sis->access->staff = true;
$sis->access->grants = [];
$sectionPublicationInput = [
    'instruction_starts_on' => '2026-08-24', 'instruction_ends_on' => '2026-12-18',
    'reason' => 'Fictional section publication',
];
$sectionPublicationReviewResponse = $teachingPost($sectionPublicationPath . 'review/', $sectionPublicationInput);
$sectionPublicationReview = json_decode((string) $sectionPublicationReviewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($sectionPublicationReviewResponse->getStatusCode() !== 200 || !isset($sectionPublicationReview['review_token'])) {
    throw new RuntimeException('Section publication did not resolve through its provider.');
}
$sectionPublicationSaved = $teachingPost($sectionPublicationPath . 'commit/', ['review_token' => $sectionPublicationReview['review_token']]);
$sectionPublicationRetry = $teachingPost($sectionPublicationPath . 'commit/', ['review_token' => $sectionPublicationReview['review_token']]);
$sectionPublicationHistoryResponse = $teachingPost($sectionPublicationPath . 'page/', []);
$sectionPublicationHistory = json_decode((string) $sectionPublicationHistoryResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
$sectionPublicationSetup = $teachingPost($sectionPublicationPath . 'setup/', []);
if (
    $sectionPublicationSaved->getStatusCode() !== 200 || $sectionPublicationRetry->getStatusCode() !== 200
    || (string) $sectionPublicationSaved->getBody() !== (string) $sectionPublicationRetry->getBody()
    || $sectionPublicationSetup->getStatusCode() !== 200
    || ($sectionPublicationHistory['items'][0]['definition']['instruction_starts_on'] ?? null) !== '2026-08-24'
    || str_contains((string) $sectionPublicationHistoryResponse->getBody(), 'Fictional section publication')
    || str_contains((string) $sectionPublicationHistoryResponse->getBody(), 'actor_id')
) {
    throw new RuntimeException('Section publication did not preserve its private history and original receipt.');
}
$offeringReviewResponse = $teachingPost($sectionPublicationPath . 'selection-review/', [
    'version_id' => $sectionPublicationReview['operation_id'], 'reason' => 'Fictional initial offering selection',
]);
$offeringReview = json_decode((string) $offeringReviewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($offeringReviewResponse->getStatusCode() !== 200 || !isset($offeringReview['review_token'])) {
    throw new RuntimeException('Offering selection review did not resolve privately.');
}
$offeringSelected = $teachingPost($sectionPublicationPath . 'select/', ['review_token' => $offeringReview['review_token']]);
$offeringRetry = $teachingPost($sectionPublicationPath . 'select/', ['review_token' => $offeringReview['review_token']]);
if ($offeringSelected->getStatusCode() !== 200 || (string) $offeringSelected->getBody() !== (string) $offeringRetry->getBody()) {
    throw new RuntimeException('Offering selection did not preserve its original receipt.');
}
$selectedSetup = json_decode((string) $teachingPost($sectionPublicationPath . 'setup/', [])->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (($selectedSetup['selected_offering']['version_id'] ?? null) !== $sectionPublicationReview['operation_id']) {
    throw new RuntimeException('Offering selection read model was not available.');
}
$classEvents = $sis->sql->rows('sis_history_events');
$classContext = $app->router->match($get->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid/sis/booking-sections/' . $bindingSection->id->value . '/'
)));
$classRequest = $teachingPost('/sis/bookings/', [
    'room_id' => $roomId, 'title' => 'Fictional section meeting', 'section_id' => $bindingSection->id->value,
    'category_id' => $bookingCategoryId,
    'slots' => [['starts_at' => '2026-08-24T19:00:00Z', 'ends_at' => '2026-08-24T20:00:00Z']],
]);
$classBooking = json_decode((string) $classRequest->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($classContext->getStatusCode() !== 200 || $classRequest->getStatusCode() !== 201
    || !str_contains($classContext->getHeaderLine('Cache-Control'), 'no-store')
    || $classContext->hasHeader('phpdebugbar-id') || $sis->sql->rows('sis_history_events') !== $classEvents
    || $sis->sql->one('sis_bookings', ['id' => $classBooking['id']])['section_publication_id']
        !== $sectionPublicationReview['operation_id']) {
    throw new RuntimeException('Course-section room planning failed to retain its published context privately.');
}
$onlineResponse = $teachingPost('/sis/bookings/', [
    'room_id' => null, 'section_id' => $bindingSection->id->value, 'title' => 'Fictional online class',
    'slots' => [['starts_at' => '2026-08-24T19:00:00Z', 'ends_at' => '2026-08-24T20:00:00Z']],
]);
$onlineId = json_decode((string) $onlineResponse->getBody(), true, flags: JSON_THROW_ON_ERROR)['id'] ?? null;
if ($onlineResponse->getStatusCode() !== 201 || $onlineId === null
    || $teachingPost('/sis/bookings/' . $onlineId . '/approve/', ['version' => 0])->getStatusCode() !== 200) {
    throw new RuntimeException('Room-free class requests or approvals failed through the actual provider.');
}
$onlineRead = $app->router->match($get->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid/sis/bookings/' . $onlineId . '/'
)));
$online = json_decode((string) $onlineRead->getBody(), true, flags: JSON_THROW_ON_ERROR);
$onlineCalendarResponse = $teachingPost('/sis/calendar/view/', ['date' => '2026-08-24', 'location' => 'online']);
$onlineCalendar = json_decode((string) $onlineCalendarResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($onlineRead->getStatusCode() !== 200 || $online['room_id'] !== null
    || $onlineCalendarResponse->getStatusCode() !== 200 || count($onlineCalendar['items'] ?? []) !== 1
    || $onlineCalendar['items'][0]['room_id'] !== null
    || !str_contains($onlineCalendarResponse->getHeaderLine('Cache-Control'), 'no-store')
    || $onlineCalendarResponse->hasHeader('phpdebugbar-id')
    || $sis->sql->rows('sis_history_events') !== $classEvents) {
    throw new RuntimeException('The online calendar lost its minimized, private read-only boundary.');
}
$onlineMovePath = '/sis/bookings/' . $onlineId . '/occurrences/' . $online['occurrences'][0]['id'] . '/reschedule/';
$onlineMoveInput = ['room_id' => $roomId, 'starts_at' => '2026-08-25T19:00:00Z',
    'ends_at' => '2026-08-25T20:00:00Z', 'version' => 1];
$onlineMoveReviewResponse = $teachingPost($onlineMovePath . 'review/', $onlineMoveInput);
$onlineMoveReview = json_decode((string) $onlineMoveReviewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($onlineMoveReviewResponse->getStatusCode() !== 200 || $onlineMoveReview['source_room'] !== null
    || $teachingPost($onlineMovePath . 'confirm/', $onlineMoveInput + [
        'id' => $onlineMoveReview['new_id'], 'revision' => $onlineMoveReview['revision'],
    ])->getStatusCode() !== 201 || $sis->sql->rows('sis_history_events') !== $classEvents) {
    throw new RuntimeException('An online-to-room move failed to preserve its protected section and booking history.');
}
$sectionChoicesResponse = $teachingPost('/sis/ui/data/bookingsections/', []);
$sectionChoices = json_decode((string) $sectionChoicesResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($sectionChoicesResponse->getStatusCode() !== 200
    || !in_array($bindingSection->id->value, array_column($sectionChoices['items'] ?? [], 'id'), true)) {
    throw new RuntimeException('Published class meeting choices failed through the real provider.');
}
// Approved meeting plans are separate protected academic facts; booking decisions remain audited CRUD.
$meetingClock = $sis->clock->time;
$sis->clock->time = $meetingClock->setTimezone(new \DateTimeZone('America/Los_Angeles'));
$meetingPath = '/sis/sections/' . $bindingSection->id->value . '/meeting-plan/';
$pendingMeetingReview = $teachingPost($meetingPath . 'review/', ['reason' => 'Fictional undecided schedule']);
if ($pendingMeetingReview->getStatusCode() !== 422
    || $teachingPost('/sis/bookings/' . $classBooking['id'] . '/cancel/', ['version' => 0])->getStatusCode() !== 200) {
    throw new RuntimeException('Meeting plan review did not require a pending booking decision.');
}
$meetingUnverified = $unverifiedPublication->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid' . $meetingPath . 'review/'
));
if ($app->router->match($meetingUnverified)->getStatusCode() !== 403) {
    throw new RuntimeException('Meeting plan review bypassed browser CSRF protection.');
}
$meetingSetupResponse = $teachingPost($meetingPath . 'setup/', []);
$meetingSetup = json_decode((string) $meetingSetupResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
$meetingReviewResponse = $teachingPost($meetingPath . 'review/', ['reason' => 'Fictional timetable approval']);
$meetingReview = json_decode((string) $meetingReviewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($meetingSetupResponse->getStatusCode() !== 200 || $meetingReviewResponse->getStatusCode() !== 200
    || !isset($meetingReview['review_token']) || count($meetingSetup['working']['meetings'] ?? []) !== 1
    || !str_contains($meetingSetupResponse->getHeaderLine('Cache-Control'), 'no-store')
    || $meetingSetupResponse->hasHeader('phpdebugbar-id') || $sis->sql->rows('sis_history_events') !== $classEvents) {
    throw new RuntimeException('Meeting plan setup/review lost provider, privacy or read-only protections.');
}
$meetingPublishedResponse = $teachingPost($meetingPath . 'publish/', ['review_token' => $meetingReview['review_token']]);
$meetingRetryResponse = $teachingPost($meetingPath . 'publish/', ['review_token' => $meetingReview['review_token']]);
$meetingHistoryResponse = $teachingPost($meetingPath . 'versions/', []);
$meetingHistory = json_decode((string) $meetingHistoryResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($meetingPublishedResponse->getStatusCode() !== 200 || $meetingRetryResponse->getStatusCode() !== 200
    || (string) $meetingPublishedResponse->getBody() !== (string) $meetingRetryResponse->getBody()
    || count($meetingHistory['items'] ?? []) !== 1
    || count($sis->sql->rows('sis_history_events')) !== count($classEvents) + 1
    || !str_contains($meetingHistoryResponse->getHeaderLine('Cache-Control'), 'no-store')
    || $meetingHistoryResponse->hasHeader('phpdebugbar-id')) {
    throw new RuntimeException('Meeting plan publication did not preserve a private idempotent academic fact.');
}
$sis->clock->time = $meetingClock;
unset($classEvents);

// Reviewed amendments resolve through the same real providers, protected routes and browser guards.
$offeringCatalog = new \Infrastructure\Persistence\Repository\SqlCatalogRevisionRepository($sis->sql);
$offeringCatalog->save("sections", $bindingSection->id, ["capacity" => 30]);
$nextPublication = json_decode(
    (string) $teachingPost($sectionPublicationPath . "review/", $sectionPublicationInput)->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR,
);
$nextPublished = json_decode(
    (string) $teachingPost($sectionPublicationPath . "commit/", [
        "review_token" => $nextPublication["review_token"],
    ])->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR,
);
$offeringAmendmentInput = [
    "version_id" => $nextPublished["operation_id"],
    "reason" => "Fictional future offering amendment",
];
$offeringAmendmentResponse = $teachingPost(
    $sectionPublicationPath . "amendment-review/",
    $offeringAmendmentInput,
);
$offeringAmendment = json_decode(
    (string) $offeringAmendmentResponse->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR,
);
if ($offeringAmendmentResponse->getStatusCode() !== 200 || !isset($offeringAmendment["review_token"])) {
    throw new RuntimeException("Future offering amendment review did not resolve through its provider.");
}
$offeringAmended = $teachingPost($sectionPublicationPath . "amend/", [
    "review_token" => $offeringAmendment["review_token"],
]);
$offeringAmendedRetry = $teachingPost($sectionPublicationPath . "amend/", [
    "review_token" => $offeringAmendment["review_token"],
]);
$selectionHistoryResponse = $teachingPost($sectionPublicationPath . "selection-page/", []);
$selectionHistory = json_decode(
    (string) $selectionHistoryResponse->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR,
);
$amendedSetup = json_decode(
    (string) $teachingPost($sectionPublicationPath . "setup/", [])->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR,
);
if (
    $offeringAmended->getStatusCode() !== 200 ||
    (string) $offeringAmended->getBody() !== (string) $offeringAmendedRetry->getBody() ||
    $selectionHistoryResponse->getStatusCode() !== 200 ||
    array_column($selectionHistory["items"], "action") !== ["selected", "amended"] ||
    ($amendedSetup["selected_offering"]["version_id"] ?? null) !== $nextPublished["operation_id"] ||
    str_contains((string) $selectionHistoryResponse->getBody(), "Fictional future offering amendment") ||
    str_contains((string) $selectionHistoryResponse->getBody(), "actor_id")
) {
    throw new RuntimeException(
        "Future offering amendment failed its private history and original receipt checks.",
    );
}
$sis->clock->time = $meetingClock->setTimezone(new \DateTimeZone('America/Los_Angeles'));
$newOfferingMeeting = $teachingPost('/sis/bookings/', [
    'room_id' => null, 'section_id' => $bindingSection->id->value, 'title' => 'Fictional amended offering class',
    'slots' => [['starts_at' => '2026-08-26T19:00:00Z', 'ends_at' => '2026-08-26T20:00:00Z']],
]);
$newOfferingMeetingId = json_decode((string) $newOfferingMeeting->getBody(), true, flags: JSON_THROW_ON_ERROR)['id'] ?? null;
if ($newOfferingMeeting->getStatusCode() !== 201 || $newOfferingMeetingId === null
    || $teachingPost('/sis/bookings/' . $newOfferingMeetingId . '/approve/', ['version' => 0])->getStatusCode() !== 200) {
    throw new RuntimeException('A new class meeting failed to retain the amended offering.');
}
$mixedMeetingResponse = $teachingPost($meetingPath . 'review/', ['reason' => 'Fictional revised timetable']);
$mixedMeeting = json_decode((string) $mixedMeetingResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
$mixedOfferingIds = array_column($mixedMeeting['definition']['meetings'] ?? [], 'offering_publication_id');
sort($mixedOfferingIds);
$expectedOfferingIds = [$sectionPublicationReview['operation_id'], $nextPublished['operation_id']];
sort($expectedOfferingIds);
if ($mixedMeetingResponse->getStatusCode() !== 200 || $mixedOfferingIds !== $expectedOfferingIds
    || $teachingPost($meetingPath . 'publish/', ['review_token' => $mixedMeeting['review_token']])->getStatusCode() !== 200) {
    throw new RuntimeException('Meeting plan publication lost an earlier retained offering or its online/room mix.');
}
$timetableOwner = $sis->access->actor;
$timetableFaculty = $sis->sql->one('sis_sections', ['id' => $bindingSection->id->value])['faculty_user_id'];
$sis->sql->update('sis_sections', ['faculty_user_id' => $timetableOwner->value], ['id' => $bindingSection->id->value]);
$timetableEvents = $sis->sql->rows('sis_history_events');
$timetableContext = $app->router->match($get->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid/portal/api/timetable/context/'
)));
$timetableNoCsrf = $unverifiedPublication->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid/portal/api/timetable/view/'
));
if ($timetableContext->getStatusCode() !== 200 || $timetableContext->hasHeader('phpdebugbar-id')
    || !str_contains($timetableContext->getHeaderLine('Cache-Control'), 'no-store')
    || $app->router->match($timetableNoCsrf)->getStatusCode() !== 403) {
    throw new RuntimeException('Personal timetable context/view lost provider, privacy or CSRF protections.');
}
$timetableResponse = $teachingPost('/portal/api/timetable/view/', ['term_id' => $sis->term->value,
    'date' => '2026-08-24', 'view' => 'week', 'owner_user_id' => 'ignored-impostor']);
$timetableData = json_decode((string) $timetableResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
$timetableTerms = $teachingPost('/portal/api/timetable/terms/', ['search' => '']);
if ($timetableResponse->getStatusCode() !== 200 || count($timetableData['items'] ?? []) !== 2
    || ($timetableData['overlaps'] ?? null) !== ['pairs' => 0, 'meetings' => 0, 'sections' => 0]
    || !isset($timetableData['days'][0]['starts_at'], $timetableData['days'][0]['ends_at'])
    || !array_key_exists('overlap_count', $timetableData['items'][0] ?? [])
    || $timetableTerms->getStatusCode() !== 200 || $timetableResponse->hasHeader('phpdebugbar-id')
    || !str_contains($timetableResponse->getHeaderLine('Cache-Control'), 'no-store')
    || str_contains((string) $timetableResponse->getBody(), 'Fictional revised timetable')
    || str_contains((string) $timetableResponse->getBody(), 'owner_user_id')
    || str_contains((string) $timetableResponse->getBody(), 'booking_id')) {
    throw new RuntimeException('Personal timetable failed its minimized published-meeting read.');
}
$sis->access->actor = $sis->user();
if ($teachingPost('/portal/api/timetable/view/', ['term_id' => $sis->term->value])->getStatusCode() !== 403) {
    throw new RuntimeException('Personal timetable accepted a term owned only by another account.');
}
$sis->access->actor = $timetableOwner;
$sis->sql->update('sis_sections', ['faculty_user_id' => $timetableFaculty], ['id' => $bindingSection->id->value]);
if ($sis->sql->rows('sis_history_events') !== $timetableEvents) {
    throw new RuntimeException('Viewing a personal timetable appended academic history.');
}
$sis->clock->time = $meetingClock;
$sis->access->staff = false;
$sis->access->grants = ['sis:registration:manage'];
foreach (['setup' => [], 'review' => ['reason' => 'Forbidden'],
    'publish' => ['review_token' => $meetingReview['review_token']], 'versions' => []] as $action => $data) {
    if ($teachingPost($meetingPath . $action . '/', $data)->getStatusCode() !== 403) {
        throw new RuntimeException('Meeting plans bypassed catalog/scheduling authority.');
    }
}
if (
    $teachingPost($sectionPublicationPath . 'selection-review/', [
    'version_id' => $sectionPublicationReview['operation_id'], 'reason' => 'Forbidden',
    ])->getStatusCode() !== 403 || $teachingPost($sectionPublicationPath . 'select/', [
    'review_token' => $offeringReview['review_token'],
    ])->getStatusCode() !== 403
) {
    throw new RuntimeException('Offering selection bypassed catalog permission.');
}
$sis->access->staff = true;
$sis->access->staff = false;
$sis->access->grants = ['sis:registration:manage'];
$sectionPublicationActions = ['amendment-review' => $offeringAmendmentInput,
    'amend' => ['review_token' => $offeringAmendment['review_token']], 'selection-page' => [],
    'setup' => [], 'page' => [], 'review' => $sectionPublicationInput,
    'commit' => ['review_token' => $sectionPublicationReview['review_token']]];
foreach ($sectionPublicationActions as $action => $payload) {
    if ($teachingPost($sectionPublicationPath . $action . '/', $payload)->getStatusCode() !== 403) {
        throw new RuntimeException('Section publication bypassed catalog permission.');
    }
}
$sis->access->staff = true;
$sis->access->grants = [];
$sis->access->staff = false;
$sis->access->grants = ["sis:registration:manage"];
if (
    $teachingPost($bindingPath . "page/", [])->getStatusCode() !== 403 ||
    $teachingPost($bindingPath . "review/", [
        "version_id" => $publishedDefinitions["items"][0]["version_id"],
        "reason" => "Forbidden",
    ])->getStatusCode() !== 403 ||
    $teachingPost($bindingPath . "commit/", [
        "review_token" => $bindingReview["review_token"],
    ])->getStatusCode() !== 403
) {
    throw new RuntimeException("Registration duties exposed section course binding.");
}
$sis->access->staff = true;
$sis->access->staff = false;
$sis->access->grants = ["sis:registration:manage"];
if (
    $app->router
        ->match($get->withUri(new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $courseTextPath)))
        ->getStatusCode() !== 403 ||
    $teachingPost($courseTextPath, [
        "revision" => $courseText["revision"],
        'course_number' => null,
        "transcript_title" => "Unprivileged change",
        "description" => null,
    ])->getStatusCode() !== 403 ||
    $teachingPost($publicationPath . "page/", [])->getStatusCode() !== 403 ||
    $teachingPost($publicationPath . "commit/", [
        "review_token" => $publicationReview["review_token"],
    ])->getStatusCode() !== 403
) {
    throw new RuntimeException("Registration duties exposed catalog publication.");
}
$sis->access->staff = true;

session_write_close();
\Codefy\Framework\Http\RequestContext::clear();

unset($timetableEvents);

// Both ports resolve through the same protected journal.
if (
    !(
        $app->make(\Domain\Shared\EventSourcing\HistoricalEventStore::class) instanceof
        \Infrastructure\EventSourcing\SqlHistoricalEventStore
    ) ||
    !(
        $app->make(\Codefy\Domain\EventSourcing\TransactionalEventStore::class) instanceof
        \Infrastructure\Persistence\PdoTransactionalEventStore
    )
) {
    throw new RuntimeException("Unified event-store provider wiring failed.");
}


// Genuine form submissions share their history with decisions; current applicant ownership controls reads.
$sis->access->staff = true;
$originalSubmissionActor = $sis->access->actor;
$formApplications = $app->make(\Domain\Admissions\Service\ApplicationFormService::class);
$sis->access->staff = false;
$sis->access->grants = ['sis:forms:manage'];
$formLevelsResponse = $app->router->match(new \Qubus\Http\ServerRequest(
    [], [], 'https://campus.example.invalid/sis/forms/academic-levels/', 'GET'
));
$formLevels = json_decode((string) $formLevelsResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $formLevelsResponse->getStatusCode() !== 200 || !is_array($formLevels['items'] ?? null)
    || !str_contains($formLevelsResponse->getHeaderLine('Cache-Control'), 'no-store')
) {
    throw new RuntimeException('Institution-defined form levels did not resolve privately for a form editor.');
}
$sis->access->staff = true;
$sis->access->grants = [];
$trackedForm = $formApplications->save(null, $sis->program, "Fictional tracked submission", [
    ["key" => "statement", "label" => "Statement", "type" => "text", "required" => true],
], null);
$formApplications->publish($trackedForm->id, 0);
$formLibraryResponse = $app->router->match(new \Qubus\Http\ServerRequest(
    [], [], 'https://campus.example.invalid/sis/forms/', 'GET'
)->withQueryParams(['search' => 'tracked submission', 'state' => 'enabled']));
$formLibrary = json_decode((string) $formLibraryResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $formLibraryResponse->getStatusCode() !== 200
    || array_column($formLibrary['items'] ?? [], 'id') !== [$trackedForm->id->value]
    || !array_key_exists('next_after', $formLibrary) || $formLibrary['next_after'] !== null
    || !str_contains($formLibraryResponse->getHeaderLine('Cache-Control'), 'no-store')
    || array_key_exists('fields_json', $formLibrary['items'][0] ?? [])
) {
    throw new RuntimeException('The form library did not resolve bounded private metadata through the HTTP pipeline.');
}
$trackedSubmission = \Domain\Shared\ValueObject\EntityId::generate();
$trackedResponse = $teachingPost("/sis/forms/" . $trackedForm->id->value . "/submissions/", [
    "submission_id" => $trackedSubmission->value, "person_id" => $catalogPerson->id->value,
    "entry_term_id" => $sis->term->value, "answers" => ["statement" => "Fictional private submitted statement"],
]);
if ($trackedResponse->getStatusCode() !== 201) {
    throw new RuntimeException("Tracked form submission did not resolve through the HTTP pipeline.");
}
$trackedResult = json_decode((string) $trackedResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    ($trackedResult['submission_id'] ?? null) !== $trackedSubmission->value
    || $trackedResult['status'] !== 'submitted'
) {
    throw new RuntimeException('The accepted application lost its submission reference.');
}
$trackedApplicationId = $trackedResult['id'];
$trackedHistoryRequest = new \Qubus\Http\ServerRequest([], [], "https://campus.example.invalid/sis/applications/" . $trackedApplicationId . "/decision/history/", "GET");
$trackedHistoryResponse = $app->router->match($trackedHistoryRequest);
$trackedHistory = json_decode((string) $trackedHistoryResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $trackedHistoryResponse->getStatusCode() !== 200 || ($trackedHistory["submission"]["channel"] ?? null) !== "form"
    || ($trackedHistory["earlier_history_unknown"] ?? null) !== false
    || str_contains((string) $trackedHistoryResponse->getBody(), "Fictional private submitted statement")
    || str_contains((string) $trackedHistoryResponse->getBody(), "fingerprint")
) {
    throw new RuntimeException("Application history did not retain its curated genuine-submission boundary.");
}
$trackedOwnerRequest = new \Qubus\Http\ServerRequest([], [], "https://campus.example.invalid/sis/form-submissions/" . $trackedSubmission->value . "/", "GET");
$sis->access->actor = $catalogPerson->ownerUserId;
$sis->access->staff = false;
$sis->access->grants = [];
$trackedOwnerResponse = $app->router->match($trackedOwnerRequest);
if (
    $trackedOwnerResponse->getStatusCode() !== 200
    || !str_contains($trackedOwnerResponse->getHeaderLine("Cache-Control"), "no-store")
    || !str_contains((string) $trackedOwnerResponse->getBody(), "Fictional private submitted statement")
) {
    throw new RuntimeException("The current applicant could not privately read their staff-assisted submission.");
}
$trackedOverviewResponse = $app->router->match(
    new \Qubus\Http\ServerRequest(
        [],
        [],
        'https://campus.example.invalid/portal/api/me/',
        'GET',
    )
);
$trackedOverview = json_decode((string) $trackedOverviewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $trackedOverviewResponse->getStatusCode() !== 200
    || !str_contains($trackedOverviewResponse->getHeaderLine('Cache-Control'), 'no-store')
    || array_keys($trackedOverview) !== ['person', 'students', 'contact']
    || array_keys($trackedOverview['contact']) !== ['preferred_name']
    || ($trackedOverview['person']['id'] ?? null) !== $catalogPerson->id->value
    || str_contains((string) $trackedOverviewResponse->getBody(), 'Fictional private submitted statement')
    || str_contains((string) $trackedOverviewResponse->getBody(), 'encrypted_answers')
) {
    throw new RuntimeException('The applicant home page returned unexpected private data.');
}
if (
    $teachingPost("/sis/applications/", [
    "application_id" => \Domain\Shared\ValueObject\EntityId::generate()->value,
    "person_id" => $catalogPerson->id->value, "program_id" => $sis->program->value, "entry_term_id" => $sis->term->value,
    ])->getStatusCode() !== 403
) {
    throw new RuntimeException("An applicant could bypass the required form through direct entry.");
}
$applicationStatusRequest = new \Qubus\Http\ServerRequest(
    [],
    [],
    'https://campus.example.invalid/portal/api/applications/',
    'GET',
);
$applicationStatusResponse = $app->router->match($applicationStatusRequest);
$applicationStatusBody = (string) $applicationStatusResponse->getBody();
$applicationStatusRows = json_decode($applicationStatusBody, true, flags: JSON_THROW_ON_ERROR);
$trackedOwnerApplications = array_column($applicationStatusRows['items'] ?? [], null, 'id');
if (
    $applicationStatusResponse->getStatusCode() !== 200
    || !str_contains($applicationStatusResponse->getHeaderLine('Cache-Control'), 'private')
    || !str_contains($applicationStatusResponse->getHeaderLine('Cache-Control'), 'no-store')
    || array_keys($applicationStatusRows) !== ['person_id', 'items', 'next_after']
    || $applicationStatusRows['next_after'] !== null
    || ($applicationStatusRows['person_id'] ?? null) !== $catalogPerson->id->value
    || ($trackedOwnerApplications[$trackedApplicationId]['submission_id'] ?? null) !== $trackedSubmission->value
    || str_contains($applicationStatusBody, 'Fictional private submitted statement')
    || str_contains($applicationStatusBody, 'encrypted_answers')
) {
    throw new RuntimeException('Application status refresh did not preserve the private metadata boundary.');
}
$sis->access->actor = $sis->user();
$unrelatedStatusPerson = $sis->legacyPerson($sis->access->actor, 'Fictional', 'Unrelated applicant');
$staleStatus = $app->router->match(
    $applicationStatusRequest->withHeader('X-Profile-Person', $catalogPerson->id->value)
);
if ($staleStatus->getStatusCode() !== 403 || !str_contains($staleStatus->getHeaderLine('Cache-Control'), 'no-store')) {
    throw new RuntimeException('A stale application page could refresh another owner’s metadata.');
}
$unrelatedStatusResponse = $app->router->match($applicationStatusRequest);
$unrelatedStatus = json_decode((string) $unrelatedStatusResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $unrelatedStatusResponse->getStatusCode() !== 200
    || ($unrelatedStatus['items'] ?? null) !== []
    || ($unrelatedStatus['person_id'] ?? null) !== $unrelatedStatusPerson->id->value
) {
    throw new RuntimeException('Application status refresh exposed another applicant\'s metadata.');
}
if ($app->router->match($trackedOwnerRequest)->getStatusCode() !== 403) {
    throw new RuntimeException("Another person could read private application answers.");
}
$sis->access->actor = $originalSubmissionActor;
$sis->access->staff = true;
$sis->access->grants = [];


// Correction authority is independent; history remains readable by ordinary admissions staff.
$sis->access->staff = true;
$correctionApplication = $trackedApplicationId;
$correctionDecisionPath = "/sis/applications/" . $correctionApplication . "/decision/";
$initialCorrectionReview = json_decode((string) $teachingPost($correctionDecisionPath . "review/", [
    "decision" => "accept", "reason" => "Fictional initial acceptance for correction",
])->getBody(), true, flags: JSON_THROW_ON_ERROR);
$initialCorrectionReceipt = $teachingPost($correctionDecisionPath . "commit/", ["review_token" => $initialCorrectionReview["review_token"]]);
if ($initialCorrectionReceipt->getStatusCode() !== 200) {
    throw new RuntimeException("Correction fixture acceptance failed.");
}
$sis->access->staff = false;
$sis->access->grants = ["sis:admissions:manage"];
$correctionData = ["decision" => "reject", "reason" => "Fictional protected outcome correction"];
if ($teachingPost($correctionDecisionPath . "correction/review/", $correctionData)->getStatusCode() !== 403) {
    throw new RuntimeException("Admissions management alone granted correction authority.");
}
$sis->access->grants = ["sis:admissions:manage", "sis:admissions:correct"];
$httpCorrectionResponse = $teachingPost($correctionDecisionPath . "correction/review/", $correctionData);
$httpCorrectionReview = json_decode((string) $httpCorrectionResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($httpCorrectionResponse->getStatusCode() !== 200 || !isset($httpCorrectionReview["review_token"])) {
    throw new RuntimeException("Correction preview did not resolve through the real providers and CSRF pipeline.");
}
$httpCorrectionCommit = $teachingPost($correctionDecisionPath . "correction/commit/", ["review_token" => $httpCorrectionReview["review_token"]]);
if ($httpCorrectionCommit->getStatusCode() !== 200) {
    throw new RuntimeException("Correction confirmation failed through the private HTTP pipeline.");
}
$correctionHistoryRequest = new \Qubus\Http\ServerRequest([], [], "https://campus.example.invalid" . $correctionDecisionPath . "history/", "GET");
$sis->access->grants = ["sis:admissions:manage"];
$httpCorrectionHistoryResponse = $app->router->match($correctionHistoryRequest);
$httpCorrectionHistory = json_decode((string) $httpCorrectionHistoryResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $httpCorrectionHistoryResponse->getStatusCode() !== 200 || ($httpCorrectionHistory["current_status"] ?? null) !== "rejected"
    || array_column($httpCorrectionHistory["items"] ?? [], "kind") !== ["submission", "decision", "correction"]
    || str_contains((string) $httpCorrectionHistoryResponse->getBody(), "Fictional protected outcome correction")
    || $teachingPost($correctionDecisionPath . "history/page/", [])->getStatusCode() !== 200
    || $teachingPost($correctionDecisionPath . "correction/commit/", ["review_token" => $httpCorrectionReview["review_token"]])->getStatusCode() !== 403
) {
    throw new RuntimeException("Curated correction history, paging or current permission checks failed.");
}
$correctionEvents = $sis->sql->rows("sis_history_events");
if (
    $teachingPost($correctionDecisionPath . "commit/", ["review_token" => $initialCorrectionReview["review_token"]])->getStatusCode() !== 200
    || $sis->admissions->application(new \Domain\Shared\ValueObject\EntityId($correctionApplication))->status->value !== "rejected"
    || $sis->sql->rows("sis_history_events") !== $correctionEvents
) {
    throw new RuntimeException("An initial acceptance retry undid a later correction.");
}
$sis->access->staff = true;
$sis->access->grants = [];

unset($correctionEvents);

// Program definitions use the same protected providers, journal and browser pipeline.
$programDetailsBase = "/sis/programs/" . $sis->program->value . "/";
$programDetailsRequest = $get->withUri(new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $programDetailsBase . "details/"));
$programDraftResponse = $app->router->match($programDetailsRequest);
$programDraft = json_decode((string) $programDraftResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
$programAwardResponse = $teachingPost("/sis/catalog/classifications/award/save/", ["code" => "DEGREE", "title" => "Fictional degree", "active" => true]);
$programAward = json_decode((string) $programAwardResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $programDraftResponse->getStatusCode() !== 200 ||
    !str_contains($programDraftResponse->getHeaderLine("Cache-Control"), "no-store") ||
    $programAwardResponse->getStatusCode() !== 200 ||
    $teachingPost($programDetailsBase . "details/", [
        "code" => $programDraft["definition"]["code"], "title" => $programDraft["definition"]["title"],
        "description" => "Fictional published program text", "department_id" => null, "academic_level_id" => null,
        "school_id" => null,
        "field_of_study_id" => null,
        "campus_id" => null,
        "additional_campus_ids" => [],
        "additional_department_ids" => [],
        "award_id" => $programAward["id"],
        "revision" => $programDraft["revision"],
    ])->getStatusCode() !== 200
) {
    throw new RuntimeException("Program details failed to resolve through the private provider/router pipeline.");
}
$programReviewResponse = $teachingPost($programDetailsBase . "publication/review/", ["academic_year_id" => $yearPlan["id"], "reason" => "Fictional program publication approval"]);
$programReview = json_decode((string) $programReviewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $programReviewResponse->getStatusCode() !== 200 || !isset($programReview["review_token"]) ||
    $teachingPost($programDetailsBase . "publication/commit/", ["review_token" => $programReview["review_token"]])->getStatusCode() !== 200 ||
    $teachingPost($programDetailsBase . "publication/commit/", ["review_token" => $programReview["review_token"]])->getStatusCode() !== 200
) {
    throw new RuntimeException("Program publication review, confirmation or retry failed through actual routes.");
}
$programPageResponse = $teachingPost($programDetailsBase . "publication/page/", []);
$programPage = json_decode((string) $programPageResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $programPageResponse->getStatusCode() !== 200 ||
    ($programPage["items"][0]["definition"]["classifications"]["award"]["code"] ?? null) !== "DEGREE" ||
    str_contains((string) $programPageResponse->getBody(), "Fictional program publication approval")
) {
    throw new RuntimeException("Curated program publication history exposed private context or lost its facts.");
}
$sis->access->staff = false;
$sis->access->grants = ["sis:student:read", "sis:registration:manage"];
if (
    $app->router->match($programDetailsRequest)->getStatusCode() !== 403 ||
    $teachingPost($programDetailsBase . "publication/page/", [])->getStatusCode() !== 403 ||
    $teachingPost($programDetailsBase . "publication/review/", ["academic_year_id" => $yearPlan["id"], "reason" => "Denied"])->getStatusCode() !== 403 ||
    $teachingPost($programDetailsBase . "publication/commit/", ["review_token" => $programReview["review_token"]])->getStatusCode() !== 403
) {
    throw new RuntimeException("Student/registration authority exposed program publication management.");
}
$sis->access->staff = true;
$sis->access->grants = [];

// Specialization setup uses catalog authority, program scope and the same private CSRF pipeline.
$sis->access->staff = true;
$specializationBase = '/sis/programs/' . $sis->program->value . '/specializations/';
$specializationSave = [
    'kind' => 'specialization',
    'id' => null,
    'revision' => null,
    'department_id' => null,
    'parent_major_id' => null,
    'additional_department_ids' => [],
    'code' => 'FOCUS.FICTIONAL',
    'title' => 'Fictional specialization',
    'description' => null,
    'active' => true,
];
$specializationResponse = $teachingPost($specializationBase . 'save/', $specializationSave);
$specializationRow = json_decode((string)$specializationResponse->getBody(),true,flags:JSON_THROW_ON_ERROR);
if ($specializationResponse->getStatusCode() !== 200 || ($specializationRow['revision'] ?? null) !== 1) {
    throw new RuntimeException('Specialization setup did not resolve through the provider/router pipeline.');
}
$specializationRequest = $programDetailsRequest->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $specializationBase . $specializationRow['id'] . '/'));
$specializationRead = $app->router->match($specializationRequest);
$specializationPage = $teachingPost($specializationBase . 'page/', ['search'=>'FOCUS.FICTIONAL']);
if ($specializationRead->getStatusCode() !== 200 || !str_contains($specializationRead->getHeaderLine('Cache-Control'),'no-store') ||
    !str_contains((string)$specializationPage->getBody(),'FOCUS.FICTIONAL') ||
    $teachingPost($specializationBase.'save/',array_replace($specializationSave,['id'=>$specializationRow['id'],'revision'=>0]))->getStatusCode() !== 422) {
    throw new RuntimeException('Specialization reads or typed revision validation failed.');
}
$sis->access->staff = false;
$sis->access->grants = ['sis:student:read'];
if ($app->router->match($specializationRequest)->getStatusCode() !== 403 ||
    $teachingPost($specializationBase.'page/',[])->getStatusCode() !== 403 ||
    $teachingPost($specializationBase.'save/',$specializationSave)->getStatusCode() !== 403) {
    throw new RuntimeException('Student authority allowed specialization setup.');
}
$sis->access->staff = true;
$sis->access->grants = [];

// The program may restrict institutional policy; only an explicit policy grant can change the boundary.
$sis->access->staff = false;
$sis->access->grants = ['sis:catalog:manage'];
$policyReadRequest = $specializationRequest->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $specializationBase . 'policy/'));
$policyRead = $app->router->match($policyReadRequest);
$policyData = json_decode((string)$policyRead->getBody(),true,flags:JSON_THROW_ON_ERROR);
$componentPolicy = [
    'revision' => 0,
    'minimum' => 1,
    'maximum' => 1,
    'component_sharing' => 'one_component',
    'kind_limits' => [],
    'component_exclusions' => [],
];
if (
    $policyRead->getStatusCode() !== 200 ||
    ($policyData['effective']['maximum'] ?? null) !== 1 ||
    ($policyData['can_manage_institution'] ?? true) !== false ||
    $teachingPost('/sis/catalog/specialization-policy/', [
        'revision' => 0, 'maximum' => 3, 'default_maximum' => 1,
    ])->getStatusCode() !== 403 ||
    $teachingPost($specializationBase . 'policy/', $componentPolicy)->getStatusCode() !== 200 ||
    $teachingPost($specializationBase . 'policy/', array_replace($componentPolicy, [
        'revision' => 1, 'minimum' => 0, 'maximum' => 2, 'component_sharing' => 'multiple_components',
    ]))->getStatusCode() !== 422
) {
    throw new RuntimeException('Specialization policy authority or inherited boundaries failed.');
}
$sis->access->grants[] = 'sis:catalog:policy';
if (
    $teachingPost('/sis/catalog/specialization-policy/', [
        'revision' => 0, 'maximum' => 3, 'default_maximum' => 1,
    ])->getStatusCode() !== 200 ||
    $teachingPost($specializationBase . 'policy/', array_replace($componentPolicy, [
        'revision' => 1, 'minimum' => 1, 'maximum' => 2, 'component_sharing' => 'multiple_components',
    ]))->getStatusCode() !== 200
) {
    throw new RuntimeException('Explicit specialization policy controls failed through actual routes.');
}
$sis->access->staff = true;
$sis->access->grants = [];

// Student choices use the retained cohort publication through the actual private middleware/providers.
$specializationProgramReview = json_decode(
    (string) $teachingPost($programDetailsBase . 'publication/review/', [
        'academic_year_id' => $yearPlan['id'], 'reason' => 'Fictional specialization choices publication.',
    ])->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR,
);
if ($teachingPost($programDetailsBase . 'publication/commit/', [
    'review_token' => $specializationProgramReview['review_token'],
])->getStatusCode() !== 200) {
    throw new RuntimeException('Specialization publication failed before the student choice fixture.');
}
$specializationPerson = $sis->legacyPerson($sis->user(), 'Fictional', 'Specialization');
$specializationApplication = $sis->legacyApplication(
    $specializationPerson->id,
    $sis->program,
    new \Domain\Shared\ValueObject\EntityId($yearPlan['terms'][0]['id']),
);
$sis->legacyAdmissionDecision($specializationApplication->id, true);
$specializationStudent = $sis->matriculate($specializationApplication->id);
$specializationAssignment = $sis->sql->rows('sis_student_programs', [
    'student_id' => $specializationStudent->id->value,
], 1)[0];
$studentSpecializationBase = '/sis/students/' . $specializationStudent->id->value . '/programs/' .
    $specializationAssignment['id'] . '/specializations/';
$studentSpecializationRequest = $get->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid' . $studentSpecializationBase,
));
$sis->access->staff = false;
$sis->access->grants = ['sis:student:read'];
$studentSpecializationView = $app->router->match($studentSpecializationRequest);
$studentSpecializationData = json_decode((string) $studentSpecializationView->getBody(), true, flags: JSON_THROW_ON_ERROR);
$studentSpecializationDraft = [
    'revision' => $studentSpecializationData['revision'],
    'specialization_ids' => [$specializationRow['id']],
    'reason' => 'Fictional protected specialization reason.',
];
if (
    $studentSpecializationView->getStatusCode() !== 200 ||
    !str_contains($studentSpecializationView->getHeaderLine('Cache-Control'), 'no-store') ||
    $studentSpecializationData['can_manage'] !== false ||
    $teachingPost($studentSpecializationBase . 'review/', $studentSpecializationDraft)->getStatusCode() !== 403
) {
    throw new RuntimeException('Student specialization reads granted assignment authority or allowed caching.');
}
$sis->access->grants[] = 'sis:degree-audit:assign';
$studentSpecializationReviewResponse = $teachingPost($studentSpecializationBase . 'review/', $studentSpecializationDraft);
$studentSpecializationReview = json_decode((string) $studentSpecializationReviewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $studentSpecializationReviewResponse->getStatusCode() !== 200 ||
    $teachingPost($studentSpecializationBase . 'commit/', [
        'review_token' => $studentSpecializationReview['review_token'],
    ])->getStatusCode() !== 200 ||
    $teachingPost($studentSpecializationBase . 'commit/', [
        'review_token' => $studentSpecializationReview['review_token'],
    ])->getStatusCode() !== 200
) {
    throw new RuntimeException('Student specialization review, confirmation or retry failed through actual routes.');
}
$studentSpecializationHistory = $teachingPost($studentSpecializationBase . 'history/', []);
if (
    $studentSpecializationHistory->getStatusCode() !== 200 ||
    str_contains((string) $studentSpecializationHistory->getBody(), 'Fictional protected specialization reason.') ||
    !str_contains((string) $studentSpecializationHistory->getBody(), 'FOCUS.FICTIONAL')
) {
    throw new RuntimeException('Student specialization history exposed protected reasons or lost retained labels.');
}
$sis->access->grants = ['sis:catalog:manage'];
if (
    $app->router->match($studentSpecializationRequest)->getStatusCode() !== 403 ||
    $teachingPost($studentSpecializationBase . 'history/', [])->getStatusCode() !== 403
) {
    throw new RuntimeException('Catalog maintenance bypassed student privacy.');
}
$sis->access->staff = true;
$sis->access->grants = [];

// Public facilities content is deliberately separate from private purposes and academic history.
$publicBooking = $teachingPost('/sis/bookings/', ['room_id' => $roomId,
    'title' => 'PRIVATE public-event fixture purpose', 'slots' => [
        ['starts_at' => '2026-08-25T14:00:00Z', 'ends_at' => '2026-08-25T15:00:00Z'],
    ]]);
$publicBookingId = json_decode((string) $publicBooking->getBody(), true, flags: JSON_THROW_ON_ERROR)['id'];
$publicEventBase = '/sis/bookings/' . $publicBookingId . '/public-event/';
if ($publicBooking->getStatusCode() !== 201
    || $teachingPost('/sis/bookings/' . $publicBookingId . '/approve/', ['version' => 0])->getStatusCode() !== 200) {
    throw new RuntimeException('Public-event fixture booking approval failed.');
}
$publicEventEvents = $sis->sql->rows('sis_history_events');
$publicEventUnverified = $get->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $publicEventBase . 'review/'))
    ->withMethod('POST')->withHeader('Accept', 'application/json')
    ->withParsedBody(['title' => 'Fictional invitation', 'description' => 'Public event details']);
if ($app->router->match($publicEventUnverified)->getStatusCode() !== 403) {
    throw new RuntimeException('Public event review bypassed framework CSRF.');
}
$publicEventReviewResponse = $teachingPost($publicEventBase . 'review/', [
    'title' => 'Fictional public gathering', 'description' => 'Public invitation only.',
]);
$publicEventReview = json_decode((string) $publicEventReviewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($publicEventReviewResponse->getStatusCode() !== 200
    || str_contains((string) $publicEventReviewResponse->getBody(), 'PRIVATE public-event fixture purpose')
    || $publicEventReviewResponse->hasHeader('phpdebugbar-id')
    || $teachingPost($publicEventBase . 'publish/', ['review_token' => $publicEventReview['review_token']])->getStatusCode() !== 200) {
    throw new RuntimeException('Public event publication lost its explicit safe-content review.');
}
$announcementUnverified = $publicEventUnverified->withUri(
    new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $publicEventBase . 'announcement/')
);
if ($app->router->match($announcementUnverified)->getStatusCode() !== 403) {
    throw new RuntimeException('Event announcement preparation bypassed framework CSRF.');
}
$announcementResponse = $teachingPost($publicEventBase . 'announcement/', []);
$announcement = json_decode((string) $announcementResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $announcementResponse->getStatusCode() !== 200 || $announcementResponse->hasHeader('phpdebugbar-id')
    || !str_contains($announcementResponse->getHeaderLine('Cache-Control'), 'no-store')
    || ($announcement['subject'] ?? null) !== 'Fictional public gathering'
    || !str_contains($announcement['body'] ?? '', 'Public invitation only.')
    || str_contains($announcement['body'] ?? '', 'PRIVATE')
) {
    throw new RuntimeException('Event announcement preparation lost its private safe-content response.');
}

// The shared Communications handoff reviews minimal canonical recipients before queuing the exact draft.
$communicationActor = $sis->access->actor;
$communicationPeople = $sis->sql->rows('sis_persons', ['owner_user_id' => $communicationActor->value], 1);
if ($communicationPeople === []) {
    $communicationPerson = $sis->legacyPerson($communicationActor, 'Fictional', 'Recipient')->id->value;
} else {
    $communicationPerson = $communicationPeople[0]['id'];
}
$sis->sql->update(
    'users',
    ['email' => 'reader@example.invalid', 'sign_in_enabled' => 1],
    ['user_id' => $communicationActor->value]
);
$communicationIdentity = $sis->sql->one('sis_person_identifiers', ['person_id' => $communicationPerson]);
$communicationCreated = $teachingPost('/sis/campaigns/', $announcement);
$communicationId = json_decode((string) $communicationCreated->getBody(), true, flags: JSON_THROW_ON_ERROR)['id'];
$communicationBase = '/sis/campaigns/' . $communicationId . '/';
$communicationPayload = ['version' => 0, 'recipients' => [['user_id' => $communicationActor->value]]];
$communicationNoCsrf = $announcementUnverified->withUri(
    new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $communicationBase . 'recipient-review/')
)->withParsedBody($communicationPayload);
if ($app->router->match($communicationNoCsrf)->getStatusCode() !== 403) {
    throw new RuntimeException('Communications review bypassed framework CSRF.');
}
$communicationChoices = $teachingPost(
    '/sis/campaigns/recipients/search/',
    ['search' => $communicationIdentity['institutional_id']]
);
$communicationReview = $teachingPost($communicationBase . 'recipient-review/', $communicationPayload);
$communicationReviewBody = (string) $communicationReview->getBody();
if (
    $communicationChoices->getStatusCode() !== 200 || $communicationReview->getStatusCode() !== 200
    || $communicationReview->hasHeader('phpdebugbar-id')
    || !str_contains($communicationReview->getHeaderLine('Cache-Control'), 'no-store')
    || str_contains($communicationReviewBody, 'reader@example.invalid')
    || !str_contains($communicationReviewBody, $communicationPerson)
    || $teachingPost($communicationBase . 'queue/', ['version' => 1] + $communicationPayload)->getStatusCode() !== 409
    || $teachingPost($communicationBase . 'queue/', $communicationPayload)->getStatusCode() !== 200
) {
    throw new RuntimeException('Communications lost its private, version-checked recipient review.');
}
// Browser confirmation authorizes references only; no SMTP or login-session worker is invoked.
$backgroundSetup = $app->router->match($get->withUri(
    new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $communicationBase . 'delivery-setup/')
));
$backgroundOptions = json_decode((string) $backgroundSetup->getBody(), true, flags: JSON_THROW_ON_ERROR);
$backgroundReview = $teachingPost($communicationBase . 'delivery-review/', [
    'send_at' => $sis->clock->now()->modify('+2 hours')->format('Y-m-d\TH:i'),
    'timezone' => $backgroundOptions['timezone'] ?? null,
]);
$backgroundToken = json_decode((string) $backgroundReview->getBody(), true, flags: JSON_THROW_ON_ERROR)['review_token'] ?? '';
$backgroundNoCsrf = $communicationNoCsrf->withUri(
    new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $communicationBase . 'delivery-confirm/')
)->withParsedBody(['review_token' => $backgroundToken]);
$backgroundConfirmation = $teachingPost($communicationBase . 'delivery-confirm/', ['review_token' => $backgroundToken]);
$backgroundProgress = $app->router->match($get->withUri(
    new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $communicationBase . 'delivery-progress/')
));
$backgroundState = json_decode((string) $backgroundProgress->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($backgroundSetup->getStatusCode() !== 200 || $backgroundSetup->hasHeader('phpdebugbar-id')
    || !str_contains($backgroundSetup->getHeaderLine('Cache-Control'), 'no-store')
    || $backgroundReview->getStatusCode() !== 200 || $backgroundConfirmation->getStatusCode() !== 202
    || $app->router->match($backgroundNoCsrf)->getStatusCode() !== 403
    || $backgroundProgress->getStatusCode() !== 200 || $backgroundProgress->hasHeader('phpdebugbar-id')
    || !str_contains($backgroundProgress->getHeaderLine('Cache-Control'), 'no-store')
    || ($backgroundState['counts']['sent'] ?? null) !== 0 || ($backgroundState['status'] ?? null) !== 'active'
    || ($backgroundState['waiting'] ?? null) !== true
    || ($backgroundState['send_after']['utc'] ?? null) !== $sis->clock->now()->modify('+2 hours')
        ->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z')
    || str_contains((string) $backgroundProgress->getBody(), $backgroundToken)
    || $teachingPost($communicationBase . 'delivery-cancel/', ['version' => $backgroundState['version']])->getStatusCode() !== 200
    || $teachingPost($communicationBase . 'delivery-confirm/', ['review_token' => $backgroundToken])->getStatusCode() !== 202) {
    throw new RuntimeException('Background delivery lost private progress, CSRF or reference-only confirmation.');
}
$backgroundCommand = new \Symfony\Component\Console\Tester\CommandTester($kernel->all()['sis:communications:send']);
if ($backgroundCommand->execute([]) !== 0 || !str_contains($backgroundCommand->getDisplay(), '--apply')
    || $backgroundCommand->execute(['--limit' => '21']) !== 2) {
    throw new RuntimeException('Background delivery command lost its native registration or explicit apply boundary.');
}
// Fictional uncertain transport state exercises administrative review without contacting a mail service.
$reviewDelivery = $sis->sql->one('sis_deliveries', ['campaign_id' => $communicationId]);
$sis->sql->update('sis_deliveries', ['status' => 'needs_review', 'version' => 2], ['id' => $reviewDelivery['id']]);
$deliveryDecisionPath = $communicationBase . 'deliveries/' . $reviewDelivery['id'];
$decisionPayload = ['decision' => 'closed', 'reason' => 'Fictional delivery review reason.'];
$deliveryDecisionGet = $get->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid' . $deliveryDecisionPath . '/review/'
));
$decisionNoCsrf = $communicationNoCsrf->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid' . $deliveryDecisionPath . '/review/'
))->withParsedBody($decisionPayload);
$sis->access->staff = false;
$sis->access->grants = ['sis:communications:manage', 'sis:person:manage'];
if ($app->router->match($deliveryDecisionGet)->getStatusCode() !== 403
    || $teachingPost($deliveryDecisionPath . '/review/', $decisionPayload)->getStatusCode() !== 403) {
    throw new RuntimeException('Campaign ownership granted delivery administration.');
}
$sis->access->staff = true;
$sis->access->grants = [];
$deliveryDecisionReview = $teachingPost($deliveryDecisionPath . '/review/', $decisionPayload);
$deliveryDecisionBody = json_decode((string) $deliveryDecisionReview->getBody(), true, flags: JSON_THROW_ON_ERROR);
$deliveryDecisionToken = $deliveryDecisionBody['review_token'] ?? '';
$decisionConfirmPayload = ['review_token' => $deliveryDecisionToken];
$decisionConfirmNoCsrf = $decisionNoCsrf->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid' . $deliveryDecisionPath . '/confirm/'
))->withParsedBody($decisionConfirmPayload);
$decisionConfirmed = $teachingPost($deliveryDecisionPath . '/confirm/', $decisionConfirmPayload);
$decisionRead = $app->router->match($deliveryDecisionGet);
$deliveryList = $teachingPost('/sis/ui/context/deliveries/' . $communicationId . '/', []);
if ($deliveryDecisionReview->getStatusCode() !== 200 || $decisionConfirmed->getStatusCode() !== 200
    || $app->router->match($decisionNoCsrf)->getStatusCode() !== 403
    || $app->router->match($decisionConfirmNoCsrf)->getStatusCode() !== 403
    || $decisionRead->getStatusCode() !== 200 || $decisionRead->hasHeader('phpdebugbar-id')
    || !str_contains($decisionRead->getHeaderLine('Cache-Control'), 'no-store')
    || str_contains((string) $decisionRead->getBody(), $deliveryDecisionToken)
    || str_contains((string) $deliveryList->getBody(), 'encrypted_resolution')
    || str_contains((string) $deliveryList->getBody(), 'Fictional delivery review reason.')
    || $sis->sql->one('sis_deliveries', ['id' => $reviewDelivery['id']])['status'] !== 'needs_review'
    || $teachingPost($deliveryDecisionPath . '/confirm/', $decisionConfirmPayload)->getStatusCode() !== 200) {
    throw new RuntimeException('Delivery decisions lost privacy, CSRF, retained transport facts or safe repeat handling.');
}
// Reusable compositions share the same private, CSRF-protected campaign boundary.
$templateCreated = $teachingPost('/sis/campaigns/templates/create/', $announcement);
$templateId = json_decode((string) $templateCreated->getBody(), true, flags: JSON_THROW_ON_ERROR)['id'];
$templateBase = '/sis/campaigns/' . $templateId . '/template/';
$templateNoCsrf = $communicationNoCsrf->withUri(
    new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $templateBase . 'draft/')
)->withParsedBody(['version' => 0]);
$templatePage = $teachingPost('/sis/campaigns/templates/page/', ['scope' => 'mine']);
if (
    $templateCreated->getStatusCode() !== 201 || $templatePage->getStatusCode() !== 200
    || $templatePage->hasHeader('phpdebugbar-id')
    || !str_contains($templatePage->getHeaderLine('Cache-Control'), 'no-store')
    || str_contains((string) $templatePage->getBody(), 'Public invitation only.')
    || $app->router->match($templateNoCsrf)->getStatusCode() !== 403
    || $teachingPost($templateBase . 'draft/', ['version' => 0])->getStatusCode() !== 201
    || $teachingPost($templateBase . 'status/', ['version' => 0, 'retired' => true])->getStatusCode() !== 200
    || $teachingPost($templateBase . 'draft/', ['version' => 1])->getStatusCode() !== 409
    || $teachingPost($templateBase . 'status/', ['version' => 1, 'retired' => false])->getStatusCode() !== 200
) {
    throw new RuntimeException('Reusable templates lost private responses, CSRF or lifecycle checks.');
}
if ($teachingPost($templateBase . 'review/', ['version' => 2, 'action' => 'submit'])->getStatusCode() !== 200) {
    throw new RuntimeException('Template submission failed.');
}
$templateApprovalPayload = ['version' => 3, 'action' => 'approve'];
$templateApprovalNoCsrf = $templateNoCsrf->withUri(
    new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $templateBase . 'review/')
)->withParsedBody($templateApprovalPayload);
$sis->access->staff = false;
$sis->access->grants = ['sis:communications:manage'];
if (
    $teachingPost($templateBase . 'review/', $templateApprovalPayload)->getStatusCode() !== 403
    || $teachingPost('/sis/campaigns/templates/page/', ['scope' => 'review'])->getStatusCode() !== 403
    || $app->router->match($templateApprovalNoCsrf)->getStatusCode() !== 403
) {
    throw new RuntimeException('Template ownership bypassed review authority or CSRF.');
}
$sis->access->staff = true;
$institutionalApproval = $teachingPost($templateBase . 'review/', $templateApprovalPayload);
$institutionalTemplates = $teachingPost('/sis/campaigns/templates/page/', ['scope' => 'institutional']);
if (
    $institutionalApproval->getStatusCode() !== 200 || $institutionalTemplates->getStatusCode() !== 200
    || $institutionalTemplates->hasHeader('phpdebugbar-id')
    || !str_contains($institutionalTemplates->getHeaderLine('Cache-Control'), 'no-store')
    || str_contains((string) $institutionalTemplates->getBody(), 'Public invitation only.')
) {
    throw new RuntimeException('Institutional template approval lost private, minimized responses.');
}
$sis->access->staff = false;
$sis->access->grants = ['sis:communications:manage'];
if (
    $teachingPost('/sis/campaigns/recipients/search/', ['search' => 'Fictional'])->getStatusCode() !== 403
    || $teachingPost($communicationBase . 'recipient-review/', $communicationPayload)->getStatusCode() !== 403
    || $app->router->match($get->withUri(new \Laminas\Diactoros\Uri(
        'https://campus.example.invalid' . $communicationBase . 'delivery-setup/'
    )))->getStatusCode() !== 403
) {
    throw new RuntimeException('Communications bypassed person-directory authority.');
}
$sis->access->staff = false;
$sis->access->grants = ['sis:scheduling:manage', 'sis:portal:manage'];
if ($teachingPost($publicEventBase . 'announcement/', [])->getStatusCode() !== 403) {
    throw new RuntimeException('Event announcement preparation bypassed Communications authority.');
}
$sis->access->grants = [];
$publicCalendarRequest = $get->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid/portal/api/events/'))
    ->withQueryParams(['date' => '2026-08-25', 'view' => 'week']);
$publicCalendarResponse = $app->router->match($publicCalendarRequest);
$publicCalendarBody = (string) $publicCalendarResponse->getBody();
if ($publicCalendarResponse->getStatusCode() !== 200 || $publicCalendarResponse->hasHeader('phpdebugbar-id')
    || !str_contains($publicCalendarResponse->getHeaderLine('Cache-Control'), 'no-store')
    || !str_contains($publicCalendarBody, 'Fictional public gathering')
    || str_contains($publicCalendarBody, 'PRIVATE public-event fixture purpose')
    || str_contains($publicCalendarBody, $publicBookingId)
    || $teachingPost($publicEventBase . 'setup/', [])->getStatusCode() !== 403
    || $sis->sql->rows('sis_history_events') !== $publicEventEvents) {
    throw new RuntimeException('Guest calendar reads exposed private facilities data or academic decisions.');
}
$sis->access->staff = true;
$sis->access->grants = [];

// A standalone online invitation shares the same protected staff workflow and safe guest read.
$virtualBookingsBefore = $sis->sql->rows('sis_bookings');
if ($teachingPost('/sis/bookings/', ['title' => 'Missing location choice',
    'slots' => [['starts_at' => '2026-08-25T16:00:00Z', 'ends_at' => '2026-08-25T17:00:00Z']],
])->getStatusCode() !== 422 || $sis->sql->rows('sis_bookings') !== $virtualBookingsBefore) {
    throw new RuntimeException('An omitted location became an unintended online booking.');
}
$virtualBookingResponse = $teachingPost('/sis/bookings/', ['room_id' => null,
    'title' => 'PRIVATE fictional online joining instructions',
    'slots' => [['starts_at' => '2026-08-25T16:00:00Z', 'ends_at' => '2026-08-25T17:00:00Z']]]);
$virtualBookingId = json_decode((string) $virtualBookingResponse->getBody(), true, flags: JSON_THROW_ON_ERROR)['id'];
$virtualBase = '/sis/bookings/' . $virtualBookingId;
if ($virtualBookingResponse->getStatusCode() !== 201
    || $teachingPost($virtualBase . '/approve/', ['version' => 0])->getStatusCode() !== 200) {
    throw new RuntimeException('Standalone online booking did not use the existing approval boundary.');
}
$virtualReviewResponse = $teachingPost($virtualBase . '/public-event/review/', [
    'title' => 'Fictional virtual gathering', 'description' => 'A public online invitation.',
]);
$virtualReview = json_decode((string) $virtualReviewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($virtualReviewResponse->getStatusCode() !== 200 || ($virtualReview['preview']['room_label'] ?? null) !== 'Online event'
    || $teachingPost($virtualBase . '/public-event/publish/', [
        'review_token' => $virtualReview['review_token'],
    ])->getStatusCode() !== 200) {
    throw new RuntimeException('Virtual public publication failed its existing reviewed workflow.');
}
$sis->access->staff = false;
$virtualPublic = $app->router->match($publicCalendarRequest);
if ($virtualPublic->getStatusCode() !== 200 || $virtualPublic->hasHeader('phpdebugbar-id')
    || !str_contains($virtualPublic->getHeaderLine('Cache-Control'), 'no-store')
    || !str_contains((string) $virtualPublic->getBody(), 'Fictional virtual gathering')
    || str_contains((string) $virtualPublic->getBody(), 'PRIVATE fictional online joining instructions')
    || str_contains((string) $virtualPublic->getBody(), $virtualBookingId)) {
    throw new RuntimeException('Guest virtual event reads lost the public/private boundary.');
}
$sis->access->staff = true;
$virtualRecord = $sis->sql->one('sis_booking_slots', ['booking_id' => $virtualBookingId]);
if ($teachingPost($virtualBase . '/occurrences/' . $virtualRecord['id'] . '/cancel/', [
    'version' => 1,
])->getStatusCode() !== 200 || str_contains((string) $app->router->match($publicCalendarRequest)->getBody(),
    'Fictional virtual gathering') || $sis->sql->rows('sis_history_events') !== $publicEventEvents) {
    throw new RuntimeException('Cancelling a virtual occurrence left public times or changed academic history.');
}

// Requester updates are private reads with separate, version-checked acknowledgement state.
$bookingUpdatesOwner = $sis->access->actor;
$bookingUpdatesService = $app->make(\Domain\Scheduling\Service\BookingService::class);
$bookingUpdate = $bookingUpdatesService->request(null, 'Fictional requester update', [
    new \Domain\Scheduling\TimeSlot(new DateTimeImmutable('2026-08-28T09:00:00-07:00'),
        new DateTimeImmutable('2026-08-28T10:00:00-07:00')),
]);
$sis->access->actor = $sis->user();
$bookingUpdatesService->approve($bookingUpdate->id, 0);
$bookingUpdatePath = '/portal/api/booking-updates/' . $bookingUpdate->id->value;
$otherRequester = $app->router->match($get->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid' . $bookingUpdatePath . '/'
)));
if ($otherRequester->getStatusCode() !== 404) {
    throw new RuntimeException('A scheduler bypassed the requester-only update boundary.');
}
$sis->access->actor = $bookingUpdatesOwner;
$sis->access->staff = false;
$sis->access->grants = [];
$ownerUpdates = $teachingPost('/portal/api/booking-updates/page/', ['unread_only' => true]);
$ownerUpdate = $app->router->match($get->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid' . $bookingUpdatePath . '/'
)));
$ownerDetail = json_decode((string) $ownerUpdate->getBody(), true, flags: JSON_THROW_ON_ERROR);
$ownerReadNoCsrf = $communicationNoCsrf->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid' . $bookingUpdatePath . '/read/'
))->withParsedBody(['version' => 1]);
if ($ownerUpdates->getStatusCode() !== 200 || $ownerUpdate->getStatusCode() !== 200
    || ($ownerDetail['unread'] ?? null) !== true || $ownerUpdate->hasHeader('phpdebugbar-id')
    || !str_contains($ownerUpdate->getHeaderLine('Cache-Control'), 'no-store')
    || $app->router->match($ownerReadNoCsrf)->getStatusCode() !== 403
    || $teachingPost($bookingUpdatePath . '/read/', ['version' => 1])->getStatusCode() !== 200
    || $teachingPost($bookingUpdatePath . '/read/', ['version' => 1])->getStatusCode() !== 200
    || $sis->sql->one('sis_bookings', ['id' => $bookingUpdate->id->value])['version'] !== 1
    || $sis->sql->rows('sis_history_events') !== $publicEventEvents) {
    throw new RuntimeException('Requester updates lost owner access, CSRF, privacy or independent read tracking.');
}

unset($publicEventEvents);

// Course import uses one reviewed workflow with the native provider, CSRF and private response boundary.
$sis->access->staff = false;
$sis->access->grants = ['sis:import:manage'];
$courseImportSubject = new \Domain\Catalog\ValueObject\SubjectSnapshot(
    \Domain\Shared\ValueObject\EntityId::generate(),
    'IMP.SUBJ',
    'Fictional import subject'
);
new \Infrastructure\Persistence\Repository\SqlSubjectRepository($sis->sql)->save($courseImportSubject, true, true);
foreach (\Domain\Catalog\Enum\ClassificationKind::courseKinds() as $courseImportKind) {
    new \Infrastructure\Persistence\Repository\SqlClassificationRepository($sis->sql)->save(
        $courseImportKind,
        new \Domain\Catalog\ValueObject\ClassificationSnapshot(
            \Domain\Shared\ValueObject\EntityId::generate(),
            'IMP.' . strtoupper($courseImportKind->value),
            'Fictional ' . $courseImportKind->value
        ),
        true,
        true
    );
}
$courseImportCsv = "External ID,Code,Title,Credits,Subject code,Department code,Academic level code,Course level code\n"
. "native-import,IMPORT.NATIVE,Fictional imported draft,3.125,IMP.SUBJ,"
. "IMP.DEPARTMENT,IMP.ACADEMIC_LEVEL,IMP.COURSE_LEVEL\n";
$courseImportPayload = ['source' => 'native-import', 'csv' => $courseImportCsv,
    'mapping' => ['external_id' => 0, 'code' => 1, 'title' => 2, 'credits' => 3, 'subject_code' => 4,
        'department_code' => 5, 'academic_level_code' => 6, 'course_level_code' => 7], 'choices' => []];
$courseImportEvents = $sis->sql->rows('sis_history_events');
$courseImportNoCsrf = $communicationNoCsrf->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid/sis/imports/preview/'
))->withParsedBody($courseImportPayload);
if ($app->router->match($courseImportNoCsrf)->getStatusCode() !== 403) {
    throw new RuntimeException('Import review lost browser CSRF protection.');
}
$courseImportReview = $teachingPost('/sis/imports/preview/', $courseImportPayload);
$courseImportBody = json_decode((string) $courseImportReview->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $courseImportReview->getStatusCode() !== 200 || !($courseImportBody['ready'] ?? false)
    || !is_string($courseImportBody['review_token'] ?? null) || $courseImportReview->hasHeader('phpdebugbar-id')
    || !str_contains($courseImportReview->getHeaderLine('Cache-Control'), 'no-store')
) {
    throw new RuntimeException('The private course-import review did not boot.');
}
// A browser confirmation queues work; the server worker rechecks the fictional enabled actor.
$sis->registrationService();
$sis->sql->update(
    'users',
    ['token' => 'fictional-worker-token', 'password' => 'fictional-test-hash'],
    ['user_id' => $sis->access->actor->value]
);
$importPermission = $sis->sql->one('sis_access_permissions', ['name' => 'sis:import:manage']);
new \Infrastructure\Persistence\Repository\SqlAccessRepository($sis->sql)->assign(
    \Domain\Access\Enum\GrantKind::UserPermission,
    $sis->access->actor,
    new \Domain\Shared\ValueObject\EntityId($importPermission['id']),
    true
);
$courseImportPayload['review_token'] = $courseImportBody['review_token'];
$courseImportSaved = $teachingPost('/sis/imports/commit/', $courseImportPayload);
$courseImportAgain = $teachingPost('/sis/imports/commit/', $courseImportPayload);
$courseImportQueued = json_decode((string) $courseImportSaved->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $courseImportSaved->getStatusCode() !== 200 || $courseImportAgain->getStatusCode() !== 200
    || (string) $courseImportSaved->getBody() !== (string) $courseImportAgain->getBody()
    || $courseImportQueued['state'] !== 'queued'
    || $sis->sql->rows('sis_courses', ['code' => 'IMPORT.NATIVE']) !== []
    || $sis->sql->rows('sis_history_events') !== $courseImportEvents
) {
    throw new RuntimeException('Import confirmation lost its draft, original receipt or historical boundary.');
}
if (
    $app->make(\Domain\Import\Service\ImportWorker::class)->runOne() !== 'completed'
    || (int) $sis->sql->one('sis_courses', ['code' => 'IMPORT.NATIVE'])['active'] !== 0
    || $sis->sql->rows('sis_history_events') !== $courseImportEvents
) {
    throw new RuntimeException('The server import worker lost the reviewed draft or history boundary.');
}
$courseImportedId = $sis->sql->one('sis_courses', ['code' => 'IMPORT.NATIVE'])['id'];
if (
    $sis->sql->one('sis_course_subjects', ['id' => $courseImportedId])['subject_id']
    !== $courseImportSubject->id->value
    || $sis->sql->one('sis_course_classifications', ['id' => $courseImportedId])['academic_level_id'] === null
) {
    throw new RuntimeException('Import confirmation did not retain the reviewed draft classifications.');
}
$sis->access->grants = [];
if (
    $teachingPost('/sis/imports/preview/', $courseImportPayload)->getStatusCode() !== 403
    || $teachingPost('/sis/imports/commit/', $courseImportPayload)->getStatusCode() !== 403
) {
    throw new RuntimeException('Import review or an accepted receipt bypassed current permission.');
}

unset($courseImportEvents);

// Account commands retain trusted attribution, current positions, private responses and CSRF.
$sis->access->staff = true;
$sis->access->grants = [];
$financeNativeStudent = $sis->student();
$financeNativeOpened = $teachingPost('/sis/accounts/', [
    'student_id' => $financeNativeStudent->id->value, 'term_id' => $sis->term->value, 'currency' => 'USD',
]);
if ($financeNativeOpened->getStatusCode() !== 201) {
    throw new RuntimeException('An attributed account could not be opened through the native provider.');
}
$financeNativeId = json_decode((string) $financeNativeOpened->getBody(), true, flags: JSON_THROW_ON_ERROR)['id'];
$financeNativePath = '/sis/accounts/' . $financeNativeId;
$financeNativeOperation = \Domain\Shared\ValueObject\EntityId::generate()->value;
$financeNativePayload = ['operation_id' => $financeNativeOperation, 'type' => 'payment',
    'amount_minor' => '1250', 'currency' => 'USD', 'position' => 1,
    'reason' => 'Fictional private payment reason.', 'actor_id' => $sis->user()->value];
$financeNativeBefore = $sis->sql->rows('sis_history_events');
$financeNativeMissing = $financeNativePayload;
unset($financeNativeMissing['reason']);
if (
    $teachingPost($financeNativePath . '/entries/', $financeNativeMissing)->getStatusCode() !== 422
    || $sis->sql->rows('sis_history_events') !== $financeNativeBefore
) {
    throw new RuntimeException('A financial posting without a reason changed history.');
}
$financeNativePosted = $teachingPost($financeNativePath . '/entries/', $financeNativePayload);
$financeNativeRead = $app->router->match($get->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid' . $financeNativePath . '/'
)));
$financeNativeBody = json_decode((string) $financeNativeRead->getBody(), true, flags: JSON_THROW_ON_ERROR);
$financeNativeHistory = \EventStoreFixture::history($sis->connection->queryBuilder())->page(
    new \Domain\Shared\EventSourcing\StreamReference(
        new \Domain\Finance\ValueObject\AccountId($financeNativeId),
        'student_account'
    )
)->events;
if (
    $financeNativePosted->getStatusCode() !== 200 || ($financeNativeBody['position'] ?? null) !== 2
    || $financeNativeHistory[1]->context->actor->value !== $sis->access->actor->value
    || $financeNativePosted->hasHeader('phpdebugbar-id')
    || !str_contains($financeNativePosted->getHeaderLine('Cache-Control'), 'no-store')
) {
    throw new RuntimeException('A financial posting lost its private response or expected stream position.');
}
$financeNativeEvents = $sis->sql->rows('sis_history_events');
$financeNativeStale = $financeNativePayload;
$financeNativeStale['operation_id'] = \Domain\Shared\ValueObject\EntityId::generate()->value;
if (
    $teachingPost($financeNativePath . '/entries/', $financeNativeStale)->getStatusCode() !== 409
    || $sis->sql->rows('sis_history_events') !== $financeNativeEvents
) {
    throw new RuntimeException('A stale financial form changed the account.');
}
$financeNativeReverse = $teachingPost($financeNativePath . '/entries/' . $financeNativeOperation . '/reverse/', [
    'position' => 2, 'reason' => 'Fictional private reversal reason.',
]);
$financeNativeRetry = $teachingPost($financeNativePath . '/entries/', $financeNativePayload);
if (
    $financeNativeReverse->getStatusCode() !== 200 || $financeNativeRetry->getStatusCode() !== 200
    || json_decode((string) $financeNativeRetry->getBody(), true)['status'] !== 'already_recorded'
) {
    throw new RuntimeException('Financial reversal or original-result retry did not resolve through the provider.');
}
$sis->access->staff = false;
$sis->access->grants = ['sis:finance:read'];
if ($teachingPost($financeNativePath . '/entries/', $financeNativePayload)->getStatusCode() !== 403) {
    throw new RuntimeException('Financial read access allowed a posting retry.');
}

unset($financeNativeBefore, $financeNativeEvents);

// Billing and ledger commands use the native providers, private responses and existing CSRF middleware.
$sis->access->staff = true;
$sis->access->grants = [];
$financeDefinitionRuleId = \Domain\Shared\ValueObject\EntityId::generate()->value;
$financeDefinitionRulePayload = ['operation_id' => $financeDefinitionRuleId, 'term_id' => $sis->term->value,
    'name' => 'Native fictional fee', 'kind' => 'fee', 'amount_minor' => 250, 'currency' => 'USD',
    'reason' => 'Native private fee reason.'];
$financeDefinitionRule = $teachingPost('/sis/billing-rules/', $financeDefinitionRulePayload);
if (
    $financeDefinitionRule->getStatusCode() !== 201
    || json_decode((string) $financeDefinitionRule->getBody(), true)['id'] !== $financeDefinitionRuleId
) {
    throw new RuntimeException('A native billing-rule creation lost its stable identity.');
}
$financeDefinitionRulePath = '/sis/billing-rules/' . $financeDefinitionRuleId;
$financeDefinitionBefore = $sis->sql->rows('sis_history_events');
if (
    $teachingPost(
        $financeDefinitionRulePath . '/retire/',
        ['position' => 2, 'reason' => 'Stale.']
    )->getStatusCode() !== 409
    || $sis->sql->rows('sis_history_events') !== $financeDefinitionBefore
) {
    throw new RuntimeException('A native stale rule retirement changed history.');
}
$financeDefinitionRetire = $teachingPost($financeDefinitionRulePath . '/retire/', [
    'position' => 1, 'reason' => 'Native private retirement reason.',
]);
$financeDefinitionBefore = $sis->sql->rows('sis_history_events');
$financeDefinitionRetry = $teachingPost('/sis/billing-rules/', $financeDefinitionRulePayload);
$financeDefinitionRead = $app->router->match($get->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid' . $financeDefinitionRulePath . '/'
)));
$financeDefinitionBody = json_decode((string) $financeDefinitionRead->getBody(), true);
if (
    $financeDefinitionRetire->getStatusCode() !== 200 || $financeDefinitionRetry->getStatusCode() !== 201
    || $sis->sql->rows('sis_history_events') !== $financeDefinitionBefore
    || ($financeDefinitionBody['position'] ?? null) !== 2 || !($financeDefinitionBody['retired'] ?? false)
    || $financeDefinitionRead->hasHeader('phpdebugbar-id')
    || !str_contains($financeDefinitionRead->getHeaderLine('Cache-Control'), 'no-store')
    || str_contains((string) $financeDefinitionRead->getBody(), 'Native private')
) {
    throw new RuntimeException('Native billing-rule reads or retries changed history or disclosed protected context.');
}
$financeDefinitionLines = [];
foreach ([['NATIVE.AR', 100], ['NATIVE.REV', -100]] as [$code, $minor]) {
    $response = $teachingPost('/sis/ledger-accounts/', ['code' => $code, 'title' => 'Native fictional account',
        'currency' => 'USD']);
    if ($response->getStatusCode() !== 201) {
        throw new RuntimeException('A native ledger account could not be added.');
    }
    $financeDefinitionLines[] = ['account_id' => json_decode((string) $response->getBody(), true)['id'],
        'amount_minor' => $minor];
}
$financeDefinitionJournalId = \Domain\Shared\ValueObject\EntityId::generate()->value;
$financeDefinitionJournalPayload = ['operation_id' => $financeDefinitionJournalId, 'reference' => 'NATIVE.FICT.1',
    'posted_on' => '2026-08-01', 'currency' => 'USD', 'lines' => $financeDefinitionLines,
    'reason' => 'Native private journal reason.'];
$financeDefinitionMissing = $financeDefinitionJournalPayload;
unset($financeDefinitionMissing['reason']);
$financeDefinitionBefore = $sis->sql->rows('sis_history_events');
if (
    $teachingPost('/sis/journals/', $financeDefinitionMissing)->getStatusCode() !== 422
    || $sis->sql->rows('sis_history_events') !== $financeDefinitionBefore
) {
    throw new RuntimeException('A native journal without a reason changed history.');
}
$financeDefinitionJournal = $teachingPost('/sis/journals/', $financeDefinitionJournalPayload);
if (
    $financeDefinitionJournal->getStatusCode() !== 201
    || json_decode((string) $financeDefinitionJournal->getBody(), true)['id'] !== $financeDefinitionJournalId
) {
    throw new RuntimeException('A native journal lost its stable creation identity.');
}
$financeDefinitionJournalPath = '/sis/journals/' . $financeDefinitionJournalId;
$financeDefinitionBefore = $sis->sql->rows('sis_history_events');
if (
    $teachingPost(
        $financeDefinitionJournalPath . '/reverse/',
        ['position' => 2, 'reason' => 'Stale.']
    )->getStatusCode() !== 409
    || $sis->sql->rows('sis_history_events') !== $financeDefinitionBefore
) {
    throw new RuntimeException('A native stale journal reversal changed history.');
}
$financeDefinitionReverse = $teachingPost($financeDefinitionJournalPath . '/reverse/', [
    'position' => 1, 'reason' => 'Native private reversal reason.',
]);
$financeDefinitionBefore = $sis->sql->rows('sis_history_events');
$financeDefinitionRetry = $teachingPost('/sis/journals/', $financeDefinitionJournalPayload);
$financeDefinitionRead = $app->router->match($get->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid' . $financeDefinitionJournalPath . '/'
)));
$financeDefinitionBody = json_decode((string) $financeDefinitionRead->getBody(), true);
if (
    $financeDefinitionReverse->getStatusCode() !== 200 || $financeDefinitionRetry->getStatusCode() !== 201
    || $sis->sql->rows('sis_history_events') !== $financeDefinitionBefore
    || ($financeDefinitionBody['position'] ?? null) !== 2 || !($financeDefinitionBody['reversed'] ?? false)
    || $financeDefinitionRead->hasHeader('phpdebugbar-id')
    || !str_contains($financeDefinitionRead->getHeaderLine('Cache-Control'), 'no-store')
    || str_contains((string) $financeDefinitionRead->getBody(), 'Native private')
) {
    throw new RuntimeException('Native journal reads or retries changed history or disclosed protected context.');
}
$sis->access->staff = false;
$sis->access->grants = ['sis:finance:read'];
if (
    $teachingPost('/sis/journals/', $financeDefinitionJournalPayload)->getStatusCode() !== 403
    || $teachingPost('/sis/billing-rules/', $financeDefinitionRulePayload)->getStatusCode() !== 403
) {
    throw new RuntimeException('A native financial creation retry bypassed current posting authority.');
}

unset($financeDefinitionBefore);

// The enriched financial directory remains a private, CSRF-protected, read-only query.
$sis->access->staff = true;
$sis->access->grants = [];
$billingDirectoryBefore = EventStoreFixture::historyDigest($sis->sql);
$billingDirectoryResponse = $teachingPost('/sis/ui/data/billing/', ['search' => 'Native fictional fee', 'after' => '']);
$billingDirectoryBody = json_decode((string) $billingDirectoryResponse->getBody(), true);
$billingDirectoryRow = $billingDirectoryBody['items'][0] ?? [];
if (
    $billingDirectoryResponse->getStatusCode() !== 200
    || ($billingDirectoryRow['name'] ?? null) !== 'Native fictional fee'
    || ($billingDirectoryRow['status'] ?? null) !== 'Retired'
    || ($billingDirectoryRow['amount_decimal'] ?? null) !== '2.50'
    || ($billingDirectoryRow['program_label'] ?? null) !== 'All programs'
    || $billingDirectoryResponse->hasHeader('phpdebugbar-id')
    || !str_contains($billingDirectoryResponse->getHeaderLine('Cache-Control'), 'no-store')
    || str_contains((string) $billingDirectoryResponse->getBody(), 'Native private')
    || $billingDirectoryBefore !== EventStoreFixture::historyDigest($sis->sql)
) {
    throw new RuntimeException('Billing lookup lost labels, privacy, read-only behavior or native provider wiring.');
}
$sis->access->staff = false;
$sis->access->grants = ['admin:dashboard'];
if ($teachingPost('/sis/ui/data/billing/', ['search' => '', 'after' => ''])->getStatusCode() !== 403) {
    throw new RuntimeException('The financial directory bypassed its independent read permission.');
}

// Term billing requires a private, actor-owned review before any selected student is charged.
$sis->access->staff = true;
$sis->access->grants = [];
$billingReviewStudent = $sis->student();
$billingReviewRule = $teachingPost('/sis/billing-rules/', [
    'operation_id' => \Domain\Shared\ValueObject\EntityId::generate()->value,
    'term_id' => $sis->term->value, 'name' => 'Native reviewed fee', 'kind' => 'fee',
    'amount_minor' => 150, 'currency' => 'USD', 'reason' => 'Native private reviewed fee reason.',
]);
if ($billingReviewRule->getStatusCode() !== 201) {
    throw new RuntimeException('The native reviewed fee could not be defined.');
}
$billingReviewPayload = ['term_id' => $sis->term->value,
    'students' => [['student_id' => $billingReviewStudent->id->value]],
    'reason' => 'Native private billing batch reason.'];
$billingReviewBefore = $sis->sql->rows('sis_history_events');
$billingReviewResponse = $teachingPost('/sis/billing-batches/review/', $billingReviewPayload);
$billingReviewBody = json_decode((string) $billingReviewResponse->getBody(), true);
if (
    $billingReviewResponse->getStatusCode() !== 200
    || ($billingReviewBody['new_charges'] ?? null) !== 1
    || ($billingReviewBody['students'][0]['balance_after_minor'] ?? null) !== 150
    || !is_string($billingReviewBody['review_token'] ?? null)
    || $billingReviewResponse->hasHeader('phpdebugbar-id')
    || !str_contains($billingReviewResponse->getHeaderLine('Cache-Control'), 'no-store')
    || str_contains((string) $billingReviewResponse->getBody(), 'Native private')
    || $billingReviewBefore !== $sis->sql->rows('sis_history_events')
) {
    throw new RuntimeException('Native billing review lost source facts, privacy or read-only behavior.');
}
if (
    $teachingPost('/sis/billing-batches/', $billingReviewPayload)->getStatusCode() !== 422
    || $sis->sql->rows('sis_history_events') !== $billingReviewBefore
) {
    throw new RuntimeException('An unreviewed native billing batch changed financial history.');
}
$billingReviewConfirmation = ['review_token' => $billingReviewBody['review_token']];
$billingReviewResult = $teachingPost('/sis/billing-batches/', $billingReviewConfirmation);
$billingReviewResultBody = json_decode((string) $billingReviewResult->getBody(), true);
if (
    $billingReviewResult->getStatusCode() !== 200 || ($billingReviewResultBody['posted'] ?? null) !== 1
    || ($billingReviewResultBody['accounts_created'] ?? null) !== 1
    || $billingReviewResult->hasHeader('phpdebugbar-id')
    || !str_contains($billingReviewResult->getHeaderLine('Cache-Control'), 'no-store')
) {
    throw new RuntimeException('The native reviewed billing confirmation lost its result or private headers.');
}
$billingReviewBefore = $sis->sql->rows('sis_history_events');
$billingReviewRetry = $teachingPost('/sis/billing-batches/', $billingReviewConfirmation);
if (
    $billingReviewRetry->getStatusCode() !== 200
    || json_decode((string) $billingReviewRetry->getBody(), true) !== $billingReviewResultBody
    || $sis->sql->rows('sis_history_events') !== $billingReviewBefore
    || str_contains(json_encode($sis->sql->rows('sis_billing_batches')), 'Native private')
) {
    throw new RuntimeException('A native billing retry changed charges or disclosed protected receipt data.');
}
$billingReviewStale = $teachingPost('/sis/billing-batches/review/', $billingReviewPayload);
$billingReviewStaleBody = json_decode((string) $billingReviewStale->getBody(), true);
$billingReviewAccount = new \Domain\Finance\ValueObject\AccountId($billingReviewResultBody['students'][0]['account_id']);
$sis->finance()->post(
    $billingReviewAccount,
    \Domain\Shared\ValueObject\EntityId::generate(),
    \Domain\Finance\Enum\EntryType::Payment,
    new \Domain\Finance\ValueObject\Money(50, 'USD'),
    $sis->accounts->get($billingReviewAccount)->playhead(),
    'Native fictional later payment.'
);
$billingReviewBefore = $sis->sql->rows('sis_history_events');
if (
    $teachingPost('/sis/billing-batches/', ['review_token' => $billingReviewStaleBody['review_token']])->getStatusCode() !== 409
    || $sis->sql->rows('sis_history_events') !== $billingReviewBefore
) {
    throw new RuntimeException('A stale native billing review changed later financial activity.');
}
$sis->access->staff = false;
$sis->access->grants = ['sis:finance:post', 'sis:finance:read'];
if (
    $teachingPost('/sis/billing-batches/review/', $billingReviewPayload)->getStatusCode() !== 403
    || $teachingPost('/sis/billing-batches/', $billingReviewConfirmation)->getStatusCode() !== 403
    || $sis->sql->rows('sis_history_events') !== $billingReviewBefore
) {
    throw new RuntimeException('A native billing review or accepted retry bypassed current student-read authority.');
}

unset($billingReviewBefore);

// A saved report supplies a checked shortlist to the existing financial review, without registration authority.
$sis->access->staff = true;
$sis->access->grants = [];
$reportBillingStudent = $sis->student();
$reportBillingId = \Domain\Shared\ValueObject\EntityId::generate()->value;
$reportBillingSaved = $teachingPost('/sis/report-studio/save/', [
    'report_id' => $reportBillingId, 'operation_id' => $reportBillingId, 'version' => -1,
    'name' => 'Native fictional billing population', 'definition' => [
        'dataset' => 'students', 'columns' => [
            ['field' => 'institutional_id', 'label' => 'Student', 'aggregate' => 'none'],
        ], 'joins' => [], 'filters' => null, 'having' => null, 'distinct' => false, 'sort' => [],
    ],
]);
if ($reportBillingSaved->getStatusCode() !== 201) {
    throw new RuntimeException('The native billing-population report could not be saved.');
}
$sis->access->staff = false;
$sis->access->grants = ['sis:reporting:run', 'sis:student:read', 'sis:finance:read', 'sis:finance:post'];
$reportBillingBase = '/sis/report-studio/' . $reportBillingId . '/population/';
$reportBillingBefore = $sis->sql->rows('sis_history_events');
$reportBillingReceipts = $sis->sql->rows('sis_billing_batches');
foreach ([['offset' => 0], ['offset' => 0, 'action' => 'unsupported']] as $reportBillingInvalid) {
    if ($teachingPost($reportBillingBase, $reportBillingInvalid)->getStatusCode() !== 422) {
        throw new RuntimeException('A native population read omitted or guessed its task.');
    }
}
if ($teachingPost($reportBillingBase, ['offset' => 0, 'action' => 'registration'])->getStatusCode() !== 403) {
    throw new RuntimeException('Financial authority supplied registration-population access.');
}
$reportBillingPage = $teachingPost($reportBillingBase, ['offset' => 0, 'action' => 'billing']);
$reportBillingPageBody = json_decode((string) $reportBillingPage->getBody(), true);
$reportBillingSelection = $teachingPost($reportBillingBase . 'select/', [
    'student_ids' => [$reportBillingStudent->id->value], 'report_version' => 0, 'action' => 'billing',
]);
$reportBillingSelectionBody = json_decode((string) $reportBillingSelection->getBody(), true);
if (
    $reportBillingPage->getStatusCode() !== 200 || ($reportBillingPageBody['action'] ?? null) !== 'billing'
    || $reportBillingSelection->getStatusCode() !== 200
    || array_column($reportBillingSelectionBody['items'] ?? [], 'id') !== [$reportBillingStudent->id->value]
    || $sis->sql->rows('sis_history_events') !== $reportBillingBefore
    || $sis->sql->rows('sis_billing_batches') !== $reportBillingReceipts
) {
    throw new RuntimeException('A native billing shortlist lost independent authority, source checks or read-only behavior.');
}
foreach ([$reportBillingPage, $reportBillingSelection] as $reportBillingResponse) {
    if (
        $reportBillingResponse->hasHeader('phpdebugbar-id')
        || !str_contains($reportBillingResponse->getHeaderLine('Cache-Control'), 'no-store')
    ) {
        throw new RuntimeException('A native billing population lost its private response envelope.');
    }
}
// The handoff is an editable manual group; report access supplies no later financial authority.
$sis->access->grants = ['sis:student:read', 'sis:finance:read', 'sis:finance:post'];
$reportBillingReview = $teachingPost('/sis/billing-batches/review/', [
    'term_id' => $sis->term->value,
    'students' => array_map(static fn (array $row): array => ['student_id' => $row['id']], $reportBillingSelectionBody['items']),
    'reason' => 'Native private report-selected billing reason.',
]);
$reportBillingReviewBody = json_decode((string) $reportBillingReview->getBody(), true);
if ($reportBillingReview->getStatusCode() !== 200 || ($reportBillingReviewBody['new_charges'] ?? null) !== 1) {
    throw new RuntimeException('The report-selected students bypassed or failed the existing fee review.');
}
$sis->access->grants = ['sis:student:read', 'sis:finance:read'];
$reportBillingConfirm = ['review_token' => $reportBillingReviewBody['review_token']];
if (
    $teachingPost('/sis/billing-batches/', $reportBillingConfirm)->getStatusCode() !== 403
    || $sis->sql->rows('sis_history_events') !== $reportBillingBefore
    || $sis->sql->rows('sis_billing_batches') !== $reportBillingReceipts
) {
    throw new RuntimeException('A report-selected group granted its own financial confirmation authority.');
}
$sis->access->grants[] = 'sis:finance:post';
$reportBillingCompleted = $teachingPost('/sis/billing-batches/', $reportBillingConfirm);
$reportBillingCompletedBody = json_decode((string) $reportBillingCompleted->getBody(), true);
if ($reportBillingCompleted->getStatusCode() !== 200 || ($reportBillingCompletedBody['posted'] ?? null) !== 1) {
    throw new RuntimeException('The existing native billing command failed the report-selected group.');
}

unset($reportBillingBefore);

// Report messaging selects current person accounts, then uses the existing private composition and queue controls.
$sis->access->staff = true;
$sis->access->grants = [];
$reportMessagePerson = $sis->admissions->person($reportBillingStudent->personId);
$sis->sql->update(
    'users',
    ['email' => 'native-report-recipient@example.invalid'],
    ['user_id' => $reportMessagePerson->ownerUserId->value]
);
$reportMessageHistory = $sis->sql->rows('sis_history_events');
$reportMessageCampaigns = $sis->sql->rows('sis_campaigns');
$reportMessageDeliveries = $sis->sql->rows('sis_deliveries');
$reportMessageDispatches = $sis->sql->rows('sis_campaign_dispatches');
$sis->access->staff = false;
$sis->access->grants = ['sis:reporting:run', 'sis:student:read', 'sis:communications:manage', 'sis:person:manage'];
$reportMessageSelection = $teachingPost($reportBillingBase . 'select/', [
    'student_ids' => [$reportBillingStudent->id->value], 'report_version' => 0, 'action' => 'messaging',
]);
$reportMessageSelectionBody = json_decode((string) $reportMessageSelection->getBody(), true);
$reportMessageStudents = ['students' => array_map(
    static fn (array $row): array => ['student_id' => $row['id']],
    $reportMessageSelectionBody['items'] ?? []
)];
$reportMessageResolution = $teachingPost('/sis/campaigns/recipients/students/', $reportMessageStudents);
$reportMessagePeople = json_decode((string) $reportMessageResolution->getBody(), true)['items'] ?? [];
if (
    $reportMessageSelection->getStatusCode() !== 200 || $reportMessageResolution->getStatusCode() !== 200
    || array_column($reportMessagePeople, 'user_id') !== [$reportMessagePerson->ownerUserId->value]
    || str_contains((string) $reportMessageResolution->getBody(), '@example.invalid')
    || $sis->sql->rows('sis_campaigns') !== $reportMessageCampaigns
    || $sis->sql->rows('sis_deliveries') !== $reportMessageDeliveries
    || $sis->sql->rows('sis_campaign_dispatches') !== $reportMessageDispatches
    || $sis->sql->rows('sis_history_events') !== $reportMessageHistory
) {
    throw new RuntimeException('A report messaging handoff lost canonical accounts, privacy or read-only behavior.');
}
foreach ([$reportMessageSelection, $reportMessageResolution] as $reportMessageResponse) {
    if (
        $reportMessageResponse->hasHeader('phpdebugbar-id')
        || !str_contains($reportMessageResponse->getHeaderLine('Cache-Control'), 'no-store')
    ) {
        throw new RuntimeException('A report messaging response lost its private envelope.');
    }
}
$sis->sql->update('users', ['sign_in_enabled' => 0], ['user_id' => $reportMessagePerson->ownerUserId->value]);
$reportMessageUnavailable = $teachingPost('/sis/campaigns/recipients/students/', $reportMessageStudents);
$reportMessageUnavailableBody = json_decode((string) $reportMessageUnavailable->getBody(), true);
if (
    $reportMessageUnavailable->getStatusCode() !== 422
    || ($reportMessageUnavailableBody['errors'][0]['field'] ?? null) !== 'students'
    || !str_contains($reportMessageUnavailableBody['errors'][0]['message'] ?? '', 'Review their person records')
    || isset($reportMessageUnavailableBody['items'])
    || str_contains((string) $reportMessageUnavailable->getBody(), '@example.invalid')
    || $sis->sql->rows('sis_campaigns') !== $reportMessageCampaigns
) {
    throw new RuntimeException('An unavailable student account lost its actionable private validation response.');
}
$sis->sql->update('users', ['sign_in_enabled' => 1], ['user_id' => $reportMessagePerson->ownerUserId->value]);
if (
    $teachingPost('/sis/campaigns/recipients/students/', ['students' => array_merge(
        $reportMessageStudents['students'],
        $reportMessageStudents['students']
    )])->getStatusCode() !== 422
) {
    throw new RuntimeException('A native student-recipient resolver accepted duplicate references.');
}
$sis->access->grants = ['sis:reporting:run', 'sis:student:read', 'sis:communications:manage'];
if ($teachingPost('/sis/campaigns/recipients/students/', $reportMessageStudents)->getStatusCode() !== 403) {
    throw new RuntimeException('Student recipient resolution bypassed person-directory authority.');
}
// After handoff, normal message ownership and recipient permissions remain the controlling authority.
$sis->access->grants = ['sis:communications:manage', 'sis:person:manage'];
$reportMessageDraft = $teachingPost('/sis/campaigns/', [
    'subject' => 'Native fictional report notice', 'body' => 'Native private fictional wording; never sent.',
]);
$reportMessageDraftBody = json_decode((string) $reportMessageDraft->getBody(), true);
if ($reportMessageDraft->getStatusCode() !== 201 || ($reportMessageDraftBody['version'] ?? null) !== 0) {
    throw new RuntimeException('Report messaging did not create an ordinary revisioned draft.');
}
$reportMessagePath = '/sis/campaigns/' . $reportMessageDraftBody['id'];
$reportMessageQueuePayload = ['version' => $reportMessageDraftBody['version'], 'recipients' => array_map(
    static fn (array $p): array => ['user_id' => $p['user_id']],
    $reportMessagePeople
)];
if (
    $teachingPost($reportMessagePath . '/recipient-review/', $reportMessageQueuePayload)->getStatusCode() !== 200
    || $sis->sql->rows('sis_deliveries') !== $reportMessageDeliveries
) {
    throw new RuntimeException('Report messaging bypassed the existing read-only recipient review.');
}
$sis->access->grants = ['sis:communications:manage'];
if (
    $teachingPost($reportMessagePath . '/queue/', $reportMessageQueuePayload)->getStatusCode() !== 403
    || $sis->sql->rows('sis_deliveries') !== $reportMessageDeliveries
) {
    throw new RuntimeException('A report-derived audience granted its own queue authority.');
}
$sis->access->grants[] = 'sis:person:manage';
$reportMessageQueued = $teachingPost($reportMessagePath . '/queue/', $reportMessageQueuePayload);
if (
    $reportMessageQueued->getStatusCode() !== 200
    || count($sis->sql->rows('sis_deliveries')) !== count($reportMessageDeliveries) + 1
    || $sis->sql->rows('sis_campaign_dispatches') !== $reportMessageDispatches
    || $sis->sql->rows('sis_history_events') !== $reportMessageHistory
    || str_contains(json_encode($sis->sql->rows('sis_campaigns')), 'Native private fictional wording')
) {
    throw new RuntimeException('A report-selected queue sent, exposed wording or created academic history.');
}

unset($reportMessageHistory);

// Finance completion retains verified evidence in its existing encrypted receipt, without posting money.
$sis->access->staff = true;
$sis->access->grants = [];
$financeEvidenceGet = static fn(string $path) => $app->router->match(
    $get->withUri(new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $path)),
);
$financeEvidenceView = json_decode((string) $financeEvidenceGet($financeChangePath . "/")->getBody(), true);
$financeEvidenceStudent = $financeEvidenceView["student"]["id"];
$financeEvidenceAccounts = $teachingPost($financeChangePath . "/accounts/", []);
$financeEvidenceChoices = json_decode((string) $financeEvidenceAccounts->getBody(), true);
$financeEvidenceAccount = $financeEvidenceChoices["items"][0]["id"] ?? null;
if ($financeEvidenceAccount === null) {
    $financeEvidenceOpened = $teachingPost("/sis/accounts/", [
        "student_id" => $financeEvidenceStudent,
        "term_id" => $sis->term->value,
        "currency" => "USD",
    ]);
    $financeEvidenceAccount = json_decode((string) $financeEvidenceOpened->getBody(), true)["id"];
}
$financeEvidenceStatement = json_decode(
    (string) $financeEvidenceGet("/sis/accounts/" . $financeEvidenceAccount . "/")->getBody(),
    true,
);
$financeEvidencePosting = \Domain\Shared\ValueObject\EntityId::generate()->value;
if (
    $financeEvidenceAccounts->getStatusCode() !== 200 ||
    $teachingPost("/sis/accounts/" . $financeEvidenceAccount . "/entries/", [
        "operation_id" => $financeEvidencePosting,
        "type" => "payment",
        "amount_minor" => "100",
        "currency" => $financeEvidenceStatement["currency"],
        "position" => $financeEvidenceStatement["position"],
        "reason" => "Native fictional evidence source payment.",
    ])->getStatusCode() !== 200
) {
    throw new RuntimeException("The native finance evidence source could not be reviewed or posted.");
}
$financeEvidenceClaim = $teachingPost($financeChangePath . "/change/", [
    "operation_id" => \Domain\Shared\ValueObject\EntityId::generate()->value,
    "version" => $financeEvidenceView["version"],
    "action" => "claim",
    "note" => "Native evidence follow-up.",
]);
if ($financeEvidenceClaim->getStatusCode() !== 200) {
    throw new RuntimeException("The finance evidence task could not be assigned to its current reviewer.");
}
$financeEvidencePosition = $financeEvidenceStatement["position"] + 1;
$financeEvidenceCompletion = [
    "operation_id" => \Domain\Shared\ValueObject\EntityId::generate()->value,
    "version" => $financeEvidenceView["version"] + 1,
    "action" => "complete",
    "note" => "Native private verified posting outcome.",
    "postings" => [
        [
            "account_id" => $financeEvidenceAccount,
            "operation_id" => $financeEvidencePosting,
            "position" => $financeEvidencePosition,
            "minor" => 99999,
            "currency" => "XXX",
            "reversed" => true,
        ],
    ],
];
$financeEvidenceBefore = $sis->sql->rows("sis_history_events");
$financeEvidenceStale = $financeEvidenceCompletion;
$financeEvidenceStale["postings"][0]["position"]--;
if (
    $teachingPost($financeChangePath . "/change/", $financeEvidenceStale)->getStatusCode() !== 409 ||
    $sis->sql->rows("sis_history_events") !== $financeEvidenceBefore
) {
    throw new RuntimeException("A stale finance evidence selection completed or changed monetary history.");
}
$financeEvidenceCompleted = $teachingPost($financeChangePath . "/change/", $financeEvidenceCompletion);
$financeEvidenceCompletedBody = json_decode((string) $financeEvidenceCompleted->getBody(), true);
$financeEvidenceHistory = $teachingPost($financeChangePath . "/history/", []);
$financeEvidenceSnapshot =
json_decode((string) $financeEvidenceHistory->getBody(), true)["items"][0]["postings"][0] ?? [];
if (
    $financeEvidenceCompleted->getStatusCode() !== 200 ||
    ($financeEvidenceSnapshot["minor"] ?? null) !== 100 ||
    ($financeEvidenceSnapshot["currency"] ?? null) !== $financeEvidenceStatement["currency"] ||
    ($financeEvidenceSnapshot["reversed"] ?? null) !== false ||
    $sis->sql->rows("sis_history_events") !== $financeEvidenceBefore ||
    $financeEvidenceHistory->hasHeader("phpdebugbar-id") ||
    !str_contains($financeEvidenceHistory->getHeaderLine("Cache-Control"), "no-store")
) {
    throw new RuntimeException("Finance evidence trusted browser amounts, posted money or lost privacy.");
}
$financeEvidenceRetry = $teachingPost($financeChangePath . "/change/", $financeEvidenceCompletion);
if (
    json_decode((string) $financeEvidenceRetry->getBody(), true) !== $financeEvidenceCompletedBody ||
    $sis->sql->rows("sis_history_events") !== $financeEvidenceBefore
) {
    throw new RuntimeException("An accepted finance evidence retry changed its original outcome.");
}
$sis->access->staff = false;
$sis->access->grants = ["sis:finance:post"];
$financeEvidenceRedacted = $teachingPost($financeChangePath . "/history/", []);
if (
    $teachingPost($financeChangePath . "/accounts/", [])->getStatusCode() !== 403 ||
    $teachingPost($financeChangePath . "/change/", $financeEvidenceCompletion)->getStatusCode() !== 403 ||
    str_contains((string) $financeEvidenceRedacted->getBody(), $financeEvidenceAccount)
) {
    throw new RuntimeException("Finance task access bypassed independent account-read authority.");
}
$sis->access->grants = ["sis:registration:manage"];
$financeEvidenceProgress = $financeEvidenceGet($handoffPath);
if (
    $financeEvidenceProgress->getStatusCode() !== 200 ||
    str_contains((string) $financeEvidenceProgress->getBody(), "postings") ||
    str_contains((string) $financeEvidenceProgress->getBody(), "Native private verified")
) {
    throw new RuntimeException("Registrar progress exposed finance evidence or private outcome wording.");
}
unset($financeEvidenceBefore);

// Staff-recorded account corrections use the actual provider, protected journal and native CSRF.
$sis->access->staff = true;
$sis->access->grants = [];
$correctionStatementPath = "/sis/accounts/" . $financeEvidenceAccount . "/";
$correctionStatement = json_decode((string) $financeEvidenceGet($correctionStatementPath)->getBody(), true);
$correctionPath = $correctionStatementPath . "entries/" . $financeEvidencePosting . "/correction/";
$correctionBefore = $sis->sql->rows("sis_history_events");
$correctionInvalid = $teachingPost($correctionPath . "review/", [
    "amount_minor" => 100,
    "currency" => $correctionStatement["currency"],
    "position" => $correctionStatement["position"],
    "reason" => "An unchanged amount needs a useful field error.",
]);
if (
    $correctionInvalid->getStatusCode() !== 422 ||
    !str_contains((string) $correctionInvalid->getBody(), "different positive amount")
) {
    throw new RuntimeException("Correction validation did not explain the unchanged amount safely.");
}

$correctionReviewResponse = $teachingPost($correctionPath . "review/", [
    "amount_minor" => 125,
    "currency" => $correctionStatement["currency"],
    "position" => $correctionStatement["position"],
    "reason" => "Native fictional reviewed amount correction.",
]);
$correctionReview = json_decode((string) $correctionReviewResponse->getBody(), true);
if (
    $correctionReviewResponse->getStatusCode() !== 200 ||
    !isset($correctionReview["review_token"]) ||
    $sis->sql->rows("sis_history_events") !== $correctionBefore ||
    $correctionReviewResponse->hasHeader("phpdebugbar-id") ||
    !str_contains($correctionReviewResponse->getHeaderLine("Cache-Control"), "no-store")
) {
    throw new RuntimeException("Native amount correction review changed money or lost privacy.");
}
$correctionCompleted = $teachingPost($correctionPath . "commit/", [
    "review_token" => $correctionReview["review_token"],
    "amount_minor" => 999999,
    "currency" => "XXX",
    "actor_id" => \Domain\Shared\ValueObject\EntityId::generate()->value,
]);
$correctionResult = json_decode((string) $correctionCompleted->getBody(), true);
$correctionStatementAfter = json_decode((string) $financeEvidenceGet($correctionStatementPath)->getBody(), true);
$correctionAfter = $sis->sql->rows("sis_history_events");
$correctionReplacement = array_values(
    array_filter(
        $correctionStatementAfter["entries"],
        static fn(array $entry): bool => $entry["operation_id"] === ($correctionResult["operation_id"] ?? null),
    ),
);
if (
    $correctionCompleted->getStatusCode() !== 200 ||
    count($correctionAfter) !== count($correctionBefore) + 1 ||
    ($correctionReplacement[0]["minor"] ?? null) !== 125 ||
    ($correctionReplacement[0]["corrects_operation_id"] ?? null) !== $financeEvidencePosting ||
    $correctionStatementAfter["balance_minor"] !== $correctionStatement["balance_minor"] - 25 ||
    json_decode(
        (string) $teachingPost($correctionPath . "commit/", [
            "review_token" => $correctionReview["review_token"],
        ])->getBody(),
        true,
    ) !== $correctionResult ||
    $sis->sql->rows("sis_history_events") !== $correctionAfter
) {
    throw new RuntimeException("Native correction lost its reviewed amount, source link or original retry.");
}
$sis->access->staff = false;
$sis->access->grants = ["sis:finance:post"];
if (
    $teachingPost($correctionPath . "commit/", [
        "review_token" => $correctionReview["review_token"],
    ])->getStatusCode() !== 403
) {
    throw new RuntimeException("A native correction retry bypassed independent financial read authority.");
}
unset($correctionBefore, $correctionAfter);

// Manual postings share the protected account-entry review/confirmation boundary with corrections.
$sis->access->staff = true;
$sis->access->grants = [];
$postingReviewStudent = $sis->student();
$postingReviewOpened = $teachingPost("/sis/accounts/", [
    "student_id" => $postingReviewStudent->id->value,
    "term_id" => $sis->term->value,
    "currency" => "USD",
]);
$postingReviewId = json_decode((string) $postingReviewOpened->getBody(), true)["id"];
$postingReviewBase = "/sis/accounts/" . $postingReviewId . "/entries/";
$postingReviewBefore = $sis->sql->rows("sis_history_events");
$postingReviewResponse = $teachingPost($postingReviewBase . "review/", [
    "type" => "payment",
    "amount_minor" => 1500,
    "currency" => "USD",
    "position" => 1,
    "reason" => "Native fictional reviewed payment.",
]);
$postingReviewed = json_decode((string) $postingReviewResponse->getBody(), true);
if (
    $postingReviewResponse->getStatusCode() !== 200 ||
    ($postingReviewed["resulting_balance_minor"] ?? null) !== -1500 ||
    $sis->sql->rows("sis_history_events") !== $postingReviewBefore ||
    !str_contains($postingReviewResponse->getHeaderLine("Cache-Control"), "no-store") ||
    $postingReviewResponse->hasHeader("phpdebugbar-id")
) {
    throw new RuntimeException("The native posting review changed money or lost its private balance preview.");
}
$postingCommittedResponse = $teachingPost($postingReviewBase . "commit/", [
    "review_token" => $postingReviewed["review_token"],
    "amount_minor" => 999999,
    "type" => "refund",
    "actor_id" => \Domain\Shared\ValueObject\EntityId::generate()->value,
]);
$postingCommitted = json_decode((string) $postingCommittedResponse->getBody(), true);
if ($postingCommittedResponse->getStatusCode() !== 200 || ($postingCommitted["balance_minor"] ?? null) !== -1500) {
    throw new RuntimeException("The native posting confirmation did not retain its actual reviewed instruction.");
}
$refundReviewResponse = $teachingPost($postingReviewBase . "review/", [
    "type" => "refund",
    "amount_minor" => 500,
    "currency" => "USD",
    "position" => 2,
    "reason" => "Native fictional institutional refund record.",
]);
$refundReviewed = json_decode((string) $refundReviewResponse->getBody(), true);
if (
    $refundReviewResponse->getStatusCode() !== 200 ||
    ($refundReviewed["available_credit_minor"] ?? null) !== 1500 ||
    ($refundReviewed["remaining_credit_minor"] ?? null) !== 1000
) {
    throw new RuntimeException("The native refund review did not explain available and remaining credit.");
}
$refundCommittedResponse = $teachingPost($postingReviewBase . "commit/", [
    "review_token" => $refundReviewed["review_token"],
]);
$refundCommitted = json_decode((string) $refundCommittedResponse->getBody(), true);
$postingReviewAfter = $sis->sql->rows("sis_history_events");
$refundRetry = $teachingPost($postingReviewBase . "commit/", ["review_token" => $refundReviewed["review_token"]]);
if (
    $refundCommittedResponse->getStatusCode() !== 200 ||
    ($refundCommitted["balance_minor"] ?? null) !== -1000 ||
    count($postingReviewAfter) !== count($postingReviewBefore) + 2 ||
    json_decode((string) $refundRetry->getBody(), true) !== $refundCommitted ||
    $sis->sql->rows("sis_history_events") !== $postingReviewAfter
) {
    throw new RuntimeException("The native refund confirmation lost its original receipt or duplicated a posting.");
}
$refundInvalid = $teachingPost($postingReviewBase . "review/", [
    "type" => "refund",
    "amount_minor" => 1001,
    "currency" => "USD",
    "position" => 3,
    "reason" => "An over-refund needs a safe field error.",
]);
if (
    $refundInvalid->getStatusCode() !== 422 ||
    !str_contains((string) $refundInvalid->getBody(), "available credit")
) {
    throw new RuntimeException("The native refund review did not reject excess credit clearly.");
}
$sis->access->staff = false;
$sis->access->grants = ["sis:finance:post"];
if (
    $teachingPost($postingReviewBase . "commit/", [
        "review_token" => $refundReviewed["review_token"],
    ])->getStatusCode() !== 403
) {
    throw new RuntimeException("The native posting retry bypassed independent account-read authority.");
}
unset($postingReviewBefore, $postingReviewAfter);

// Entry histories are curated, separately authorized reads through the native application pipeline.
$sis->access->staff = true;
$sis->access->grants = [];
$entryHistoryPath =
"/sis/accounts/" . $postingReviewId . "/entries/" . $postingCommitted["operation_id"] . "/history/";
$entryHistoryBefore = [
    $sis->sql->rows("sis_history_events"),
    $sis->sql->rows("sis_history_operations"),
    $sis->sql->rows("sis_account_balances"),
];
$entryHistoryResponse = $teachingPost($entryHistoryPath, []);
$entryHistory = json_decode((string) $entryHistoryResponse->getBody(), true);
if (
    $entryHistoryResponse->getStatusCode() !== 200 ||
    count($entryHistory["items"] ?? []) !== 1 ||
    ($entryHistory["items"][0]["reason"] ?? null) !== "Native fictional reviewed payment." ||
    ($entryHistory["items"][0]["amount_minor"] ?? null) !== 1500 ||
    isset($entryHistory["items"][0]["review_hash"]) ||
    $entryHistoryResponse->hasHeader("phpdebugbar-id") ||
    !str_contains($entryHistoryResponse->getHeaderLine("Cache-Control"), "no-store") ||
    [
        $sis->sql->rows("sis_history_events"),
        $sis->sql->rows("sis_history_operations"),
        $sis->sql->rows("sis_account_balances"),
    ] !== $entryHistoryBefore
) {
    throw new RuntimeException("The native entry history lost privacy, selected scope or read-only behavior.");
}
$entryCorrectionHistory = $teachingPost(
    "/sis/accounts/" . $financeEvidenceAccount . "/entries/" . $financeEvidencePosting . "/history/",
    [],
);
$entryCorrectionItems = json_decode((string) $entryCorrectionHistory->getBody(), true)["items"] ?? [];
if (
    $entryCorrectionHistory->getStatusCode() !== 200 ||
    array_column($entryCorrectionItems, "action") !== ["corrected", "posted"]
) {
    throw new RuntimeException("The native entry history lost its original and linked correction.");
}
$sis->access->staff = false;
foreach ([["sis:finance:read"], ["sis:finance:post"], ["sis:registration:manage"], []] as $entryHistoryGrants) {
    $sis->access->grants = $entryHistoryGrants;
    if ($teachingPost($entryHistoryPath, [])->getStatusCode() !== 403) {
        throw new RuntimeException("A native private history read bypassed independent finance authority.");
    }
}
// Receipt information uses the same native review boundary, with independent finance privacy.
$sis->access->staff = true;
$sis->access->grants = [];
$receiptPostingReview = $teachingPost($postingReviewBase . "review/", [
    "type" => "payment",
    "amount_minor" => 100,
    "currency" => "USD",
    "position" => 3,
    "reason" => "Native fictional scholarship receipt.",
    "payment_method" => "scholarship",
    "payment_reference" => "FICT-SCHOLARSHIP-PRIVATE",
]);
$receiptPostingProof = json_decode((string) $receiptPostingReview->getBody(), true);
if (
    $receiptPostingReview->getStatusCode() !== 200 ||
    ($receiptPostingProof["payment_details"]["method"] ?? null) !== "scholarship"
) {
    throw new RuntimeException("The native payment review lost its optional scholarship method.");
}
$receiptPostingCommit = $teachingPost($postingReviewBase . "commit/", [
    "review_token" => $receiptPostingProof["review_token"],
    "payment_reference" => "FORGED",
]);
$receiptPosting = json_decode((string) $receiptPostingCommit->getBody(), true);
$receiptBase = $postingReviewBase . $receiptPosting["operation_id"] . "/receipt/";
$receiptRead = $teachingPost($receiptBase, []);
$receiptReadValues = json_decode((string) $receiptRead->getBody(), true);
if (
    $receiptPostingCommit->getStatusCode() !== 200 ||
    $receiptRead->getStatusCode() !== 200 ||
    ($receiptReadValues["payment_details"]["reference"] ?? null) !== "FICT-SCHOLARSHIP-PRIVATE" ||
    !str_contains($receiptRead->getHeaderLine("Cache-Control"), "no-store") ||
    $receiptRead->hasHeader("phpdebugbar-id")
) {
    throw new RuntimeException("The native private receipt read lost reviewed values or privacy.");
}
$receiptBefore = $sis->sql->rows("sis_account_balances", ["id" => (string) $postingReviewId], 1)[0];
$receiptCorrectionReview = $teachingPost($receiptBase . "review/", [
    "position" => 4,
    "payment_method" => "grant",
    "payment_reference" => "FICT-GRANT-PRIVATE",
    "reason" => "Native fictional grant reference correction.",
    "amount_minor" => 9999,
]);
$receiptCorrectionProof = json_decode((string) $receiptCorrectionReview->getBody(), true);
if (
    $receiptCorrectionReview->getStatusCode() !== 200 ||
    ($receiptCorrectionProof["amount_minor"] ?? null) !== 100
) {
    throw new RuntimeException("The native receipt review accepted a forged amount.");
}
$receiptCorrectionCommit = $teachingPost($receiptBase . "commit/", [
    "review_token" => $receiptCorrectionProof["review_token"],
    "payment_reference" => "FORGED",
]);
$receiptAfter = $sis->sql->rows("sis_account_balances", ["id" => (string) $postingReviewId], 1)[0];
$receiptBefore["position"] = 5;
if ($receiptCorrectionCommit->getStatusCode() !== 200 || $receiptBefore != $receiptAfter) {
    throw new RuntimeException("A native receipt correction changed money or failed to advance history.");
}
$receiptHistoryResponse = $teachingPost(
    $postingReviewBase . $receiptPosting["operation_id"] . "/history/",
    [],
);
$receiptHistory = json_decode((string) $receiptHistoryResponse->getBody(), true)["items"] ?? [];
if (
    array_column($receiptHistory, "action") !== ["receipt_corrected", "posted"] ||
    ($receiptHistory[0]["payment_details"]["reference"] ?? null) !== "FICT-GRANT-PRIVATE" ||
    ($receiptHistory[1]["payment_details"]["reference"] ?? null) !== "FICT-SCHOLARSHIP-PRIVATE"
) {
    throw new RuntimeException("The native receipt history did not preserve both references.");
}
$receiptOrdinary = $financeEvidenceGet("/sis/accounts/" . $postingReviewId . "/");
if (
    $receiptOrdinary->getStatusCode() !== 200 ||
    str_contains((string) $receiptOrdinary->getBody(), "PRIVATE") ||
    str_contains(json_encode($sis->sql->rows("sis_audit")), "FICT-GRANT-PRIVATE")
) {
    throw new RuntimeException(
        "Private receipt references leaked into ordinary account data or audit metadata.",
    );
}
$sis->access->staff = false;
foreach ([["sis:finance:read"], ["sis:finance:post"], ["sis:registration:manage"]] as $receiptGrants) {
    $sis->access->grants = $receiptGrants;
    if (
        $teachingPost($receiptBase, [])->getStatusCode() !== 403 ||
        $teachingPost($receiptBase . "review/", [
            "position" => 5,
            "payment_method" => "cash",
            "reason" => "Fictional denied correction.",
        ])->getStatusCode() !== 403 ||
        $teachingPost($receiptBase . "commit/", [
            "review_token" => $receiptCorrectionProof["review_token"],
        ])->getStatusCode() !== 403
    ) {
        throw new RuntimeException("Private receipt activity bypassed independent finance permissions.");
    }
}
// Reviewed reversals share the native account editor boundary and preserve their original result.
$sis->access->staff = true;
$sis->access->grants = [];
$reversalBase = $postingReviewBase . $receiptPosting["operation_id"] . "/reverse/";
$reversalBefore = $sis->sql->rows("sis_history_events");
$reversalReviewResponse = $teachingPost($reversalBase . "review/", [
    "position" => 5,
    "reason" => "Native fictional reversal review.",
    "amount_minor" => 999999,
    "currency" => "EUR",
    "actor_id" => \Domain\Shared\ValueObject\EntityId::generate()->value,
]);
$reversalReview = json_decode((string) $reversalReviewResponse->getBody(), true);
if (
    $reversalReviewResponse->getStatusCode() !== 200 ||
    ($reversalReview["amount_minor"] ?? null) !== 100 ||
    ($reversalReview["resulting_balance_minor"] ?? null) !== -1000 ||
    ($reversalReview["payment_details"]["reference"] ?? null) !== "FICT-GRANT-PRIVATE" ||
    $sis->sql->rows("sis_history_events") !== $reversalBefore ||
    $reversalReviewResponse->hasHeader("phpdebugbar-id")
) {
    throw new RuntimeException(
        "The native reversal review changed money, lost privacy or accepted browser monetary values.",
    );
}
$reversalCommitResponse = $teachingPost($reversalBase . "commit/", [
    "review_token" => $reversalReview["review_token"],
    "reason" => "FORGED",
    "amount_minor" => 999999,
]);
$reversalCommitted = json_decode((string) $reversalCommitResponse->getBody(), true);
$reversalAfter = $sis->sql->rows("sis_history_events");
if (
    $reversalCommitResponse->getStatusCode() !== 200 ||
    ($reversalCommitted["balance_minor"] ?? null) !== -1000 ||
    ($reversalCommitted["position"] ?? null) !== 6 ||
    count($reversalAfter) !== count($reversalBefore) + 1 ||
    json_decode(
        (string) $teachingPost($reversalBase . "commit/", [
            "review_token" => $reversalReview["review_token"],
        ])->getBody(),
        true,
    ) !== $reversalCommitted ||
    $sis->sql->rows("sis_history_events") !== $reversalAfter
) {
    throw new RuntimeException(
        "The native reversal confirmation failed or duplicated the original accepted result.",
    );
}
$reversalHistoryResponse = $teachingPost(
    $postingReviewBase . $receiptPosting["operation_id"] . "/history/",
    [],
);
$reversalHistoryItems = json_decode((string) $reversalHistoryResponse->getBody(), true)["items"] ?? [];
if (
    array_column($reversalHistoryItems, "action") !== ["reversed", "receipt_corrected", "posted"] ||
    ($reversalHistoryItems[0]["reason"] ?? null) !== "Native fictional reversal review." ||
    isset($reversalHistoryItems[0]["review_hash"])
) {
    throw new RuntimeException("The native reversal history did not preserve the accepted reason privately.");
}
$sis->access->staff = false;
foreach ([["sis:finance:read"], ["sis:finance:post"], ["sis:registration:manage"]] as $reversalGrants) {
    $sis->access->grants = $reversalGrants;
    if (
        $teachingPost($reversalBase . "review/", [
            "position" => 6,
            "reason" => "Fictional denied review.",
        ])->getStatusCode() !== 403 ||
        $teachingPost($reversalBase . "commit/", [
            "review_token" => $reversalReview["review_token"],
        ])->getStatusCode() !== 403
    ) {
        throw new RuntimeException("A native reversal bypassed independent current finance authority.");
    }
}
unset($reversalBefore, $reversalAfter);

// Linked charge credits keep original charges and reverse together through the native account boundary.
$sis->access->staff = true;
$sis->access->grants = [];
$creditSourceReviewResponse = $teachingPost($postingReviewBase . "review/", [
    "type" => "charge",
    "amount_minor" => 500,
    "currency" => "USD",
    "position" => 6,
    "reason" => "Native fictional charge for a linked credit.",
]);
$creditSourceReview = json_decode((string) $creditSourceReviewResponse->getBody(), true);
$creditSourceCommit = $teachingPost($postingReviewBase . "commit/", [
    "review_token" => $creditSourceReview["review_token"],
]);
$creditSource = json_decode((string) $creditSourceCommit->getBody(), true);
$creditBase = $postingReviewBase . $creditSource["operation_id"] . "/credit/";
$chargeCreditBefore = $sis->sql->rows("sis_history_events");
$chargeCreditReviewResponse = $teachingPost($creditBase . "review/", [
    "amount_minor" => 200,
    "currency" => "USD",
    "position" => 7,
    "reason" => "Native fictional approved charge credit.",
]);
$chargeCreditReview = json_decode((string) $chargeCreditReviewResponse->getBody(), true);
if (
    $chargeCreditReviewResponse->getStatusCode() !== 200 ||
    ($chargeCreditReview["charge_minor"] ?? null) !== 500 ||
    ($chargeCreditReview["remaining_charge_minor"] ?? null) !== 300 ||
    ($chargeCreditReview["resulting_balance_minor"] ?? null) !== -700 ||
    $sis->sql->rows("sis_history_events") !== $chargeCreditBefore ||
    $chargeCreditReviewResponse->hasHeader("phpdebugbar-id")
) {
    throw new RuntimeException(
        "The native charge credit review changed money or lost its remaining-charge preview.",
    );
}
$chargeCreditCommitResponse = $teachingPost($creditBase . "commit/", [
    "review_token" => $chargeCreditReview["review_token"],
    "amount_minor" => 99999,
    "source_operation_id" => "FORGED",
]);
$chargeCreditCommitted = json_decode((string) $chargeCreditCommitResponse->getBody(), true);
if (
    $chargeCreditCommitResponse->getStatusCode() !== 200 ||
    ($chargeCreditCommitted["balance_minor"] ?? null) !== -700
) {
    throw new RuntimeException("The native charge credit ignored its reviewed instruction.");
}
$creditParentReverseBase = $postingReviewBase . $creditSource["operation_id"] . "/reverse/";
$creditParentReverseReviewResponse = $teachingPost($creditParentReverseBase . "review/", [
    "position" => 8,
    "reason" => "Native fictional source charge reversal.",
]);
$creditParentReverseReview = json_decode((string) $creditParentReverseReviewResponse->getBody(), true);
if (
    $creditParentReverseReviewResponse->getStatusCode() !== 200 ||
    ($creditParentReverseReview["reversed_credit_minor"] ?? null) !== 200 ||
    ($creditParentReverseReview["reversed_credit_count"] ?? null) !== 1 ||
    ($creditParentReverseReview["resulting_balance_minor"] ?? null) !== -1000
) {
    throw new RuntimeException("The native charge reversal lost its linked credit preview.");
}
$creditParentReverseCommit = $teachingPost($creditParentReverseBase . "commit/", [
    "review_token" => $creditParentReverseReview["review_token"],
]);
$creditParentResult = json_decode((string) $creditParentReverseCommit->getBody(), true);
if (
    $creditParentReverseCommit->getStatusCode() !== 200 ||
    ($creditParentResult["balance_minor"] ?? null) !== -1000
) {
    throw new RuntimeException("The native linked charge reversal left an invalid balance.");
}
$chargeCreditAfter = $sis->sql->rows("sis_history_events");
$chargeCreditRetry = $teachingPost($creditBase . "commit/", [
    "review_token" => $chargeCreditReview["review_token"],
]);
if (
    json_decode((string) $chargeCreditRetry->getBody(), true) !== $chargeCreditCommitted ||
    $sis->sql->rows("sis_history_events") !== $chargeCreditAfter
) {
    throw new RuntimeException("A native credit retry reapplied a credit after its source was reversed.");
}
$creditHistory = $teachingPost($postingReviewBase . $chargeCreditCommitted["operation_id"] . "/history/", []);
$creditHistoryItems = json_decode((string) $creditHistory->getBody(), true)["items"] ?? [];
if (
    $creditHistory->getStatusCode() !== 200 ||
    array_column($creditHistoryItems, "action") !== ["reversed", "credited", "posted"] ||
    ($creditHistoryItems[0]["reversed_credit_ids"] ?? null) !== [$chargeCreditCommitted["operation_id"]]
) {
    throw new RuntimeException(
        "The native linked credit history did not retain its source and joint reversal.",
    );
}
$sis->access->staff = false;
foreach ([["sis:finance:read"], ["sis:finance:post"], ["sis:registration:manage"]] as $creditGrants) {
    $sis->access->grants = $creditGrants;
    if (
        $teachingPost($creditBase . "review/", [
            "amount_minor" => 1,
            "currency" => "USD",
            "position" => 9,
            "reason" => "Fictional denied charge credit.",
        ])->getStatusCode() !== 403 ||
        $teachingPost($creditBase . "commit/", [
            "review_token" => $chargeCreditReview["review_token"],
        ])->getStatusCode() !== 403
    ) {
        throw new RuntimeException("A native charge credit bypassed independent finance authority.");
    }
}
unset($chargeCreditBefore, $chargeCreditAfter);

// Refunds can retain a particular payment without changing or inventing earlier cash-flow sources.
$sis->access->staff = true;
$sis->access->grants = [];
$paymentRefundBase = $postingReviewBase . $postingCommitted["operation_id"] . "/refund/";
$paymentRefundBefore = $sis->sql->rows("sis_history_events");
$paymentRefundReviewResponse = $teachingPost($paymentRefundBase . "review/", [
    "amount_minor" => 200,
    "currency" => "USD",
    "position" => 9,
    "reason" => "Native fictional linked payment refund.",
    "payment_method" => "check",
    "payment_reference" => "FICT-LINKED-REFUND-PRIVATE",
]);
$paymentRefundReview = json_decode((string) $paymentRefundReviewResponse->getBody(), true);
if (
    $paymentRefundReviewResponse->getStatusCode() !== 200 ||
    ($paymentRefundReview["refund_allocations"][0]["payment_operation_id"] ?? null) !==
        $postingCommitted["operation_id"] ||
    ($paymentRefundReview["remaining_payment_minor"] ?? null) !== 1300 ||
    ($paymentRefundReview["unlinked_refund_minor"] ?? null) !== 500 ||
    ($paymentRefundReview["resulting_balance_minor"] ?? null) !== -800 ||
    $sis->sql->rows("sis_history_events") !== $paymentRefundBefore ||
    $paymentRefundReviewResponse->hasHeader("phpdebugbar-id")
) {
    throw new RuntimeException(
        "The native payment refund review lost its source, privacy or independent balance limits.",
    );
}
$paymentRefundCommitResponse = $teachingPost($paymentRefundBase . "commit/", [
    "review_token" => $paymentRefundReview["review_token"],
    "amount_minor" => 99999,
    "source_operation_id" => "FORGED",
    "payment_reference" => "FORGED",
    "type" => "payment",
]);
$paymentRefundCommitted = json_decode((string) $paymentRefundCommitResponse->getBody(), true);
if (
    $paymentRefundCommitResponse->getStatusCode() !== 200 ||
    ($paymentRefundCommitted["balance_minor"] ?? null) !== -800
) {
    throw new RuntimeException("The native linked refund failed or accepted forged browser replacements.");
}
$paymentRefundAfter = $sis->sql->rows("sis_history_events");
$paymentRefundRetry = $teachingPost($paymentRefundBase . "commit/", [
    "review_token" => $paymentRefundReview["review_token"],
]);
if (
    json_decode((string) $paymentRefundRetry->getBody(), true) !== $paymentRefundCommitted ||
    $sis->sql->rows("sis_history_events") !== $paymentRefundAfter
) {
    throw new RuntimeException("The native linked refund retry recorded another outflow.");
}
$paymentRefundStatement = $financeEvidenceGet("/sis/accounts/" . $postingReviewId . "/");
$paymentRefundEntries = json_decode((string) $paymentRefundStatement->getBody(), true)["entries"] ?? [];
$linkedRefundEntry = array_values(
    array_filter(
        $paymentRefundEntries,
        static fn(array $entry): bool => $entry["operation_id"] === $paymentRefundCommitted["operation_id"],
    ),
);
if (
    ($linkedRefundEntry[0]["refund_allocations"][0]["payment_operation_id"] ?? null) !==
        $postingCommitted["operation_id"] ||
    str_contains((string) $paymentRefundStatement->getBody(), "FICT-LINKED-REFUND-PRIVATE")
) {
    throw new RuntimeException(
        "The ordinary statement lost its payment link or exposed a private refund reference.",
    );
}
$paymentRefundHistory = $teachingPost(
    $postingReviewBase . $paymentRefundCommitted["operation_id"] . "/history/",
    [],
);
$paymentRefundHistoryItems = json_decode((string) $paymentRefundHistory->getBody(), true)["items"] ?? [];
if (
    $paymentRefundHistory->getStatusCode() !== 200 ||
    count($paymentRefundHistoryItems) !== 2 ||
    ($paymentRefundHistoryItems[0]["refund_allocations"][0]["payment_operation_id"] ?? null) !==
        $postingCommitted["operation_id"]
) {
    throw new RuntimeException("The private refund history lost its original payment.");
}
$sis->access->staff = false;
foreach ([["sis:finance:read"], ["sis:finance:post"], ["sis:registration:manage"]] as $paymentRefundGrants) {
    $sis->access->grants = $paymentRefundGrants;
    if (
        $teachingPost($paymentRefundBase . "review/", [
            "amount_minor" => 1,
            "currency" => "USD",
            "position" => 10,
            "reason" => "Fictional denied refund.",
        ])->getStatusCode() !== 403 ||
        $teachingPost($paymentRefundBase . "commit/", [
            "review_token" => $paymentRefundReview["review_token"],
        ])->getStatusCode() !== 403
    ) {
        throw new RuntimeException("A linked payment refund bypassed independent finance authority.");
    }
}

unset($paymentRefundBefore, $paymentRefundAfter);

// One reviewed outflow can be split across payments and corrected without another money movement.
$sis->access->staff = true;
$sis->access->grants = [];
$splitRefundPayment = \Domain\Shared\ValueObject\EntityId::generate();
$sis->finance()->post(
    new \Domain\Finance\ValueObject\AccountId($postingReviewId),
    $splitRefundPayment,
    \Domain\Finance\Enum\EntryType::Payment,
    new \Domain\Finance\ValueObject\Money(300, "USD"),
    10,
    "Fictional second receipt.",
);
$splitRefundPlan = new \Domain\Finance\ValueObject\RefundAllocation([
    ["payment_operation_id" => $postingCommitted["operation_id"], "amount_minor" => 200],
    ["payment_operation_id" => $splitRefundPayment->value, "amount_minor" => 200],
]);
$splitRefundOriginalEvents = $sis->sql->rows("sis_history_events");
$splitRefundReviewResponse = $teachingPost($postingReviewBase . "review/", [
    "type" => "refund",
    "amount_minor" => 400,
    "currency" => "USD",
    "position" => 11,
    "reason" => "Fictional combined refund.",
    "refund_allocations" => $splitRefundPlan->values(),
]);
$splitRefundReview = json_decode((string) $splitRefundReviewResponse->getBody(), true);
if (
    $splitRefundReviewResponse->getStatusCode() !== 200 ||
    ($splitRefundReview["refund_allocations"] ?? null) !== $splitRefundPlan->values() ||
    $sis->sql->rows("sis_history_events") !== $splitRefundOriginalEvents
) {
    throw new RuntimeException("The native multi-payment review changed history or lost its split.");
}
$splitRefundCommitResponse = $teachingPost($postingReviewBase . "commit/", [
    "review_token" => $splitRefundReview["review_token"],
    "refund_allocations" => [["payment_operation_id" => "FORGED", "amount_minor" => 999]],
]);
$splitRefundAccepted = json_decode((string) $splitRefundCommitResponse->getBody(), true);
if (
    $splitRefundCommitResponse->getStatusCode() !== 200 ||
    ($splitRefundAccepted["balance_minor"] ?? null) !== -700 ||
    count($sis->sql->rows("sis_history_events")) !== count($splitRefundOriginalEvents) + 1
) {
    throw new RuntimeException("The native split refund failed to record exactly one protected outflow.");
}
$splitRefundCorrectionBase = $postingReviewBase . $splitRefundAccepted["operation_id"] . "/correction/";
$splitRefundNewPlan = new \Domain\Finance\ValueObject\RefundAllocation([
    ["payment_operation_id" => $postingCommitted["operation_id"], "amount_minor" => 100],
    ["payment_operation_id" => $splitRefundPayment->value, "amount_minor" => 300],
]);
$splitRefundCorrectionReviewResponse = $teachingPost($splitRefundCorrectionBase . "review/", [
    "amount_minor" => 400,
    "currency" => "USD",
    "position" => 12,
    "reason" => "Fictional allocation correction.",
    "refund_allocations" => $splitRefundNewPlan->values(),
]);
$splitRefundCorrectionReview = json_decode((string) $splitRefundCorrectionReviewResponse->getBody(), true);
if (
    $splitRefundCorrectionReviewResponse->getStatusCode() !== 200 ||
    ($splitRefundCorrectionReview["resulting_balance_minor"] ?? null) !== -700
) {
    throw new RuntimeException("The native allocation-only correction changed the account balance.");
}
$splitRefundCorrectionResponse = $teachingPost($splitRefundCorrectionBase . "commit/", [
    "review_token" => $splitRefundCorrectionReview["review_token"],
]);
$splitRefundCorrected = json_decode((string) $splitRefundCorrectionResponse->getBody(), true);
$splitRefundRoot = $sis->accounts->get(new \Domain\Finance\ValueObject\AccountId($postingReviewId));
if (
    $splitRefundCorrectionResponse->getStatusCode() !== 200 ||
    $splitRefundRoot->balance()->minor !== -700 ||
    ($splitRefundCorrected["position"] ?? null) !== 13 ||
    $splitRefundRoot->entry(new \Domain\Shared\ValueObject\EntityId($splitRefundAccepted["operation_id"]))[
        "refund_allocations"
    ] !== $splitRefundPlan->values() ||
    $splitRefundRoot->entry(new \Domain\Shared\ValueObject\EntityId($splitRefundCorrected["operation_id"]))[
        "refund_allocations"
    ] !== $splitRefundNewPlan->values() ||
    array_slice($sis->sql->rows("sis_history_events"), 0, count($splitRefundOriginalEvents)) !==
        $splitRefundOriginalEvents
) {
    throw new RuntimeException("The native allocation correction lost original protected facts.");
}
$splitRefundFacts = $sis->sql->rows("sis_history_events");
$splitRefundMalformed = $teachingPost($postingReviewBase . "review/", [
    "type" => "refund",
    "amount_minor" => 200,
    "currency" => "USD",
    "position" => 13,
    "reason" => "Fictional malformed allocation.",
    "refund_allocations" => [["payment_operation_id" => $splitRefundPayment->value, "amount_minor" => "200"]],
]);
if ($splitRefundMalformed->getStatusCode() !== 422 || $sis->sql->rows("sis_history_events") !== $splitRefundFacts) {
    throw new RuntimeException("Malformed refund allocations bypassed HTTP validation.");
}
$splitRefundOversized = $teachingPost($postingReviewBase . "review/", [
    "type" => "refund",
    "amount_minor" => 11,
    "currency" => "USD",
    "position" => 13,
    "reason" => "Fictional oversized allocation.",
    "refund_allocations" => array_fill(0, 11, [
        "payment_operation_id" => $splitRefundPayment->value,
        "amount_minor" => 1,
    ]),
]);
if ($splitRefundOversized->getStatusCode() !== 422 || $sis->sql->rows("sis_history_events") !== $splitRefundFacts) {
    throw new RuntimeException("An oversized refund allocation bypassed bounded HTTP validation.");
}

unset($splitRefundOriginalEvents, $splitRefundFacts);

// Credit prices use the existing definition and registration routes and retain their original input facts.
$sis->access->staff = true;
$sis->access->grants = [];
$sis->clock->time = new DateTimeImmutable("2026-08-10T12:00:00-07:00");
$registrationPriceRuleId = \Domain\Shared\ValueObject\EntityId::generate();
$registrationPriceDefined = $teachingPost("/sis/billing-rules/", [
    "operation_id" => $registrationPriceRuleId->value,
    "term_id" => $sis->term->value,
    "name" => "Fictional registered-credit tuition",
    "kind" => "fee",
    "pricing_basis" => "registered_credit",
    "amount_minor" => 101,
    "currency" => "USD",
    "reason" => "Fictional approved per-credit rate.",
]);
if ($registrationPriceDefined->getStatusCode() !== 201) {
    throw new RuntimeException("The native per-credit definition failed.");
}
$registrationPriceStudent = $sis->student();
$registrationPriceSection = $sis->section(fee: 0);
$sis->sql->update(
    "sis_courses",
    ["credits_milli" => 1500],
    ["id" => $registrationPriceSection->courseId->value],
);
$registrationPriceBefore = $sis->sql->rows("sis_history_events");
$registrationPriceEnrollment = $sis->service->register(
    $registrationPriceStudent->id,
    $registrationPriceSection->id,
);
$registrationPriceAccount = $sis->sql->one("sis_student_accounts", [
    "student_id" => $registrationPriceStudent->id->value,
]);
$registrationPriceStatement = $financeEvidenceGet(
    "/sis/accounts/" . $registrationPriceAccount["id"] . "/",
);
$registrationPriceEntries =
json_decode((string) $registrationPriceStatement->getBody(), true)["entries"] ?? [];
$registrationPriceLines = array_values(
    array_filter(
        $registrationPriceEntries,
        static fn(array $e): bool => isset($e["registration_price"]),
    ),
);
if (
    $registrationPriceStatement->getStatusCode() !== 200 ||
    count($registrationPriceLines) !== 1 ||
    ($registrationPriceLines[0]["minor"] ?? null) !== 152 ||
    ($registrationPriceLines[0]["registration_price"]["credits_milli"] ?? null) !== 1500 ||
    ($registrationPriceLines[0]["registration_price"]["enrollment_id"] ?? null) !==
        $registrationPriceEnrollment->id->value ||
    ($registrationPriceLines[0]["can_correct_amount"] ?? true) !== false ||
    array_slice($sis->sql->rows("sis_history_events"), 0, count($registrationPriceBefore)) !==
        $registrationPriceBefore
) {
    throw new RuntimeException(
        "The native statement lost original registration pricing or allowed an automatic amount replacement.",
    );
}
$registrationPriceHistory = $teachingPost(
    "/sis/accounts/" .
        $registrationPriceAccount["id"] .
        "/entries/" .
        $registrationPriceLines[0]["operation_id"] .
        "/history/",
    [],
);
if (
    $registrationPriceHistory->getStatusCode() !== 200 ||
    !str_contains((string) $registrationPriceHistory->getBody(), "registration_price")
) {
    throw new RuntimeException("The native private history lost retained registration pricing.");
}

unset($registrationPriceBefore);

// Form availability confirmations name the exact reviewed default through the real HTTP boundary.
$sis->access->staff = true;
$sis->access->actor = $originalSubmissionActor;
$availabilityFields = [['key' => 'statement', 'label' => 'Fictional statement', 'type' => 'text']];
$earlierDefault = $formApplications->save(null, $sis->program, 'Earlier default', $availabilityFields, null);
$formApplications->publish($earlierDefault->id, 0);
$currentDefault = $formApplications->save(null, $sis->program, 'Current default', $availabilityFields, null);
$formApplications->publish($currentDefault->id, 0);
$removeDefaultPath = '/sis/forms/programs/' . $sis->program->value . '/disable/';
if (
    $teachingPost($removeDefaultPath, [])->getStatusCode() !== 422
    || $teachingPost($removeDefaultPath, ['form_id' => $earlierDefault->id->value])->getStatusCode() !== 409
    || $formApplications->active($sis->program)->id->value !== $currentDefault->id->value
) {
    throw new RuntimeException('The HTTP removal boundary accepted an omitted or stale reviewed form.');
}
$removeDefaultResponse = $teachingPost($removeDefaultPath, ['form_id' => $currentDefault->id->value]);
if (
    $removeDefaultResponse->getStatusCode() !== 200
    || !str_contains($removeDefaultResponse->getHeaderLine('Cache-Control'), 'no-store')
    || $sis->sql->rows('sis_program_forms', ['program_id' => $sis->program->value]) !== []
    || $formApplications->get($earlierDefault->id)->status !== 'published'
    || $formApplications->get($currentDefault->id)->status !== 'published'
) {
    throw new RuntimeException('The HTTP removal boundary lost its private, retained-definition contract.');
}
// Working admissions casework shares the real private/CSRF pipeline without writing academic events.
$sis->access->staff = true;
$sis->access->actor = $originalSubmissionActor;
$caseworkApplication = $sis->legacyApplication($educationPerson->id, $sis->program, $sis->term)->id;
$caseworkPath = '/sis/applications/' . $caseworkApplication->value . '/casework/';
$caseworkItem = ['key' => 'transcript', 'label' => 'Previous transcript', 'instructions' => 'Arrange delivery.',
    'needed' => true, 'visible' => true, 'status' => 'pending', 'due_on' => ''];
$caseworkPrivate = array_replace($caseworkItem, ['key' => 'private_task', 'label' => 'Private staff task', 'visible' => false]);
$caseworkEvents = EventStoreFixture::historyDigest($sis->sql);
$caseworkResponse = $teachingPost($caseworkPath, ['version' => 0, 'claim' => 'me', 'values' => [
    'office' => 'Admissions', 'private_notes' => 'Fictional private case note.',
    'next_step' => 'Arrange delivery through admissions.', 'items' => [$caseworkItem, $caseworkPrivate],
]]);
if ($caseworkResponse->getStatusCode() !== 200) {
    throw new RuntimeException('Application casework failed its provider/CSRF write boundary.');
}
$caseworkGet = $get->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $caseworkPath));
$caseworkData = json_decode((string) $app->router->match($caseworkGet)->getBody(), true, flags: JSON_THROW_ON_ERROR);
$caseworkPreset = $caseworkData['new_preset_id'];
$caseworkDefinition = array_intersect_key($caseworkItem,
    array_flip(['key', 'label', 'instructions', 'needed', 'visible']));
if ($teachingPost('/sis/admissions/checklists/' . $caseworkPreset . '/', ['version' => 0, 'values' => [
    'name' => 'Fictional reusable checklist', 'program_id' => $sis->program->value,
    'enabled' => true, 'items' => [$caseworkDefinition],
]])->getStatusCode() !== 200) {
    throw new RuntimeException('Checklist preset management failed through the real provider boundary.');
}
$sis->access->actor = $educationOwner;
$sis->access->staff = false;
$sis->access->grants = [];
$caseworkOwnerPath = '/portal/api/applications/' . $caseworkApplication->value . '/next-steps/';
$caseworkOwnerRequest = $get->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $caseworkOwnerPath));
$caseworkOwnerResponse = $app->router->match($caseworkOwnerRequest);
$caseworkOwnerData = json_decode((string) $caseworkOwnerResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($caseworkOwnerResponse->getStatusCode() !== 200 || count($caseworkOwnerData['items'] ?? []) !== 1
    || !str_contains($caseworkOwnerResponse->getHeaderLine('Cache-Control'), 'no-store')
    || str_contains((string) $caseworkOwnerResponse->getBody(), 'Private staff task')
    || str_contains((string) $caseworkOwnerResponse->getBody(), 'Fictional private case note.')) {
    throw new RuntimeException('Applicant next steps did not preserve the staff/private data boundary.');
}
if ($teachingPost($caseworkPath, ['version' => 1, 'claim' => 'me', 'values' => []])->getStatusCode() !== 403) {
    throw new RuntimeException('An applicant could write staff casework.');
}
$sis->access->actor = $originalSubmissionActor;
$sis->access->staff = true;
if ($app->router->match($caseworkOwnerRequest)->getStatusCode() !== 403
    || $caseworkEvents !== EventStoreFixture::historyDigest($sis->sql)
) {
    throw new RuntimeException('Working casework overrode portal ownership or wrote academic history.');
}

// In-portal updates remain reference-only, owner-scoped and protected by the existing CSRF boundary.
$sis->access->actor = $educationOwner;
$sis->access->staff = false;
$updatesRequest = $get->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid/portal/api/admissions-updates/'
));
$updatesResponse = $app->router->match($updatesRequest);
$updatesData = json_decode((string) $updatesResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $updatesResponse->getStatusCode() !== 200 || count($updatesData['items'] ?? []) !== 1
    || ($updatesData['unread_count'] ?? null) !== 1
    || !str_contains($updatesResponse->getHeaderLine('Cache-Control'), 'no-store')
    || str_contains((string) $updatesResponse->getBody(), 'Fictional private case note.')
    || str_contains((string) $updatesResponse->getBody(), 'Arrange delivery')
) {
    throw new RuntimeException('Admission update metadata crossed its private owner boundary.');
}
$updateNotice = $updatesData['items'][0];
$updateReadPath = '/portal/api/admissions-updates/' . $updateNotice['id'] . '/read/';
$updateRead = ['application_id' => $updateNotice['application_id'], 'revision' => $updateNotice['revision']];
if ($teachingPost($updateReadPath, $updateRead)->getStatusCode() !== 200) {
    throw new RuntimeException('The owner could not mark an admission update read with valid CSRF.');
}
$readUpdatesData = json_decode(
    (string) $app->router->match($updatesRequest)->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR
);
if ($readUpdatesData['items'] !== [] || $readUpdatesData['unread_count'] !== 0) {
    throw new RuntimeException('An acknowledged admission update remained unread.');
}
$sis->access->actor = $originalSubmissionActor;
$sis->access->staff = true;
if (
    $teachingPost($updateReadPath, $updateRead)->getStatusCode() !== 403
    || $caseworkEvents !== EventStoreFixture::historyDigest($sis->sql)
) {
    throw new RuntimeException('Staff authority overrode update ownership or changed academic events.');
}
$assigneesRequest = $get->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid/sis/admissions/assignees/'
));
$assigneesResponse = $app->router->match($assigneesRequest);
$assigneesData = json_decode((string) $assigneesResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $assigneesResponse->getStatusCode() !== 200 || ($assigneesData['search_required'] ?? null) !== true
    || !str_contains($assigneesResponse->getHeaderLine('Cache-Control'), 'no-store')
) {
    throw new RuntimeException('Colleague lookup lost its provider or bounded private search contract.');
}

// Connected message shortcuts use the existing Communications permissions and return account labels only.
// The earlier education fixture deliberately omitted a delivery address.
$sis->sql->update(
    'users',
    ['email' => 'fictional-admissions@example.invalid'],
    ['user_id' => $educationOwner->value]
);
$sis->access->actor = $originalSubmissionActor;
$sis->access->staff = true;
foreach (['person' => $educationPerson->id->value, 'application' => $caseworkApplication->value] as $source => $id) {
    $recipientRequest = $get->withUri(new \Laminas\Diactoros\Uri(
        'https://campus.example.invalid/sis/campaigns/recipients/' . $source . '/' . $id . '/'
    ));
    $recipientResponse = $app->router->match($recipientRequest);
    $recipientData = json_decode((string) $recipientResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
    if (
        $recipientResponse->getStatusCode() !== 200 || count($recipientData['items'] ?? []) !== 1
        || $recipientData['items'][0]['user_id'] !== $educationOwner->value
        || array_key_exists('email', $recipientData['items'][0])
        || !str_contains($recipientResponse->getHeaderLine('Cache-Control'), 'no-store')
    ) {
        throw new RuntimeException(
            'The connected recipient route lost its canonical account or private metadata contract.'
        );
    }
}
$sis->access->staff = false;
$sis->access->grants = ['sis:communications:manage', 'sis:person:manage'];
if ($app->router->match($recipientRequest)->getStatusCode() !== 403) {
    throw new RuntimeException('Communications permission overrode the required admissions duty.');
}

// Fictional private uploads cross the real provider, multipart, CSRF and binary-download boundaries.
$sis->access->actor = $educationOwner;
$sis->access->staff = false;
$sis->access->grants = [];
$documentId = \Domain\Shared\ValueObject\EntityId::generate();
$documentPath = '/portal/api/applications/' . $caseworkApplication->value . '/documents/';
$documentBytes = "%PDF-1.4\nFictional HTTP test document.\n%%EOF";
$documentStream = new \Laminas\Diactoros\Stream('php://temp', 'w+');
$documentStream->write($documentBytes);
$documentStream->rewind();
$documentRequest = $post->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $documentPath))
    ->withBody(new \Laminas\Diactoros\Stream('php://temp', 'w+'))
    ->withParsedBody(['upload_id' => $documentId->value])
    ->withUploadedFiles(['document' => new \Laminas\Diactoros\UploadedFile(
        $documentStream,
        strlen($documentBytes),
        UPLOAD_ERR_OK,
        'fictional.pdf',
        'application/pdf'
    )]);
if ($app->router->match($documentRequest)->getStatusCode() !== 403) {
    throw new RuntimeException('A document upload bypassed CSRF.');
}
$documentResponse = $app->router->match($documentRequest->withHeader('X-CSRF-Token', 'fictionalcsrftoken'));
if (
    $documentResponse->getStatusCode() !== 201
    || !str_contains($documentResponse->getHeaderLine('Cache-Control'), 'no-store')
) {
    throw new RuntimeException('A valid private multipart upload failed its real HTTP boundary.');
}
$documentDownload = $get->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid' . $documentPath . $documentId->value . '/download/'
));
if ($app->router->match($documentDownload)->getStatusCode() === 200) {
    throw new RuntimeException('The HTTP boundary downloaded an unscanned file.');
}
$app->make(\Domain\Admissions\Service\AdmissionDocumentWorker::class)->run();
$documentDownloadResponse = $app->router->match($documentDownload);
if (
    $documentDownloadResponse->getStatusCode() !== 200
    || $documentDownloadResponse->getHeaderLine('Content-Type') !== 'application/octet-stream'
    || !str_contains($documentDownloadResponse->getHeaderLine('Content-Disposition'), 'attachment;')
    || $documentDownloadResponse->getHeaderLine('X-Content-Type-Options') !== 'nosniff'
    || !str_contains($documentDownloadResponse->getHeaderLine('Cache-Control'), 'no-store')
    || (string) $documentDownloadResponse->getBody() !== $documentBytes
) {
    throw new RuntimeException('The private owner download lost its safe attachment contract.');
}
$sis->access->actor = $originalSubmissionActor;
$sis->access->staff = true;
if ($app->router->match($documentDownload)->getStatusCode() !== 403) {
    throw new RuntimeException('A staff account overrode the owner-only document route.');
}

$documentRow = $sis->sql->one('sis_admission_documents', ['id' => $documentId->value]);
$documentBase = '/sis/applications/' . $caseworkApplication->value . '/documents/';
$documentControls = $documentBase . $documentId->value . '/retain/';
if (
    $teachingPost($documentControls, ['version' => (int) $documentRow['version'], 'hold' => true,
    'until' => null, 'visible' => false])->getStatusCode() !== 200
) {
    throw new RuntimeException('Custodial document access and retention failed the private CSRF boundary.');
}
$sis->access->actor = $educationOwner;
$sis->access->staff = false;
$sis->access->grants = [];
if ($app->router->match($documentDownload)->getStatusCode() !== 403) {
    throw new RuntimeException('An applicant could still download a restricted staff file.');
}
$sis->access->actor = $originalSubmissionActor;
$sis->access->grants = ['sis:admissions:manage'];
if (
    $teachingPost($documentControls, ['version' => (int) $documentRow['version'] + 1, 'hold' => true,
    'until' => null, 'visible' => true])->getStatusCode() !== 403
) {
    throw new RuntimeException('Ordinary admissions authority changed applicant file access.');
}


// Retain a deliberate evidence choice through the same real reviewed-decision and history routes.
$sis->access->staff = true;
$documentRow = $sis->sql->one('sis_admission_documents', ['id' => $documentId->value]);
$evidenceReviewResponse = $teachingPost('/sis/applications/' . $caseworkApplication->value . '/decision/review/', [
    'decision' => 'accept', 'reason' => 'Fictional evidence-backed HTTP decision.',
    'documents' => [['id' => $documentId->value, 'version' => (int) $documentRow['version']]],
]);
$evidenceReview = json_decode((string) $evidenceReviewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $evidenceReviewResponse->getStatusCode() !== 200
    || ($evidenceReview['evidence'] ?? null) !== [[
        'name' => 'fictional.pdf',
        'id' => $documentId->value,
        'version' => (int) $documentRow['version'],
    ]]
) {
    throw new RuntimeException(
        'The real decision review failed to bind private document selection. HTTP '
        . $evidenceReviewResponse->getStatusCode()
        . ' with response fields ' . implode(', ', array_keys($evidenceReview)) . '.'
    );
}
$evidenceCommitResponse = $teachingPost('/sis/applications/' . $caseworkApplication->value . '/decision/commit/', [
    'review_token' => $evidenceReview['review_token'],
]);
$evidenceHistoryResponse = $app->router->match($get->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid/sis/applications/' . $caseworkApplication->value . '/decision/history/'
)));
$evidenceHistory = json_decode((string) $evidenceHistoryResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $evidenceCommitResponse->getStatusCode() !== 200 || $evidenceHistoryResponse->getStatusCode() !== 200
    || ($evidenceHistory['items'][1]['evidence'] ?? null) !== [['name' => 'fictional.pdf']]
    || str_contains((string) $evidenceHistoryResponse->getBody(), 'sha256')
    || !str_contains($evidenceHistoryResponse->getHeaderLine('Cache-Control'), 'no-store')
) {
    throw new RuntimeException('The real decision routes lost their retained-evidence or private-history contract.');
}

// Staff withdrawal and return-to-review share the real private routes; owners see status only.
$reviewStatePath = '/sis/applications/' . $caseworkApplication->value . '/review-state/';
$reviewStateNoCsrf = $post->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid' . $reviewStatePath . 'review/'
))->withParsedBody(['withdraw' => true, 'reason' => 'Fictional withdrawal request.']);
if ($app->router->match($reviewStateNoCsrf)->getStatusCode() !== 403) {
    throw new RuntimeException('An application withdrawal bypassed CSRF.');
}
$sis->access->staff = false;
$sis->access->grants = ['sis:admissions:manage'];
if (
    $teachingPost($reviewStatePath . 'review/', ['withdraw' => true,
    'reason' => 'Fictional unauthorized request.'])->getStatusCode() !== 403
) {
    throw new RuntimeException('Ordinary admissions duties allowed application withdrawal.');
}
$sis->access->staff = true;
$withdrawalResponse = $teachingPost($reviewStatePath . 'review/', ['withdraw' => true,
    'reason' => 'Fictional protected withdrawal explanation.']);
$withdrawalPreview = json_decode((string) $withdrawalResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($withdrawalResponse->getStatusCode() !== 200 || ($withdrawalPreview['status'] ?? null) !== 'withdrawn') {
    throw new RuntimeException('The real application withdrawal review failed.');
}
$withdrawalResponse = $teachingPost($reviewStatePath . 'commit/', [
    'review_token' => $withdrawalPreview['review_token'],
]);
$withdrawalResult = json_decode((string) $withdrawalResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($withdrawalResponse->getStatusCode() !== 200 || ($withdrawalResult['status'] ?? null) !== 'withdrawn') {
    throw new RuntimeException('The real application withdrawal confirmation failed.');
}
$sis->access->actor = $educationOwner;
$sis->access->staff = false;
$sis->access->grants = [];
$withdrawnOwnerResponse = $app->router->match($get->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid/portal/api/applications/'
)));
$withdrawnOwner = json_decode((string) $withdrawnOwnerResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
$withdrawnOwnedApplication = array_values(array_filter(
    $withdrawnOwner['items'] ?? [],
    static fn(array $item): bool => $item['id'] === $caseworkApplication->value
));
if (
    $withdrawnOwnerResponse->getStatusCode() !== 200 || count($withdrawnOwnedApplication) !== 1
    || $withdrawnOwnedApplication[0]['status'] !== 'withdrawn'
    || str_contains((string) $withdrawnOwnerResponse->getBody(), 'protected withdrawal explanation')
    || !str_contains($withdrawnOwnerResponse->getHeaderLine('Cache-Control'), 'no-store')
    || $withdrawnOwnerResponse->hasHeader('phpdebugbar-id')
) {
    throw new RuntimeException('The owner lost its private application status or received a restricted reason.');
}
$sis->access->actor = $originalSubmissionActor;
$sis->access->staff = true;
$returnResponse = $teachingPost($reviewStatePath . 'review/', ['withdraw' => false,
    'reason' => 'Fictional reconsideration request.']);
$returnPreview = json_decode((string) $returnResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($returnResponse->getStatusCode() !== 200) {
    throw new RuntimeException('The return-to-review preview failed.');
}
$returnResponse = $teachingPost($reviewStatePath . 'commit/', ['review_token' => $returnPreview['review_token']]);
$returnResult = json_decode((string) $returnResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($returnResponse->getStatusCode() !== 200 || ($returnResult['status'] ?? null) !== 'submitted') {
    throw new RuntimeException('Returning to review restored an earlier acceptance.');
}
$reviewStateBeforeRetry = EventStoreFixture::historyDigest($sis->sql);
$retryWithdrawal = $teachingPost($reviewStatePath . 'commit/', ['review_token' => $withdrawalPreview['review_token']]);
if (
    json_decode((string) $retryWithdrawal->getBody(), true, flags: JSON_THROW_ON_ERROR) !== $withdrawalResult
    || $reviewStateBeforeRetry !== EventStoreFixture::historyDigest($sis->sql)
    || $sis->admissions->application($caseworkApplication)->status->value !== 'submitted'
) {
    throw new RuntimeException('An HTTP retry re-applied the original withdrawal after return to review.');
}

// Offers use the same CSRF/private middleware and keep the applicant response separate from admission.
$offerBase = '/sis/applications/' . $caseworkApplication->value . '/offer/';
$offerOwnerBase = '/portal/api/applications/' . $caseworkApplication->value . '/offer/';
$offerDecision = $teachingPost('/sis/applications/' . $caseworkApplication->value . '/decision/review/', [
    'decision' => 'accept', 'reason' => 'Fictional fresh admission decision.',
]);
$offerDecisionData = json_decode((string) $offerDecision->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $offerDecision->getStatusCode() !== 200 || $teachingPost(
        '/sis/applications/' . $caseworkApplication->value . '/decision/commit/',
        ['review_token' => $offerDecisionData['review_token']]
    )->getStatusCode() !== 200
) {
    throw new RuntimeException('The offer fixture could not record its actual fresh admission decision.');
}
$offerPolicy = $app->router->match($get->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid/sis/admission-policy/'
)));
$offerPolicyData = json_decode((string) $offerPolicy->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $offerPolicy->getStatusCode() !== 200 || $teachingPost('/sis/admission-policy/', [
    'area' => 'offers', 'require_acceptance' => true, 'revision' => $offerPolicyData['offers']['revision'],
    ])->getStatusCode() !== 200
) {
    throw new RuntimeException('The institutional offer policy routes did not resolve or save.');
}
$offerNoCsrf = $post->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $offerBase . 'review/'))
    ->withParsedBody(['action' => 'issue']);
if ($app->router->match($offerNoCsrf)->getStatusCode() !== 403) {
    throw new RuntimeException('An admission offer mutation bypassed CSRF.');
}
$offerReview = $teachingPost($offerBase . 'review/', ['action' => 'issue',
    'title' => 'Fictional admission offer', 'message' => 'Welcome to the fictional program.',
    'respond_by' => '', 'reason' => 'Fictional private issue reason.',
]);
$offerReviewData = json_decode((string) $offerReview->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $offerReview->getStatusCode() !== 200 || $teachingPost($offerBase . 'commit/', [
    'review_token' => $offerReviewData['review_token'],
    ])->getStatusCode() !== 200
) {
    throw new RuntimeException('The real offer routes did not review and issue the private letter.');
}
// Staff authority does not allow reading someone else's owner endpoint.
if (
    $app->router->match($get->withUri(new \Laminas\Diactoros\Uri(
        'https://campus.example.invalid' . $offerOwnerBase
    )))->getStatusCode() !== 403
) {
    throw new RuntimeException('Admissions authority bypassed the offer owner boundary.');
}
$sis->access->actor = $educationOwner;
$sis->access->staff = false;
$sis->access->grants = [];
$offerRead = $app->router->match($get->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid' . $offerOwnerBase
)));
$offerReadData = json_decode((string) $offerRead->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $offerRead->getStatusCode() !== 200 || ($offerReadData['offer']['status'] ?? null) !== 'pending'
    || !str_contains($offerRead->getHeaderLine('Cache-Control'), 'no-store')
    || $offerRead->hasHeader('phpdebugbar-id') || str_contains((string) $offerRead->getBody(), 'private issue reason')
) {
    throw new RuntimeException('The applicant offer read lost its ownership, privacy or retained-letter contract.');
}
$ownerOfferReview = $teachingPost($offerOwnerBase . 'review/', ['action' => 'accept']);
$ownerOfferData = json_decode((string) $ownerOfferReview->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $ownerOfferReview->getStatusCode() !== 200 || $teachingPost($offerOwnerBase . 'commit/', [
    'review_token' => $ownerOfferData['review_token'],
    ])->getStatusCode() !== 200 || $sis->admissions->application($caseworkApplication)->status->value !== 'accepted'
) {
    throw new RuntimeException(
        'An owner could not accept their offer, or the response changed the admission decision.'
    );
}
$sis->access->actor = $originalSubmissionActor;
$sis->access->staff = true;

// Applicant withdrawal requests use owner-only routes, independent staff authority and the existing journal.
$withdrawalOwnerBase = '/portal/api/applications/' . $caseworkApplication->value . '/withdrawal/';
$withdrawalStaffBase = '/sis/applications/' . $caseworkApplication->value . '/withdrawal/';
$sis->access->actor = $educationOwner;
$sis->access->staff = false;
$sis->access->grants = [];
$withdrawalNoCsrf = $post->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid' . $withdrawalOwnerBase . 'review/'
))->withParsedBody(['action' => 'request', 'reason' => 'Fictional private applicant request.']);
if ($app->router->match($withdrawalNoCsrf)->getStatusCode() !== 403) {
    throw new RuntimeException('An applicant withdrawal request bypassed CSRF.');
}
$withdrawalEvents = EventStoreFixture::historyDigest($sis->sql);
$withdrawalReviewResponse = $teachingPost($withdrawalOwnerBase . 'review/', [
    'action' => 'request', 'request_id' => null, 'reason' => 'Fictional private applicant request.',
]);
$withdrawalReviewData = json_decode((string) $withdrawalReviewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($withdrawalReviewResponse->getStatusCode() !== 200 || !isset($withdrawalReviewData['review_token'])) {
    throw new RuntimeException('The real applicant withdrawal review could not be prepared.');
}
$withdrawalSentResponse = $teachingPost($withdrawalOwnerBase . 'commit/', [
    'review_token' => $withdrawalReviewData['review_token'],
]);
$withdrawalSent = json_decode((string) $withdrawalSentResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $withdrawalSentResponse->getStatusCode() !== 200 || ($withdrawalSent['status'] ?? null) !== 'pending'
    || $withdrawalEvents !== EventStoreFixture::historyDigest($sis->sql)
    || $sis->admissions->application($caseworkApplication)->status->value !== 'accepted'
) {
    throw new RuntimeException('A working withdrawal request changed formal application history or failed to save.');
}
$sis->access->actor = $originalSubmissionActor;
$sis->access->grants = ['sis:admissions:manage'];
$withdrawalUnauthorized = $teachingPost($withdrawalStaffBase . 'review/', [
    'action' => 'approve', 'request_id' => $withdrawalSent['request_id'], 'reason' => 'Fictional approval.',
]);
if (
    $withdrawalUnauthorized->getStatusCode() !== 403 || $app->router->match($get->withUri(
        new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $withdrawalOwnerBase)
    ))->getStatusCode() !== 403
) {
    throw new RuntimeException('Ordinary admissions duties bypassed withdrawal or owner authority.');
}
$sis->access->staff = true;
$withdrawalQueueResponse = $app->router->match($get->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid/sis/admissions/withdrawal-requests/'
)));
$withdrawalQueue = json_decode((string) $withdrawalQueueResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $withdrawalQueueResponse->getStatusCode() !== 200
    || !in_array($withdrawalSent['request_id'], array_column($withdrawalQueue['items'] ?? [], 'id'), true)
    || str_contains((string) $withdrawalQueueResponse->getBody(), 'private applicant request')
    || !str_contains($withdrawalQueueResponse->getHeaderLine('Cache-Control'), 'no-store')
    || $withdrawalQueueResponse->hasHeader('phpdebugbar-id')
) {
    throw new RuntimeException('The withdrawal worklist leaked private wording or lost its private response contract.');
}
$withdrawalApprovalResponse = $teachingPost($withdrawalStaffBase . 'review/', [
    'action' => 'approve', 'request_id' => $withdrawalSent['request_id'],
    'reason' => 'Your fictional withdrawal request was approved.',
]);
$withdrawalApproval = json_decode((string) $withdrawalApprovalResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $withdrawalApprovalResponse->getStatusCode() !== 200 || $teachingPost($withdrawalStaffBase . 'commit/', [
    'review_token' => $withdrawalApproval['review_token'],
    ])->getStatusCode() !== 200 || $sis->admissions->application($caseworkApplication)->status->value !== 'withdrawn'
) {
    throw new RuntimeException('The real request approval did not record the formal application withdrawal.');
}
$sis->access->actor = $educationOwner;
$sis->access->staff = false;
$sis->access->grants = [];
$withdrawalOwnerRead = $app->router->match($get->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid' . $withdrawalOwnerBase
)));
$withdrawalOwnerData = json_decode((string) $withdrawalOwnerRead->getBody(), true, flags: JSON_THROW_ON_ERROR);
$withdrawalBeforeRetry = EventStoreFixture::historyDigest($sis->sql);
$withdrawalRetry = $teachingPost(
    $withdrawalOwnerBase . 'commit/',
    ['review_token' => $withdrawalReviewData['review_token']]
);
if (
    $withdrawalOwnerRead->getStatusCode() !== 200
    || ($withdrawalOwnerData['items'][0]['response'] ?? null) !== 'Your fictional withdrawal request was approved.'
    || !str_contains($withdrawalOwnerRead->getHeaderLine('Cache-Control'), 'no-store')
    || $withdrawalOwnerRead->hasHeader('phpdebugbar-id')
    || json_decode((string) $withdrawalRetry->getBody(), true, flags: JSON_THROW_ON_ERROR) !== $withdrawalSent
    || $withdrawalBeforeRetry !== EventStoreFixture::historyDigest($sis->sql)
) {
    throw new RuntimeException(
        'The applicant response or its original retry result lost ownership or historical integrity.'
    );
}
$sis->access->actor = $originalSubmissionActor;
$sis->access->staff = true;

require __DIR__ . "/AdmissionDeferralBootChecks.php";

require __DIR__ . "/ApplicationRevisionsBootChecks.php";

// Reviewed cohort changes use the same real providers and private CSRF boundary as the student workspace.
$sis->access->staff = true;
$sis->access->grants = [];
$cohortPerson = $sis->legacyPerson($sis->user(), 'Fictional', 'Cohort confirmation');
$cohortApplication = $sis->legacyApplication($cohortPerson->id, $sis->program,
    new \Domain\Shared\ValueObject\EntityId($yearPlan['terms'][0]['id']));
$sis->legacyAdmissionDecision($cohortApplication->id, true);
$cohortStudent = $sis->legacyStudent($cohortApplication->id);
$cohortAssignment = $sis->sql->rows('sis_student_programs', ['student_id' => $cohortStudent->id->value], 1)[0];
$cohortPath = '/sis/students/' . $cohortStudent->id->value . '/programs/' . $cohortAssignment['id'] . '/catalog/';
$cohortCurrent = json_decode((string) $teachingPost($cohortPath, [])->getBody(), true, flags: JSON_THROW_ON_ERROR);
$cohortProgramReview = json_decode((string) $teachingPost($programDetailsBase . 'publication/review/', [
    'academic_year_id' => $yearPlan['id'], 'reason' => 'Fictional reviewed curriculum update.',
])->getBody(), true, flags: JSON_THROW_ON_ERROR);
$cohortProgramResponse = $teachingPost($programDetailsBase . 'publication/commit/', [
    'review_token' => $cohortProgramReview['review_token'],
]);
if ($cohortProgramResponse->getStatusCode() !== 200) {
    throw new RuntimeException('The cohort HTTP fixture could not publish its curriculum.');
}
$cohortPublication = json_decode((string) $cohortProgramResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
$cohortCommand = ['catalog_id' => $cohortPublication['operation_id'], 'version' => $cohortCurrent['version'],
    'note' => 'Fictional registrar-approved cohort change.'];
$cohortReviewResponse = $teachingPost($cohortPath . 'review/', $cohortCommand);
if ($cohortReviewResponse->getStatusCode() !== 200 ||
    !str_contains($cohortReviewResponse->getHeaderLine('Cache-Control'), 'no-store') ||
    $cohortReviewResponse->hasHeader('phpdebugbar-id')) {
    throw new RuntimeException('The reviewed cohort lost its private provider boundary.');
}
$cohortReviewed = json_decode((string) $cohortReviewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
$cohortCommand += ['operation_id' => $cohortReviewed['operation_id'], 'review_token' => $cohortReviewed['review_token']];
$cohortConfirmed = $teachingPost($cohortPath . 'commit/', $cohortCommand);
$cohortEvents = EventStoreFixture::historyDigest($sis->sql);
$cohortRepeated = $teachingPost($cohortPath . 'commit/', $cohortCommand);
if ($cohortConfirmed->getStatusCode() !== 200 || $cohortRepeated->getStatusCode() !== 200 ||
    (string) $cohortConfirmed->getBody() !== (string) $cohortRepeated->getBody() ||
    !str_contains($cohortConfirmed->getHeaderLine('Cache-Control'), 'no-store') ||
    $cohortConfirmed->hasHeader('phpdebugbar-id') || $cohortEvents !== EventStoreFixture::historyDigest($sis->sql) ||
    $sis->sql->one('sis_student_catalogs', ['assignment_id' => $cohortAssignment['id']])['catalog_id'] !==
        $cohortPublication['operation_id']) {
    throw new RuntimeException('Cohort confirmation, current binding or its original retry lost integrity.');
}

require __DIR__ . '/CourseDropPlanBootChecks.php';
