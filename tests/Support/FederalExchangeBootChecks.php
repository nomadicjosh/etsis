<?php

declare(strict_types=1);

$base = "/sis/federal-exchanges/";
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
            "Federal exchange route privacy or providers failed: " .
                $response->getStatusCode(),
        );
    }
    $body = (string) $response->getBody();
    foreach (
        ["000001234", "2005-03-19", "<CommonRecord", '"wire"', "Applicant"] as $private
    ) {
        if (str_contains($body, $private)) {
            throw new RuntimeException(
                "A federal JSON route exposed a protected wire identity.",
            );
        }
    }
    return json_decode($body, true, flags: JSON_THROW_ON_ERROR);
};
$federal = $federalExchangeFixture;
$student = $federal->f->award["student_id"];
$query = "?" . http_build_query(["student_id" => $student, "year" => 2026]);
if ($decode($read($base . $query))["award_version"] !== 1) {
    throw new RuntimeException(
        "Federal exchange inventory lost its actual approved award.",
    );
}
$input = $federal->f->facts() + [
    "student_id" => $student,
    "year" => 2026,
    "award_version" => 1,
    "reason" => "Fictional actual federal preparation.",
];
$r = $decode($teachingPost($base . "prepare/review/", $input));
$confirmation = $input + array_intersect_key(
    $r,
    array_flip(["file_id", "document_id", "operation_id", "review_token"]),
);
$saved = $decode($teachingPost($base . "prepare/confirm/", $confirmation));
if (
    $saved !== $decode($teachingPost($base . "prepare/confirm/", $confirmation))
) {
    throw new RuntimeException(
        "Federal preparation lost its original atomic receipt.",
    );
}
$file = new \Domain\Shared\ValueObject\EntityId($saved["id"]);
$queueEvents = $federal->f->sis->sql->rows('sis_history_events');
$queue = $decode($read($base . 'queue/?year=2026&filter=pending'));
if (
    count($queue['items']) !== 1 || $queue['items'][0]['id'] !== $file->value ||
    $queue['items'][0]['queue_kind'] !== 'handoff' ||
    isset($queue['items'][0]['preview']) || isset($queue['items'][0]['award']) ||
    $decode($read($base . 'queue/?year=2027&filter=all'))['items'] !== [] ||
    $federal->f->sis->sql->rows('sis_history_events') !== $queueEvents
) {
    throw new RuntimeException('The actual private queue lost its protected source, scope or financial separation.');
}
if ($read($base . 'queue/?year=2026&filter=unqualified')->getStatusCode() !== 422) {
    throw new RuntimeException('The private queue accepted an unsupported work filter.');
}
$reporting = $decode($read($base . 'reporting-queue/?year=2026&filter=pending'));
if (
    $reporting['items'] !== [] || $reporting['year'] !== 2026 ||
    $decode($read($base . 'reporting-queue/?year=2027&filter=all'))['items'] !== [] ||
    $read($base . 'reporting-queue/?year=2026&filter=handoff')->getStatusCode() !== 422 ||
    $federal->f->sis->sql->rows('sis_history_events') !== $queueEvents
) {
    throw new RuntimeException('The reporting route invented credits, funding or an unsupported reporting filter.');
}
$path = $base . $file->value . "/";
if ($read($path . "download/")->getStatusCode() !== 403) {
    throw new RuntimeException(
        "Federal bytes were downloadable before private custody release.",
    );
}
$handoff = [
    "kind" => "handoff",
    "version" => 1,
    "qualified" => true,
    "reason" => "Fictional approved file handoff.",
];
$r = $decode($teachingPost($path . "review/", $handoff));
$decode(
    $teachingPost(
        $path . "confirm/",
        $handoff + [
            "operation_id" => $r["operation_id"],
            "review_token" => $r["review_token"],
        ],
    ),
);
$download = $read($path . "download/");
if (
    $download->getStatusCode() !== 200 ||
    !str_contains(
        $download->getHeaderLine("Content-Disposition"),
        "attachment;",
    ) ||
    !str_contains($download->getHeaderLine("Cache-Control"), "no-store") ||
    $download->hasHeader("phpdebugbar-id") ||
    $download->getHeaderLine("X-Content-Type-Options") !== "nosniff" ||
    (string) $download->getBody() !== $federal->files->read($file)->bytes()
) {
    throw new RuntimeException(
        "Private federal download lost its exact original bytes or privacy headers.",
    );
}
$downloadRequest = $post->withUri(new \Laminas\Diactoros\Uri(
    "https://campus.example.invalid" . $path . "download/",
));
if ($app->router->match($downloadRequest)->getStatusCode() !== 403) {
    throw new RuntimeException("Private federal POST download lost framework CSRF.");
}
$postedDownload = $teachingPost($path . "download/", []);
if (
    $postedDownload->getStatusCode() !== 200 ||
    !str_contains($postedDownload->getHeaderLine("Cache-Control"), "no-store") ||
    $postedDownload->hasHeader("phpdebugbar-id") ||
    (string) $postedDownload->getBody() !== $federal->files->read($file)->bytes()
) {
    throw new RuntimeException("Private federal POST download changed its original bytes or privacy.");
}
$upload = static function (
    #[\SensitiveParameter] string $bytes,
    ?string $target = null,
    int $position = 2,
    ?string $receivedOn = null
) use (
    $app,
    $post,
    $path,
    $federal
) {
    $stream = new \Laminas\Diactoros\Stream("php://memory", "wb+");
    $stream->write($bytes);
    $stream->rewind();
    $request = $post
        ->withUri(
            new \Laminas\Diactoros\Uri(
                "https://campus.example.invalid" . ($target ?? $path) . "response/review/",
            ),
        )
        ->withUploadedFiles([
            "response" => new \Laminas\Diactoros\UploadedFile(
                $stream,
                strlen($bytes),
                UPLOAD_ERR_OK,
                "fictional-cod.xml",
                "application/xml",
            ),
        ])
        ->withHeader('Content-Type', 'multipart/form-data; boundary=fictional-upload')
        ->withParsedBody(array_map(
            static fn(mixed $value): string => is_bool($value) ? ($value ? 'true' : 'false') : (string) $value,
            array_replace($federal->responseFacts(), [
                'version' => $position,
                'received_on' => $receivedOn ?? $federal->responseFacts()['received_on'],
                'reason' => 'Fictional actual COD import.',
            ]),
        ))
        ->withBody(new \Laminas\Diactoros\Stream("php://memory", "wb+"));
    $request->getBody()->rewind();
    if ($app->router->match($request)->getStatusCode() !== 403) {
        throw new RuntimeException(
            "Federal response upload lost framework CSRF.",
        );
    }
    $request->getBody()->rewind();
    $stream->rewind();
    return $app->router->match(
        $request->withHeader("X-CSRF-Token", "fictionalcsrftoken"),
    );
};
if (
    $upload(
        '<!DOCTYPE hostile [<!ENTITY private SYSTEM "file:///etc/passwd">]><hostile>&private;</hostile>',
    )->getStatusCode() !== 422
) {
    throw new RuntimeException(
        "Federal response import accepted an external entity.",
    );
}
$xml = $federal->response($file);
$xml .= "<!--" . str_repeat("x", 65536 - strlen($xml) - 7) . "-->";
$staged = $decode($upload($xml));
$confirmed = $decode(
    $teachingPost(
        $path . "confirm/",
        $staged["input"] + [
            "version" => 2,
            "reason" => "Fictional actual COD import.",
            "operation_id" => $staged["operation_id"],
            "review_token" => $staged["review_token"],
        ],
    ),
);
if (
    $confirmed["version"] !== 3 ||
    $decode($read($path))["status"] !== "accepted"
) {
    throw new RuntimeException(
        "Federal response matching did not retain actual individual acceptance.",
    );
}
require_once __DIR__ . '/PellPostingFixture.php';
$actualCredits = new \Tests\Support\PellPostingFixture($federal->f->pell);
$actualCredits->save(5000);
$financial = $decode($read($base . $query));
if (
    count($financial['disbursements']) !== 1 ||
    $financial['disbursements'][0]['gross_minor'] !== 5000 ||
    $financial['disbursements'][0]['net_minor'] !== 5000 ||
    $financial['disbursements'][0]['disbursed_on'] !== '2027-01-06' ||
    $financial['disbursements'][0]['reductions'] !== [] ||
    isset($financial['disbursements'][0]['disbursement_number'])
) {
    throw new RuntimeException('Federal inventory lost genuine actual credits or invented an agency number.');
}
$reportInput = ['purpose' => 'disbursement', 'student_id' => $student, 'year' => 2026,
    'award_version' => $financial['award_version'], 'origin_id' => $file->value, 'previous_id' => null,
    'number' => 1, 'credit_ids' => [$financial['disbursements'][0]['credit_id']],
    'enrollment_school_code' => '00111111', 'enrollment_status' => 'F', 'enrollment_intensity' => 100,
    'cip_code' => '11.0101', 'cip_year' => 2020, 'credential' => 3, 'special' => 'N',
    'length_unit' => 'years', 'length' => '4.000', 'academic_weeks' => '30.000', 'awareness_on' => '2027-01-06',
    'reference' => 'FICTIONAL.COMPLETE.FEDERAL.INVENTORY', 'reason' => 'Fictional actual report preparation.',
    ...array_fill_keys(\Domain\Aid\ValueObject\PellDisbursementReportRules::FLAGS, true)];
