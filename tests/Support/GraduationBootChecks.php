<?php

declare(strict_types=1);

use Psr\Http\Message\ResponseInterface;

$f = $graduationFixture;
$base =
"/sis/students/" .
$f->curriculum->student->value .
"/programs/" .
$f->curriculum->assignment->value .
"/graduation/";
$owner =
"/portal/api/students/" .
$f->curriculum->student->value .
"/programs/" .
$f->curriculum->assignment->value .
"/graduation/";
$read = static function (string $path) use ($app, $get): array {
    $response = $app->router->match(
        $get->withUri(new \Laminas\Diactoros\Uri($path)),
    );
    if (
        $response->getStatusCode() !== 200 ||
        !str_contains($response->getHeaderLine("Cache-Control"), "no-store") ||
        $response->hasHeader("phpdebugbar-id")
    ) {
        throw new RuntimeException(
            "Graduation read lost private route protection.",
        );
    }
    return json_decode(
        (string) $response->getBody(),
        true,
        flags: JSON_THROW_ON_ERROR,
    );
};
if (!$read($base)["can_review"]) {
    throw new RuntimeException(
        "Authorized eligibility reviewer was not recognized.",
    );
}
$review = $teachingPost($base . "review/", [
    "action" => "eligibility",
    "request" => [
        "proposal" => $f->proposal,
        "attested" => true,
        "history_acknowledged" => true,
    ],
    "reason" => "Fictional graduation clearance.",
]);
if ($review->getStatusCode() !== 200) {
    throw new RuntimeException("Graduation eligibility review failed.");
}
$review = json_decode(
    (string) $review->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR,
);
if ($teachingPost($base . "confirm/", $review)->getStatusCode() !== 200) {
    throw new RuntimeException("Graduation eligibility confirmation failed.");
}
$group = $teachingPost("/sis/graduation-conferral/review/", [
    "candidates" => [
        [
            "student_id" => $f->curriculum->student->value,
            "pursuit_id" => $f->curriculum->assignment->value,
        ],
    ],
    "reason" => "Fictional authorized ceremony.",
]);
if ($group->getStatusCode() !== 200) {
    throw new RuntimeException("Group conferral review failed.");
}
$group = json_decode(
    (string) $group->getBody(),
    true,
    flags: JSON_THROW_ON_ERROR,
);
if (
    $teachingPost(
        "/sis/graduation-conferral/confirm/",
        $group,
    )->getStatusCode() !== 200
) {
    throw new RuntimeException("Group conferral confirmation failed.");
}
// Actual report providers consume the minimal current graduation projection, never raw evaluation evidence.
$graduationPursuit = $f->curriculum->assignment->value;
$graduationDefinition = ['dataset' => 'graduation', 'columns' => [
    ['field' => 'pursuit_id', 'label' => 'Pursuit', 'aggregate' => 'none'],
    ['field' => 'status', 'label' => 'Recorded status', 'aggregate' => 'none'],
    ['field' => 'credential_title', 'label' => 'Credential', 'aggregate' => 'none'],
    ['field' => 'awarded_on', 'label' => 'Award date', 'aggregate' => 'none'],
]];
$catalog = $read('/sis/report-studio/catalog/');
if (!isset(array_column($catalog['datasets'], null, 'id')['graduation'])) {
    throw new RuntimeException('Authorized Report Studio did not offer actual recorded graduation facts.');
}
$unsafeReport = $post->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid/sis/report-studio/preview/'))
    ->withBody(new \Laminas\Diactoros\Stream('php://temp', 'w+'));
