<?php

declare(strict_types=1);

// Actual providers/router/CSRF; only fictional SQLite academic records and an injected local renderer.
$app->delegate(
    \Domain\Transcript\ValueObject\TranscriptIssuer::class,
    static fn() => new \Domain\Transcript\ValueObject\TranscriptIssuer(
        "Fictional University",
        "Fictional campus",
    ),
);
$app->delegate(
    \Domain\Transcript\Service\TranscriptDocumentRenderer::class,
    static fn() => new class implements
        \Domain\Transcript\Service\TranscriptDocumentRenderer
    {
        public function pdf(#[\SensitiveParameter] array $document): string
        {
            return "%PDF-1.4 Fictional private transcript";
        }
        public function html(#[\SensitiveParameter] array $document): string
        {
            return "<p>Fictional academic transcript</p>";
        }
    },
);
$policyPath = '/sis/transcript-policy/';
$policyResponse = $app->router->match($get->withUri(
    new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $policyPath),
));
$policy = json_decode((string) $policyResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $policyResponse->getStatusCode() !== 200 ||
    $policy !== ['revision' => 0, 'checks' => [], 'include_standing' => false, 'standing_definitions' => null,
            'standing_presentation' => ['periods' => 'through_cutoff', 'show_dates' => true],
            'hold_rules' => ['hold_codes' => [], 'balance_limit' => null]] ||
    !str_contains($policyResponse->getHeaderLine('Cache-Control'), 'no-store')
) {
    throw new RuntimeException('The institutional release policy read lost its private provider boundary.');
}
$checkId = \Domain\Shared\ValueObject\EntityId::generate()->value;
$standingChoice = $sis->standingService()->saveDefinition(
    null,
    'SHOW',
    'Fictional transcript annotation',
    false,
    null,
    \Domain\Shared\ValueObject\EntityId::generate(),
);
$choicesPath = $policyPath . 'standings/?search=annotation';
$choicesResponse = $app->router->match($get->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid' . $choicesPath,
))->withQueryParams(['search' => 'annotation']));
$choices = json_decode((string) $choicesResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $choicesResponse->getStatusCode() !== 200 || array_column($choices['items'], 'id') !== [$standingChoice['id']]
    || $choicesResponse->hasHeader('phpdebugbar-id')
    || !str_contains($choicesResponse->getHeaderLine('Cache-Control'), 'private, no-store')
) {
    throw new RuntimeException('Transcript standing choices lost their scoped private lookup.');
}
if (
    $teachingPost($policyPath, ['revision' => 0, 'include_standing' => true, 'checks' => []])->getStatusCode() !== 422
) {
    throw new RuntimeException('A transcript setup command omitted its explicit standing selection.');
}
$policyCommand = ['standing_presentation' => ['periods' => 'effective_at_cutoff', 'show_dates' => false],
    'revision' => 0, 'include_standing' => true, 'standing_definitions' => null, 'checks' => [
    ['id' => $checkId, 'label' => 'Review fictional authorization',
    'details' => 'Use a fictional office record.', 'stage' => 'both']]];