foreach (['previous_id', 'credit_ids', 'origin_id', 'source_qualified'] as $required) {
    $bad = $reportInput;
    unset($bad[$required]);
    if ($teachingPost($base . 'prepare/review/', $bad)->getStatusCode() !== 422) {
        throw new RuntimeException('Actual reporting inferred an omitted required fact.');
    }
}
$reviewedReport = $decode($teachingPost($base . 'prepare/review/', $reportInput));
if (
    $reviewedReport['proposal']['action']['preview']['disbursement']['amount_minor'] !== 5000 ||
    str_contains(json_encode($reviewedReport), '000001234') ||
    isset($reviewedReport['proposal']['action']['request'])
) {
    throw new RuntimeException('Actual report lost its genuine amount or exposed protected wire state.');
}
$confirmReport = $reportInput + array_intersect_key(
    $reviewedReport,
    array_flip(['file_id', 'document_id', 'operation_id', 'review_token'])
);
$reported = $decode($teachingPost($base . 'prepare/confirm/', $confirmReport));
if ($reported !== $decode($teachingPost($base . 'prepare/confirm/', $confirmReport))) {
    throw new RuntimeException('Actual report lost its exact preparation receipt.');
}
$respondReport = static function (
    \Domain\Shared\ValueObject\EntityId $id,
    string $code
) use (
    $decode,
    $teachingPost,
    $upload,
    $federal,
    $base
): void {
    $path = $base . $id->value . '/';
    $handoff = ['kind' => 'handoff', 'version' => 1, 'qualified' => true,
        'reason' => 'Fictional private report custody.'];
    $r = $decode($teachingPost($path . 'review/', $handoff));
    $decode($teachingPost($path . 'confirm/', $handoff + array_intersect_key(
        $r,
        array_flip(['operation_id', 'review_token'])
    )));
    $r = $decode($upload($federal->disbursementResponse($id, $code), $path, 2, '2027-01-06'));
    $decode($teachingPost($path . 'confirm/', $r['input'] + ['version' => 2,
        'reason' => 'Fictional actual COD import.', 'operation_id' => $r['operation_id'],
            'review_token' => $r['review_token']]));
};
$rejectedReport = new \Domain\Shared\ValueObject\EntityId($reported['id']);
$respondReport($rejectedReport, 'R');
$federal->f->sis->clock->time = $federal->f->sis->clock->time->modify('+1 second');
$reportInput['award_version']++;
$reportInput['previous_id'] = $rejectedReport->value;
$r = $decode($teachingPost($base . 'prepare/review/', $reportInput));
$retry = $decode($teachingPost($base . 'prepare/confirm/', $reportInput + array_intersect_key(
    $r,
    array_flip(['file_id', 'document_id', 'operation_id', 'review_token'])
)));
$acceptedReport = new \Domain\Shared\ValueObject\EntityId($retry['id']);
$respondReport($acceptedReport, 'A');
$resolutionPath = $base . $rejectedReport->value . '/';
$resolveInput = ['kind' => 'resolve_retry', 'version' => 3, 'accepted_id' => $acceptedReport->value,
    'reference' => 'FICTIONAL.COMPLETE.RETRY.RESOLUTION', 'reason' => 'Fictional actual accepted retry resolution.',
    ...array_fill_keys(\Domain\Aid\ValueObject\PellFederalRetryRules::FLAGS, true)];