$unsafeReport->getBody()->write(http_build_query([
    '_workspace_json' => json_encode(['definition' => $graduationDefinition]),
]));
$unsafeReport->getBody()->rewind();
if ($app->router->match($unsafeReport)->getStatusCode() !== 403) {
    throw new RuntimeException('Graduation reporting bypassed framework CSRF.');
}
$graduationPreview = static function () use ($teachingPost, $graduationDefinition): ResponseInterface {
    return $teachingPost('/sis/report-studio/preview/', ['definition' => $graduationDefinition, 'offset' => 0]);
};
$preview = $graduationPreview();
$graduationRows = json_decode((string) $preview->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $preview->getStatusCode() !== 200
    || ($graduationRows['items'][0] ?? null) !== [
        'c0' => $graduationPursuit, 'c1' => 'conferred',
        'c2' => $f->proposal['title'], 'c3' => $f->proposal['awarded_on'],
    ] || !str_contains($preview->getHeaderLine('Cache-Control'), 'no-store')
    || $preview->hasHeader('phpdebugbar-id') || str_contains((string) $preview->getBody(), 'attested')
) {
    throw new RuntimeException('Real graduation reporting lost private/current credential facts.');
}
$graduationReport = \Domain\Shared\ValueObject\EntityId::generate()->value;
$saveReport = $teachingPost('/sis/report-studio/save/', ['report_id' => $graduationReport,
    'operation_id' => $graduationReport, 'version' => -1, 'name' => 'Fictional graduation report',
    'definition' => $graduationDefinition]);
$reportPath = '/sis/report-studio/' . $graduationReport . '/';
$reportRun = $teachingPost($reportPath . 'run/', ['offset' => 0]);
$reportPage = json_decode((string) $reportRun->getBody(), true, flags: JSON_THROW_ON_ERROR);
$exportPage = ['offset' => 0, 'export_revision' => $reportPage['export_revision']];
$reportCsv = $teachingPost($reportPath . 'export/', $exportPage);
if (
    $saveReport->getStatusCode() !== 201 || $reportCsv->getStatusCode() !== 200
    || !str_contains((string) $reportCsv->getBody(), $f->proposal['title'])
    || !str_contains($reportCsv->getHeaderLine('Cache-Control'), 'no-store')
) {
    throw new RuntimeException('Actual saved graduation report lost private CSV fidelity.');
}
$sis->sql->execute('DELETE FROM sis_graduation_report_index WHERE id = ?', [$graduationPursuit]);
if (
    $graduationPreview()->getStatusCode() !== 422
    || $teachingPost($reportPath . 'export/', $exportPage)->getStatusCode() !== 422
) {
    throw new RuntimeException('Missing graduation reporting coverage returned partial preview or CSV.');
}
$graduationTables = ['sis_history_events', 'sis_history_streams', 'sis_history_operations',
    'sis_graduation_cases', 'sis_student_programs', 'sis_academic_credits'];
$graduationFacts = array_map($sis->sql->rows(...), $graduationTables);
$graduationCommand = new \Symfony\Component\Console\Tester\CommandTester(
    $kernel->all()['sis:projections:graduation-reports'],
);
$sis->connection->pdo->exec('PRAGMA query_only = ON');
if (
    $graduationCommand->execute(['--pursuit' => $graduationPursuit, '--json' => true]) !== 3
    || json_decode($graduationCommand->getDisplay(), true, flags: JSON_THROW_ON_ERROR)['status']
    !== 'needs_reconciliation'
) {
    throw new RuntimeException('Default graduation reporting inspection wrote data or could not resolve providers.');
}
$sis->connection->pdo->exec('PRAGMA query_only = OFF');
$head = $sis->sql->one('sis_history_streams', ['stream_type' => 'graduation', 'aggregate_id' => $graduationPursuit]);
$event = $sis->sql->one('sis_history_events', ['stream_id' => $head['id'], 'position' => $head['version']]);
$extra = array_replace($event, [
    'id' => \Domain\Shared\ValueObject\EntityId::generate()->value,
    'event_id' => \Domain\Shared\ValueObject\EntityId::generate()->value,
    'position' => (int) $head['version'] + 1,
]);
$sis->sql->insert('sis_history_events', $extra);
$unsafeJournal = array_map($sis->sql->rows(...), $graduationTables);
foreach ([[], ['--apply' => true]] as $extraOptions) {
    $code = $graduationCommand->execute($extraOptions + ['--pursuit' => $graduationPursuit, '--json' => true]);
    $result = json_decode($graduationCommand->getDisplay(), true, flags: JSON_THROW_ON_ERROR);
    if (
        $code !== 1 || $result !== [
            'status' => 'not_verified', 'failure_kind' => 'journal_integrity', 'chain_check' => 'chain_continuity',
        ] || $unsafeJournal !== array_map($sis->sql->rows(...), $graduationTables) ||
        $sis->sql->rows('sis_graduation_report_index', ['id' => $graduationPursuit]) !== []
    ) {
        throw new RuntimeException('Graduation report recovery accepted or changed a journal row beyond the head.');
    }
}
$sis->sql->execute('DELETE FROM sis_history_events WHERE id = ?', [$extra['id']]);
$recoveryConsole = $kernel->all()['sis:projections:graduation-reports']->getApplication();
$recoveryAutoExit = $recoveryConsole->isAutoExitEnabled();
$recoveryConsole->setAutoExit(false);
$recoveryMode = \Application\Provider\MaintenanceServiceProvider::mode($app);
$recoveryMode->down();
try {
    $recoveryCases = [
        [['--events' => '1', '--apply' => true], 3, 'limited'],
        [['--after' => $graduationPursuit], 2, 'invalid_input'],
        [['--events' => '0'], 2, 'invalid_input'],
        [['--apply' => true], 0, 'applied'],
        [[], 0, 'ready'],
    ];
    foreach ($recoveryCases as [$options, $exit, $status]) {
        $output = new \Symfony\Component\Console\Output\BufferedOutput();
        $code = $kernel->handle(new \Symfony\Component\Console\Input\ArrayInput($options + [
            'command' => 'sis:projections:graduation-reports', '--pursuit' => $graduationPursuit, '--json' => true,
        ]), $output);
        $text = $output->fetch();
        if (
            $code !== $exit || json_decode($text, true, flags: JSON_THROW_ON_ERROR)['status'] !== $status ||
            str_contains($text, $f->proposal['title']) || !$recoveryMode->status()->paused()
        ) {
            throw new RuntimeException('Graduation reporting recovery lost its safe maintenance boundary.');
        }
    }
} finally {
    $recoveryMode->up();
    $recoveryConsole->setAutoExit($recoveryAutoExit);
}