$missingPresentation = $policyCommand;
unset($missingPresentation['standing_presentation']);
$malformedPresentation = $policyCommand;
$malformedPresentation['standing_presentation']['show_dates'] = 'false';
if (
    $teachingPost($policyPath, $missingPresentation)->getStatusCode() !== 422
    || $teachingPost($policyPath, $malformedPresentation)->getStatusCode() !== 422
) {
    throw new RuntimeException('Transcript setup accepted absent or untyped presentation choices.');
}
if (
    $teachingPost($policyPath, $policyCommand)->getStatusCode() !== 200 ||
    $teachingPost($policyPath, $policyCommand)->getStatusCode() !== 409
) {
    throw new RuntimeException('Release-check setup bypassed its expected revision.');
}
$confirmation = ['revision' => 1, 'checks' => [$checkId]];
$student = $sis->student();
$sis->service->register($student->id, $sis->section(20, 0)->id);
$requestId = \Domain\Shared\ValueObject\EntityId::generate();
$sis->sql->insert("sis_transcript_requests", [
    "id" => $requestId->value,
    "student_id" => $student->id->value,
    "owner_user_id" => $sis->admissions->person($student->personId)->ownerUserId
        ->value,
    "delivery" => "pickup",
    "encrypted_recipient" => $sis->dropCipher->seal(""),
    "status" => "pending",
    "requested_at" => $sis->clock->now()->format(DATE_ATOM),
    "version" => 0,
]);
$base = "/sis/transcript-requests/" . $requestId->value;
// The independently opened staff drawer resolves current routing before reading its curated privacy notice.
$privacyRestriction = new \Domain\Student\Restriction(
    \Domain\Shared\ValueObject\EntityId::generate(),
    $student->personId,
    'FERPA',
    0,
    new \Domain\Shared\ValueObject\DateRange($sis->clock->now())
);
$sis->restrictions()->create($privacyRestriction, 'Fictional private directory-request evidence.');
$privacyEvents = $sis->sql->rows('sis_history_events');
$metadataRead = $app->router->match($get->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid/portal/api/transcripts/' . $requestId->value . '/'
)));
$metadata = json_decode((string) $metadataRead->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $metadataRead->getStatusCode() !== 200 || $metadata['id'] !== $requestId->value
    || $metadata['student_id'] !== $student->id->value
) {
    throw new RuntimeException('Transcript metadata did not bind its actual request and student.');
}
$privacyPath = 'https://campus.example.invalid/sis/students/' . $metadata['student_id'] . '/directory-privacy/';
$privacyRead = $app->router->match($get->withUri(new \Laminas\Diactoros\Uri($privacyPath)));
$privacy = json_decode((string) $privacyRead->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $privacyRead->getStatusCode() !== 200 || $privacy['student_id'] !== $student->id->value
    || $privacy['status'] !== 'restricted' || $privacyEvents !== $sis->sql->rows('sis_history_events')
    || str_contains((string) $privacyRead->getBody(), $privacyRestriction->id->value)
    || str_contains((string) $privacyRead->getBody(), 'Fictional private directory-request evidence.')
) {
    throw new RuntimeException('Transcript privacy context changed history or disclosed private restriction evidence.');
}
foreach ([$metadataRead, $privacyRead] as $privateRead) {
    if (
        $privateRead->hasHeader('phpdebugbar-id')
        || !str_contains($privateRead->getHeaderLine('Cache-Control'), 'private, no-store')
    ) {
        throw new RuntimeException('Transcript privacy context lost its private provider boundary.');
    }
}
$sis->access->staff = false;
if ($app->router->match($get->withUri(new \Laminas\Diactoros\Uri($privacyPath)))->getStatusCode() !== 403) {
    throw new RuntimeException('Transcript context granted privacy reads without current student-read authority.');
}
$sis->access->staff = true;
$reviewResponse = $teachingPost($base . "/review/", []);
$review = json_decode(
    (string) $reviewResponse->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR,
);
if (
    $reviewResponse->getStatusCode() !== 200 ||
    !is_string($review["review_token"] ?? null) ||
    ($review['snapshot']['standing']['periods'] ?? null) !== [] ||
    ($review['snapshot']['standing']['presentation'] ?? null) !== $policyCommand['standing_presentation'] ||
    ($review['snapshot']['standing']['through'] ?? null) !== $sis->clock->now()->format('Y-m-d') ||
    ($review['layout']['code'] ?? null) !== 'classic-letter' ||
    array_diff(
        ['classic-letter', 'classic-a4', 'modern-letter', 'modern-a4', 'ceu-letter', 'ceu-a4'],
        array_column($review['layouts'] ?? [], 'code'),
    ) !== []
) {
    throw new RuntimeException(
        "The actual transcript provider failed to issue a private preparation review.",
    );
}
$previewCommand = ['operation_id' => $review['operation_id'], 'revision' => $review['revision'],
    'review_token' => $review['review_token'], 'layout_code' => $review['layout']['code']];