foreach (['accepted_id', 'source_qualified', 'inventory_qualified', 'retry_qualified'] as $required) {
    $bad = $resolveInput;
    unset($bad[$required]);
    if ($teachingPost($resolutionPath . 'review/', $bad)->getStatusCode() !== 422) {
        throw new RuntimeException('Retry resolution inferred an omitted required fact.');
    }
}
$r = $decode($teachingPost($resolutionPath . 'review/', $resolveInput));
if (isset($r['proposal']['action']['basis']) || str_contains(json_encode($r), '000001234')) {
    throw new RuntimeException('Retry resolution exposed a protected source digest or identity.');
}
$confirmResolution = $resolveInput + array_intersect_key($r, array_flip(['operation_id', 'review_token']));
$savedResolution = $decode($teachingPost($resolutionPath . 'confirm/', $confirmResolution));
if (
    $savedResolution !== $decode($teachingPost($resolutionPath . 'confirm/', $confirmResolution)) ||
    $decode($read($resolutionPath))['retry_resolution_current'] !== true
) {
    throw new RuntimeException('Retry resolution lost its exact receipt or current accepted-source verification.');
}
$federal->f->grant('sis:aid:exchange:resolve', false);
if ($teachingPost($resolutionPath . 'confirm/', $confirmResolution)->getStatusCode() !== 403) {
    throw new RuntimeException('Retry resolution exact receipt ignored current independent authority.');
}
$federal->f->grant("sis:aid:exchange:read", false);
if (
    $read($path)->getStatusCode() !== 403 ||
    $read($base . 'queue/?year=2026&filter=all')->getStatusCode() !== 403 ||
    $read($base . 'reporting-queue/?year=2026&filter=all')->getStatusCode() !== 403 ||
    $read($path . "download/")->getStatusCode() !== 403
) {
    throw new RuntimeException(
        "Federal read or download ignored current authority.",
    );
}
