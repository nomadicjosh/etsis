<?php

declare(strict_types=1);

require_once __DIR__ . '/StudentRequirementsFixture.php';
$f = new StudentRequirementsFixture();
$sis = $f->f->sis;
$app->delegate(
    \Qubus\Expressive\Connection::class,
    static fn() => $sis->connection,
);
$app->delegate(
    \Qubus\Expressive\Database::class,
    static fn() => $sis->connection->queryBuilder(),
);
$app->delegate(
    \Infrastructure\Persistence\SqlRecords::class,
    static fn() => $sis->sql,
);
$app->delegate(
    \Domain\Shared\Persistence\UnitOfWork::class,
    static fn() => $sis->transactions,
);
$app->delegate(
    \Domain\Shared\Security\StudentAccess::class,
    static fn() => $sis->access,
);
$app->delegate(\Domain\Shared\Service\Clock::class, static fn() => $sis->clock);
$app->delegate(
    \Domain\Communications\Service\MessageCipher::class,
    static fn() => $f->f->catalog->fixture->cipher,
);
$app->delegate(
    \Infrastructure\EventSourcing\ProtectedEventCodec::class,
    static fn() => new \Infrastructure\EventSourcing\ProtectedEventCodec(
        EventStoreFixture::config($sis->connection->queryBuilder()),
    ),
);
$app->booting(static function () use ($app): void {
    $app->configContainer->getConfigKey("vihzhuo");
    $app->configContainer->setConfigKey("vihzhuo", [
        "router" => ["use_router" => false],
    ]);
});
$kernel->bootstrap();
$app->router->baseMiddleware = [
    "sis.privacy",
    "sis.json",
    "csrf.protection",
    "bind.request",
    "php.debugbar",
];
$send = static function (
    string $path,
    array $body = [],
    bool $csrf = true,
    string $method = "POST",
) use ($app): \Psr\Http\Message\ResponseInterface {
    $request = new \Qubus\Http\ServerRequest([], [], $path, $method)
        ->withHeader("Content-Type", "application/x-www-form-urlencoded")
        ->withHeader("Accept", "application/json")
        ->withHeader(
            "X-CSRF-Token",
            $csrf ? "fictionalcsrftoken" : "invalidtoken",
        )
        ->withAttribute(
            \Codefy\Framework\Http\Middleware\Csrf\CsrfTokenMiddleware::CSRF_SESSION_ATTRIBUTE,
            "fictionalcsrftoken",
        )
        ->withBody(new \Laminas\Diactoros\Stream("php://temp", "w+"));
    $request
        ->getBody()
        ->write(
            http_build_query([
                "_workspace_json" => json_encode(
                    (object) $body,
                    JSON_THROW_ON_ERROR,
                ),
            ]),
        );
    $request->getBody()->rewind();
    $response = $app->router->match($request);
    if (
        !str_contains($response->getHeaderLine("Cache-Control"), "no-store") ||
        !str_contains(
            $response->getHeaderLine("Content-Type"),
            "application/json",
        ) ||
        str_contains((string) $response->getBody(), "phpdebugbar")
    ) {
        throw new RuntimeException(
            "Draft audit routes lost private JSON/debug boundaries.",
        );
    }
    return $response;
};

$digest = static function () use ($sis): string {
    $rows = [];
    foreach (['sis_history_events', 'sis_history_streams', 'sis_history_operations', 'sis_student_requirements',
        'sis_degree_audit_templates', 'sis_course_groups', 'sis_audit'] as $table) {
        $rows[$table] = $sis->sql->rows($table);
    }
    return hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
};
$before = $digest();
$path = '/sis/degree-audits/' . $f->f->degree->value . '/test/';
$body = ['source' => 'draft', 'definition' => $f->f->definition, 'student_id' => $f->student->value,
    'assignment_id' => $f->assignment->value, 'use_group_drafts' => true];