$preview = $teachingPost($base . '/preview/', $previewCommand);
if (
    $preview->getStatusCode() !== 200 ||
    !str_starts_with($preview->getHeaderLine('Content-Type'), 'text/html') ||
    !str_contains($preview->getHeaderLine('Content-Security-Policy'), 'sandbox') ||
    $sis->sql->rows('sis_transcript_documents') !== []
) {
    throw new RuntimeException('The protected layout preview created a document or lost its private transport.');
}
if (
    $teachingPost($base . '/review/', ['layout_code' => 'not-installed'])->getStatusCode() !== 422 ||
    $teachingPost($base . '/preview/', array_replace($previewCommand, ['layout_code' => 'modern-a4']))
        ->getStatusCode() !== 409
) {
    throw new RuntimeException('Unregistered or unreviewed transcript layouts were accepted.');
}
$command = [
    "operation_id" => $review["operation_id"],
    "revision" => $review["revision"],
    "release_reviewed" => true,
];
$missing = $teachingPost($base . "/prepare/", $command);
if (
    $missing->getStatusCode() !== 422 ||
    $sis->sql->rows("sis_transcript_documents") !== []
) {
    throw new RuntimeException("An unreviewed transcript was prepared.");
}
$command["review_token"] = $review["review_token"];
if ($teachingPost($base . "/prepare/", $command)->getStatusCode() !== 422) {
    throw new RuntimeException("Preparation bypassed required institutional checks.");
}
$command["release_confirmation"] = $confirmation;
$prepared = $teachingPost($base . "/prepare/", $command);
$sis->clock->time = $sis->clock->now()->modify("+1 day");
$retried = $teachingPost($base . "/prepare/", $command);
if (
    $prepared->getStatusCode() !== 201 ||
    (string) $prepared->getBody() !== (string) $retried->getBody()
) {
    throw new RuntimeException(
        "An accepted preparation could not return its original expired-review result.",
    );
}
$path = $base . "/documents/" . $review["operation_id"];
$input = [
    "version" => 1,
    "delivered_at" => $sis->clock->now()->format(DATE_ATOM),
    "evidence" => "Fictional private handoff reference",
];
if ($teachingPost($path . "/delivery-review/", $input)->getStatusCode() !== 422) {
    throw new RuntimeException("Delivery review bypassed required institutional checks.");
}
$input["release_confirmation"] = $confirmation;
$deliveryResponse = $teachingPost($path . "/delivery-review/", $input);
$delivery = json_decode(
    (string) $deliveryResponse->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR,
);
if (
    $deliveryResponse->getStatusCode() !== 200 ||
    $sis->sql->rows("sis_transcript_deliveries") !== []
) {
    throw new RuntimeException(
        "Reviewing evidence unexpectedly fulfilled the transcript.",
    );
}
$input["operation_id"] = $delivery["operation_id"];
if ($teachingPost($path . "/deliver/", $input)->getStatusCode() !== 422) {
    throw new RuntimeException("Delivery confirmation bypassed its review.");
}
$input["review_token"] = $delivery["review_token"];
$saved = $teachingPost($path . "/deliver/", $input);
$sis->clock->time = $sis->clock->now()->modify("+1 day");
$again = $teachingPost($path . "/deliver/", $input);
if (
    $saved->getStatusCode() !== 200 ||
    (string) $saved->getBody() !== (string) $again->getBody() ||
    count($sis->sql->rows("sis_transcript_documents")) !== 1 ||
    count($sis->sql->rows("sis_transcript_deliveries")) !== 1
) {
    throw new RuntimeException(
        "Reviewed delivery or its original retry failed.",
    );
}
$input["evidence"] = "A different fictional handoff";
if ($teachingPost($path . "/deliver/", $input)->getStatusCode() !== 409) {
    throw new RuntimeException(
        "An accepted delivery was changed through a retry.",
    );
}
$sis->access->staff = false;
$sis->access->grants = ["sis:transcript:manage"];
if (
    $teachingPost($path . "/delivery-review/", $input)->getStatusCode() !==
        403 ||
    $teachingPost($path . "/pdf/", [])->getStatusCode() !== 403
) {
    throw new RuntimeException(
        "Transcript office access bypassed the academic-read grant.",
    );
}

$sis->access->grants = ['sis:transcript:manage', 'sis:student:read'];
$disabledPolicy = ['standing_presentation' => ['periods' => 'through_cutoff', 'show_dates' => true],
    'revision' => 1, 'checks' => [], 'include_standing' => false, 'standing_definitions' => null];
if (
    $teachingPost($policyPath, $disabledPolicy)->getStatusCode() !== 403
) {
    throw new RuntimeException('Ordinary transcript operators changed institutional policy.');
}
$sis->access->grants[] = 'sis:transcript:policy';
if (
    $teachingPost($policyPath, $disabledPolicy)->getStatusCode() !== 200
) {
    throw new RuntimeException('Explicit policy authority could not update release checks.');
}

$checkResponse = $app->router->match($get->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid/sis/transcript-policy/check-id/'
)));
$checkResult = json_decode((string) $checkResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $checkResponse->getStatusCode() !== 200 ||
    !is_string($checkResult['id'] ?? null) ||
    !str_contains($checkResponse->getHeaderLine('Cache-Control'), 'no-store') ||
    $checkResponse->hasHeader('phpdebugbar-id')
) {
    throw new RuntimeException('Transcript setup identities incorrectly required unrelated financial authority.');
}
new \Domain\Shared\ValueObject\EntityId($checkResult['id']);

if ($teachingPost($policyPath, ['revision' => 2])->getStatusCode() !== 422) {
    throw new RuntimeException('Omitting the checks field silently cleared institutional setup.');
}