if (
    $graduationFacts !== array_map($sis->sql->rows(...), $graduationTables)
    || $graduationPreview()->getStatusCode() !== 200
) {
    throw new RuntimeException('Graduation reporting recovery changed business facts or failed to restore reporting.');
}
$recoveryConsole->setAutoExit(false);
$runCaseRecovery = static function (array $options, int $exit, string $status) use ($kernel, $graduationPursuit): void {
    $output = new \Symfony\Component\Console\Output\BufferedOutput();
    $code = $kernel->handle(new \Symfony\Component\Console\Input\ArrayInput($options + [
        'command' => 'sis:projections:graduation-case', '--pursuit' => $graduationPursuit, '--json' => true,
    ]), $output);
    if ($code !== $exit || json_decode($output->fetch(), true, flags: JSON_THROW_ON_ERROR) !== ['status' => $status]) {
        throw new RuntimeException('Graduation case recovery returned an unexpected or non-minimized status.');
    }
};
$sis->sql->execute('DELETE FROM sis_graduation_cases WHERE id = ?', [$graduationPursuit]);
$runCaseRecovery([], 3, 'needs_reconciliation');
$runCaseRecovery(['--apply' => true], 1, 'maintenance_required');
$recoveryMode->down();
try {
    $runCaseRecovery(['--apply' => true], 0, 'applied');
    $runCaseRecovery([], 0, 'ready');
} finally {
    $recoveryMode->up();
    $recoveryConsole->setAutoExit($recoveryAutoExit);
}
if ($graduationFacts !== array_map($sis->sql->rows(...), $graduationTables)) {
    throw new RuntimeException('Graduation case recovery did not restore the case without other changes.');
}
$evaluation = static function (string $path) use ($teachingPost): array {
    $response = $teachingPost($path . 'evaluation/', ['version' => 1]);
    if (
        $response->getStatusCode() !== 200
        || !str_contains($response->getHeaderLine('Cache-Control'), 'no-store')
        || $response->hasHeader('phpdebugbar-id')
    ) {
        throw new RuntimeException('Recorded evaluation lost route protection or original evidence.');
    }
    $result = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
    if (
        !$result['eligible'] || $result['version'] !== 1 || !isset($result['summary']['components'])
        || isset($result['snapshot']) || isset($result['inputs']) || isset($result['reason'])
    ) {
        throw new RuntimeException('Recorded evaluation did not return a curated original summary.');
    }
    return $result;
};
if (!$evaluation($base)['institutional_review']['attested']) {
    throw new RuntimeException('The reviewer lost the recorded institutional clearance.');
}
foreach ([0, 2001, 1.5, true] as $invalidVersion) {
    if ($teachingPost($base . 'evaluation/', ['version' => $invalidVersion])->getStatusCode() !== 422) {
        throw new RuntimeException('The route accepted an invalid historical version.');
    }
}
if ($teachingPost($base . 'evaluation/', ['version' => 2])->getStatusCode() !== 404) {
    throw new RuntimeException('A conferral event was exposed as an eligibility evaluation.');
}
$sis->access->staff = false;
$sis->access->grants = [
    "sis:student:read",
    \Domain\Graduation\Service\GraduationService::REVIEW,
];
if (
    $teachingPost("/sis/graduation-conferral/page/", [])->getStatusCode() !==
    403
) {
    throw new RuntimeException(
        "Eligibility duty incorrectly allowed group conferral.",
    );
}
$sis->access->grants = ['sis:reporting:manage', 'sis:reporting:run', 'sis:student:read'];
if ($graduationPreview()->getStatusCode() !== 403) {
    throw new RuntimeException('Ordinary student-read authority exposed graduation reporting.');
}
$sis->access->grants = [];
if ($teachingPost($base . 'evaluation/', ['version' => 1])->getStatusCode() !== 403) {
    throw new RuntimeException('An unrelated reader accessed recorded academic evidence.');
}
$sis->access->actor = $sis->admissions->person(
    $sis->admissions->student($f->curriculum->student)->personId,
)->ownerUserId;
if (
    $read($owner)["credential"]["proposal"]["title"] !== $f->proposal["title"]
) {
    throw new RuntimeException("The owner could not read their credential.");
}
if ($teachingPost($owner . "history/", [])->getStatusCode() !== 200) {
    throw new RuntimeException(
        "The owner could not read curated credential decisions.",
    );
}
if (array_key_exists('institutional_review', $evaluation($owner))) {
    throw new RuntimeException('The owner received staff clearance confirmations.');
}
$notices = '/portal/api/graduation-updates/';
$noticePage = $read($notices);
if (count($noticePage['items']) !== 1 || $noticePage['items'][0]['status'] !== 'confer') {
    throw new RuntimeException('Confirmed graduation did not create one owner notice.');
}
$notice = $noticePage['items'][0];
$noticePath = $notices . $notice['id'] . '/';
$noticeDetail = $read($noticePath);
if (
    $noticeDetail['credential']['proposal']['title'] !== $f->proposal['title']
    || isset($noticeDetail['identity']) || isset($noticeDetail['institutional_review'])
    || str_contains(json_encode($noticeDetail), 'Fictional reviewed graduation evidence.')
) {
    throw new RuntimeException('The graduation notification exposed protected staff context.');
}
$noticeFacts = array_map($sis->sql->rows(...), ['sis_history_events', 'sis_graduation_cases']);
foreach (['read', 'delete'] as $action) {
    $request = $get->withMethod('POST')->withUri(new \Laminas\Diactoros\Uri($noticePath . $action . '/'))
        ->withParsedBody(['revision' => $notice['revision']]);
    if ($app->router->match($request)->getStatusCode() !== 403) {
        throw new RuntimeException('Graduation notice mutation bypassed CSRF.');
    }
    $response = $teachingPost($noticePath . $action . '/', ['revision' => $notice['revision']]);
    if (
        $response->getStatusCode() !== 200
        || !str_contains($response->getHeaderLine('Cache-Control'), 'no-store')
        || $response->hasHeader('phpdebugbar-id')
    ) {
        throw new RuntimeException('Graduation notice mutation lost its private transport.');
    }
}
if (
    $sis->sql->rows('sis_graduation_updates') !== []
    || $noticeFacts !== array_map($sis->sql->rows(...), ['sis_history_events', 'sis_graduation_cases'])
) {
    throw new RuntimeException('Deleting the notice altered graduation history.');
}
$sis->access->actor = $sis->user();
if ($teachingPost($owner . 'evaluation/', ['version' => 1])->getStatusCode() !== 403) {
    throw new RuntimeException('An unrelated owner read recorded academic evidence.');
}
if (
    $app->router
        ->match($get->withUri(new \Laminas\Diactoros\Uri($owner)))
        ->getStatusCode() !== 403
) {
    throw new RuntimeException("An unrelated owner read a credential.");
}