if ($send($path, $body, false)->getStatusCode() !== 403) {
    throw new RuntimeException('A runtime audit bypassed browser CSRF.');
}
$response = $send($path, $body);
$result = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($response->getStatusCode() !== 200 || ($result['mode'] ?? null) !== 'runtime_test' ||
    ($result['status'] ?? null) !== 'review' || ($result['trial_scope'] ?? null) !== [
        'template_id' => $f->f->degree->value, 'student_id' => $f->student->value,
        'assignment_id' => $f->assignment->value, 'source' => 'draft', 'version_id' => null,
        'include_exceptions' => false,
    ]) {
    throw new RuntimeException('Runtime draft testing did not resolve through the actual providers.');
}
$publishedBody = ['source' => 'publication', 'version_id' => $f->version->value,
    'student_id' => $f->student->value, 'assignment_id' => $f->assignment->value];
if ($send($path, $publishedBody, false)->getStatusCode() !== 403) {
    throw new RuntimeException('A published runtime test bypassed CSRF.');
}
$response = $send($path, $publishedBody);
$result = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($response->getStatusCode() !== 200 || ($result['context']['source'] ?? null) !== 'publication' ||
    ($result['context']['requirements_version_id'] ?? null) !== $f->version->value) {
    throw new RuntimeException('Published runtime testing did not retain its selected version.');
}
foreach ([['definition' => $f->f->definition], ['use_group_drafts' => true], ['use_group_drafts' => false]] as $override) {
    if ($send($path, $publishedBody + $override)->getStatusCode() !== 422) {
        throw new RuntimeException('A published runtime test accepted a draft override.');
    }
}
if ($send($path, $body + ['include_exceptions' => true])->getStatusCode() !== 422) {
    throw new RuntimeException('An approved-exception test accepted a working draft.');
}
if ($before !== $digest()) {
    throw new RuntimeException('Baseline runtime tests changed retained records.');
}
$approvedBody = $publishedBody + ['include_exceptions' => true];
if ($send($path, $approvedBody, false)->getStatusCode() !== 403) {
    throw new RuntimeException('Approved-exception testing bypassed CSRF.');
}
$approvedBefore = $digest();
$response = $send($path, $approvedBody);
$result = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($response->getStatusCode() !== 200 || ($result['exceptions_applied'] ?? true) !== false ||
    ($result['status'] ?? null) !== 'needs_selection' ||
    ($result['exception_mode'] ?? null) !== 'assigned_publications' || $approvedBefore !== $digest()) {
    throw new RuntimeException('Assigned-publication testing lost its read-only provider contract.');
}
$sis->access->staff = false;
foreach ([['sis:catalog:manage'], ['sis:student:read']] as $grants) {
    $sis->access->grants = $grants;
    if ($send($path, $body)->getStatusCode() !== 403 || $send($path, $publishedBody)->getStatusCode() !== 403 ||
        $send($path, $approvedBody)->getStatusCode() !== 403) {
        throw new RuntimeException('Runtime audit lost its dual office permission boundary.');
    }
}
if ($approvedBefore !== $digest()) {
    throw new RuntimeException('Runtime audit changed a draft, student selection or event history.');
}

// Specialization requirements use the same authoring, publication and trial services under a distinct scope.
$sis->access->staff = true;
$sis->access->grants = [];
$specialization = $app->make(\Domain\Catalog\Service\ProgramSpecializationService::class)->save(
    $sis->program, null, null, 'DATA', 'Fictional retained data path', null, true,
);
$specializationBase = '/sis/programs/' . $sis->program->value . '/specializations/' .
    $specialization['id'] . '/degree-audits/';
$openData = ['academic_year_id' => $f->f->year->value];
if ($send($specializationBase . 'open/', $openData, false)->getStatusCode() !== 403) {
    throw new RuntimeException('Specialization authoring bypassed browser CSRF.');
}
$openedResponse = $send($specializationBase . 'open/', $openData);
$opened = json_decode((string) $openedResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($openedResponse->getStatusCode() !== 200 || ($opened['specialization_id'] ?? null) !== $specialization['id']) {
    throw new RuntimeException('Specialization scope did not resolve through the actual repository/provider.');
}
$specializationPath = '/sis/degree-audits/' . $opened['id'] . '/';
if ($send($specializationPath . 'save/', ['revision' => 0, 'definition' => $f->f->definition])->getStatusCode() !== 200) {
    throw new RuntimeException('Specialization requirements did not use the shared draft save.');
}
$programs = $app->make(\Domain\Catalog\Service\ProgramPublicationService::class);
$programReview = $programs->review($sis->program, $f->f->year, 'Fictional offered program approval.');
$programReceipt = $programs->publish($sis->program, $programReview['review_token']);
$reviewResponse = $send($specializationPath . 'review/', ['reason' => 'Fictional protected specialization publication.']);
$specializationReview = json_decode((string) $reviewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($reviewResponse->getStatusCode() !== 200 || ($specializationReview['specialization']['code'] ?? null) !== 'DATA') {
    throw new RuntimeException('Specialization review lost its retained program context.');
}
$confirmedResponse = $send($specializationPath . 'publish/', ['review_token' => $specializationReview['review_token']]);
$confirmed = json_decode((string) $confirmedResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($confirmedResponse->getStatusCode() !== 200 ||
    $send($specializationPath . 'publish/', ['review_token' => $specializationReview['review_token']])->getStatusCode() !== 200) {
    throw new RuntimeException('Specialization publication or exact retry failed.');
}
$historyResponse = $send($specializationPath . 'versions/');
if ($historyResponse->getStatusCode() !== 200 ||
    str_contains((string) $historyResponse->getBody(), 'Fictional protected specialization publication.')) {
    throw new RuntimeException('Specialization history exposed protected publication context.');
}
$specializationTest = $send($specializationPath . 'test/', [
    'source' => 'publication', 'version_id' => $confirmed['operation_id'],
    'student_id' => $f->student->value, 'assignment_id' => $f->assignment->value,
]);
$specializationResult = json_decode((string) $specializationTest->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($specializationTest->getStatusCode() !== 200 ||
    ($specializationResult['context']['specialization']['id'] ?? null) !== $specialization['id']) {
    throw new RuntimeException('Specialization runtime testing lost its component scope.');
}
$sis->access->staff = false;
$sis->access->grants = ['sis:student:read'];
if ($send($specializationBase . 'page/')->getStatusCode() !== 403 ||
    $send($specializationBase . 'open/', $openData)->getStatusCode() !== 403 ||
    $send($specializationPath, [], method: 'GET')->getStatusCode() !== 403) {
    throw new RuntimeException('Student-read authority exposed specialization authoring.');
}
$sis->access->staff = true;
$sis->access->grants = [];

// Bind the fictional pursuit explicitly before assigning a specialization from this retained program.
$catalogs = new \Infrastructure\Persistence\Repository\SqlCatalogYearRepository($sis->sql);
$sis->transactions->run(static function () use ($sis, $f, $catalogs, $programReceipt): void {
    $sis->sql->lock('sis_students', $f->student->value, 'id');
    $catalogs->bind($f->assignment, new \Domain\Shared\ValueObject\EntityId($programReceipt['operation_id']),
        $catalogs->binding($f->assignment)['version']);
});
$choicePath = '/sis/students/' . $f->student->value . '/programs/' . $f->assignment->value . '/specializations/';
$view = json_decode((string) $send($choicePath, [], method: 'GET')->getBody(), true, flags: JSON_THROW_ON_ERROR);
$choiceReview = json_decode((string) $send($choicePath . 'review/', [
    'revision' => $view['revision'], 'specialization_ids' => [$specialization['id']], 'reason' => 'Fictional student choice.',
])->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($send($choicePath . 'commit/', ['review_token' => $choiceReview['review_token']])->getStatusCode() !== 200) {
    throw new RuntimeException('Student specialization selection did not resolve through the actual providers.');
}
$assignmentPath = $choicePath . $specialization['id'] . '/requirements/';
if ($send($assignmentPath . 'choices/', [], false)->getStatusCode() !== 403) {
    throw new RuntimeException('The requirements chooser bypassed browser CSRF.');
}
$chooserResponse = $send($assignmentPath . 'choices/');
$chooser = json_decode((string) $chooserResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($chooserResponse->getStatusCode() !== 200 || ($chooser['items'][0]['assignable'] ?? false) !== true) {
    throw new RuntimeException('The requirements chooser did not resolve a matching retained publication.');
}
$requirementData = ['revision' => $chooser['revision'], 'template_id' => $opened['id'],
    'requirements_version_id' => $confirmed['operation_id'], 'reason' => 'Fictional protected requirements assignment.'];
if ($send($assignmentPath . 'review/', $requirementData, false)->getStatusCode() !== 403) {
    throw new RuntimeException('Requirements review bypassed browser CSRF.');
}
$assignmentReviewResponse = $send($assignmentPath . 'review/', $requirementData);
$assignmentReview = json_decode((string) $assignmentReviewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($assignmentReviewResponse->getStatusCode() !== 200 || !isset($assignmentReview['review_token'])) {
    throw new RuntimeException('Requirements review did not resolve through the actual providers.');
}
$commitData = ['review_token' => $assignmentReview['review_token']];
if ($send($assignmentPath . 'commit/', $commitData, false)->getStatusCode() !== 403) {
    throw new RuntimeException('Requirements confirmation bypassed browser CSRF.');
}
$accepted = $send($assignmentPath . 'commit/', $commitData);
if ($accepted->getStatusCode() !== 200 || (string) $send($assignmentPath . 'commit/', $commitData)->getBody() !== (string) $accepted->getBody()) {
    throw new RuntimeException('Requirements confirmation lost its original retry result.');
}
$sis->access->staff = false;
$sis->access->grants = ['sis:student:read'];
$read = $send($assignmentPath, [], method: 'GET');
$assigned = json_decode((string) $read->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($read->getStatusCode() !== 200 || ($assigned['requirements']['version_id'] ?? null) !== $confirmed['operation_id'] ||
    ($assigned['can_manage'] ?? true) !== false) {
    throw new RuntimeException('Read-only student staff could not inspect the exact assigned requirements.');
}
$progressBefore = $digest();
$combinedPath = '/sis/students/' . $f->student->value . '/programs/' . $f->assignment->value . '/degree-requirements/combined/';
if ($send($combinedPath, [], false)->getStatusCode() !== 403) {
    throw new RuntimeException('Combined curriculum review bypassed browser CSRF.');
}
$unassignedCombined = json_decode((string) $send($combinedPath)->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (($unassignedCombined['status'] ?? null) !== 'needs_selection' || $progressBefore !== $digest()) {
    throw new RuntimeException('A combined review inferred an unassigned degree.');
}
$sis->access->staff = true;
$f->assign();
$sis->access->staff = false;
$progressBefore = $digest();
$unknownCombined = json_decode((string) $send($combinedPath)->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (($unknownCombined['status'] ?? null) !== 'needs_review' || $progressBefore !== $digest()) {
    throw new RuntimeException('An earlier unversioned degree borrowed current combined policy or changed records.');
}
$sis->access->staff = true;
$f->version = new \Domain\Shared\ValueObject\EntityId($f->f->publishDegree()['operation_id']);
$f->assign();
$sis->access->staff = false;
$progressBefore = $digest();
$combinedResponse = $send($combinedPath);
$combinedResult = json_decode((string) $combinedResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($combinedResponse->getStatusCode() !== 200 || ($combinedResult['status'] ?? null) !== 'review' ||
    ($combinedResult['mode'] ?? null) !== 'combined_curriculum' || count($combinedResult['components'] ?? []) !== 2 ||
    $progressBefore !== $digest()) {
    throw new RuntimeException('Combined curriculum review lost scope, provider wiring or read-only behavior.');
}
$sis->access->staff = true;
$assignedTrial = $send($path, [
    'source' => 'publication', 'version_id' => $f->version->value,
    'student_id' => $f->student->value, 'assignment_id' => $f->assignment->value, 'include_exceptions' => true,
    'companions' => [['template_id' => $opened['id'], 'source' => 'publication',
        'version_id' => $confirmed['operation_id']]],
]);
$sis->access->staff = false;
$assignedResult = json_decode((string) $assignedTrial->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($assignedTrial->getStatusCode() !== 200 || ($assignedResult['exceptions_applied'] ?? false) !== true ||
    ($assignedResult['mode'] ?? null) !== 'runtime_combined_test' ||
    ($assignedResult['sharing_source'] ?? null) !== 'published_program' || $progressBefore !== $digest()) {
    throw new RuntimeException('Assigned-publication trials lost canonical sharing or changed records.');
}
if ($send($assignmentPath . 'progress/', [], false)->getStatusCode() !== 403) {
    throw new RuntimeException('Specialization progress bypassed browser CSRF.');
}
$progressResponse = $send($assignmentPath . 'progress/');
$progressResult = json_decode((string) $progressResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($progressResponse->getStatusCode() !== 200 || ($progressResult['mode'] ?? null) !== 'assigned_specialization' ||
    ($progressResult['context']['requirements_version_id'] ?? null) !== $confirmed['operation_id'] ||
    ($progressResult['context']['specialization']['id'] ?? null) !== $specialization['id'] || $progressBefore !== $digest()) {
    throw new RuntimeException('Specialization progress lost its retained scope or changed academic records.');
}
foreach (['choices/' => [], 'review/' => $requirementData, 'commit/' => $commitData] as $suffix => $data) {
    if ($send($assignmentPath . $suffix, $data)->getStatusCode() !== 403) {
        throw new RuntimeException('Read-only student staff assigned specialization requirements.');
    }
}
$sis->access->grants = ['sis:catalog:manage', 'sis:degree-audit:assign'];
if ($send($assignmentPath, [], method: 'GET')->getStatusCode() !== 403 ||
    $send($assignmentPath . 'progress/')->getStatusCode() !== 403 ||
    $send($combinedPath)->getStatusCode() !== 403) {
    throw new RuntimeException('Catalog/assignment authority bypassed private student-read permissions.');
}
$sis->access->staff = true;
$sis->access->grants = [];
$adjustmentsPath = $choicePath . $specialization['id'] . '/adjustments/';
$scoped = json_decode((string) $send($adjustmentsPath, [], method: 'GET')->getBody(), true, flags: JSON_THROW_ON_ERROR);
$target = $scoped['targets'][0];
$exceptionData = ['definition' => ['kind' => 'minimum', 'group_id' => $target['group_id'],
    'minimum' => $target['minimum'], 'required_milli' => $target['original_milli'] - ($target['minimum'] === 'min_courses' ? 1000 : 1)],
    'reason' => 'Fictional scoped exception through actual providers.'];
$before = $digest();
if ($send($adjustmentsPath . 'review/', $exceptionData, false)->getStatusCode() !== 403 || $digest() !== $before) {
    throw new RuntimeException('Scoped exception review bypassed CSRF or changed records.');
}
$scopedReviewResponse = $send($adjustmentsPath . 'review/', $exceptionData);
$scopedReview = json_decode((string) $scopedReviewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($scopedReviewResponse->getStatusCode() !== 200 || !isset($scopedReview['review_token'])) {
    throw new RuntimeException('Scoped exception review failed through actual providers.');
}
$scopedCommit = ['review_token' => $scopedReview['review_token']];
if ($send($adjustmentsPath . 'commit/', $scopedCommit, false)->getStatusCode() !== 403 ||
    $send($adjustmentsPath . 'commit/', $scopedCommit)->getStatusCode() !== 200) {
    throw new RuntimeException('Scoped confirmation lost its CSRF or component binding.');
}
$degreeAdjustmentPath = '/sis/students/' . $f->student->value . '/programs/' . $f->assignment->value . '/degree-adjustments/';
if ($send($degreeAdjustmentPath . 'commit/', $scopedCommit)->getStatusCode() !== 422) {
    throw new RuntimeException('Scoped approval token was accepted through another component.');
}
$course = $f->f->groupDefinition['courses'][0];
$routingData = ['definition' => ['kind' => 'component_route', 'course_id' => $course['course_id'],
    'course_version_id' => $course['version_id'], 'target_version_id' => $confirmed['operation_id']],
    'reason' => 'Fictional combined course route.'];
$routeReview = json_decode((string) $send($degreeAdjustmentPath . 'review/', $routingData)->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($send($degreeAdjustmentPath . 'commit/', ['review_token' => $routeReview['review_token']])->getStatusCode() !== 200 ||
    $send($degreeAdjustmentPath . 'routing/', [], method: 'GET')->getStatusCode() !== 200) {
    throw new RuntimeException('Combined course routing did not resolve through actual providers.');
}
$revoke = json_decode((string) $send($adjustmentsPath . 'revoke-review/', [
    'adjustment_id' => $scopedReview['adjustment']['adjustment_id'], 'reason' => 'Fictional scoped revocation.',
])->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($send($adjustmentsPath . 'commit/', ['review_token' => $revoke['review_token']])->getStatusCode() !== 200) {
    throw new RuntimeException('Scoped revocation did not resolve through actual providers.');
}
$sis->access->staff = false;
$sis->access->grants = ['sis:student:read'];
if ($send($adjustmentsPath . 'review/', $exceptionData)->getStatusCode() !== 403) {
    throw new RuntimeException('Student-read authority granted exception approval authority.');
}
$sis->access->grants = [];
$sis->access->actor = $sis->admissions->person($sis->admissions->student($f->student)->personId)->ownerUserId;
$portalPath = '/portal/api/students/' . $f->student->value . '/programs/' . $f->assignment->value . '/degree-progress/';
$portalResponse = $send($portalPath);
$portalProgress = json_decode((string) $portalResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($portalResponse->getStatusCode() !== 200 || ($portalProgress['mode'] ?? null) !== 'combined_curriculum' ||
    str_contains((string) $portalResponse->getBody(), 'context_hash')) {
    throw new RuntimeException('Owned portal specialization progress lost its curated shared calculation.');
}
$sis->access->staff = true;
$lookup = ['course_id' => $course['course_id'], 'course_version_id' => $course['version_id']];
foreach ([$degreeAdjustmentPath, $adjustmentsPath] as $base) {
    $before = $digest();
    if ($send($base . 'placement-groups/', $lookup, false)->getStatusCode() !== 403) {
        throw new RuntimeException('Rule placement lookup bypassed browser CSRF.');
    }
    $response = $send($base . 'placement-groups/', $lookup);
    $result = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
    if ($response->getStatusCode() !== 200 || !array_key_exists('placement_groups', $result) || $before !== $digest()) {
        throw new RuntimeException('Rule placement lookup lost private read-only provider resolution.');
    }
    if ($send($base . 'placement-work/', ['course_id' => $course['course_id']], false)->getStatusCode() !== 403) {
        throw new RuntimeException('Supporting coursework lookup bypassed browser CSRF.');
    }
    $response = $send($base . 'placement-work/', ['course_id' => $course['course_id']]);
    $work = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
    if ($response->getStatusCode() !== 200 || !array_key_exists('items', $work) || $before !== $digest() ||
        !str_contains($response->getHeaderLine('Cache-Control'), 'no-store')) {
        throw new RuntimeException('Supporting coursework lookup lost bounded private read-only provider resolution.');
    }
}
$sis->access->staff = false;
$sis->access->grants = ['sis:student:read'];
if ($send($degreeAdjustmentPath . 'placement-groups/', $lookup)->getStatusCode() !== 403) {
    throw new RuntimeException('Student-read authority granted placement approval discovery.');
}
if ($send($degreeAdjustmentPath . 'placement-work/', ['course_id' => $course['course_id']])->getStatusCode() !== 403) {
    throw new RuntimeException('Student-read authority granted supporting coursework approval discovery.');
}
