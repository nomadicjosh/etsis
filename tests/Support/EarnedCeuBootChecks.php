<?php

declare(strict_types=1);

$base = '/sis/students/' . $earnedFixture->student->value . '/sections/' .
$earnedFixture->offering->section->id->value . '/enrollments/' . $earnedFixture->enrollment->value . '/earned-ceus/';
$send = static function (string $suffix, array $data = [], int $status = 200) use ($teachingPost, $base): array {
    $response = $teachingPost($base . $suffix . '/', $data);
    if ($response->getStatusCode() !== $status) {
        throw new RuntimeException('Earned CEU route returned unexpected status ' . $response->getStatusCode());
    }
    return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
};
$view = $send('view');
$body = ['expected_version' => $view['expected_version'], 'expected_position' => $view['expected_position'],
    'earned_milli' => 1250, 'effective_on' => '2026-08-01', 'reason' => 'Fictional institutional CEU evidence.',
    'acknowledged' => true, 'completed_on' => '2026-08-01'];
$send('review', array_diff_key($body, ['completed_on' => true]), 422);
$send('review', array_diff_key($body, ['earned_milli' => true]), 422);
$send('review', array_replace($body, ['earned_milli' => 1251]), 422);
$review = $send('review', $body);
$confirmation = ['command' => $review['command'], 'review_token' => $review['review_token']];
$receipt = $send('confirm', $confirmation);
if ($earnedFixture->withdrawn) {
    $before = $sis->sql->one('sis_academic_credits', ['id' => $earnedFixture->credit->value]);
    if ($before['status'] !== 'W' || (int) $before['completed_milli'] !== 0 || $send('view')['completed_on'] !== null) {
        throw new RuntimeException('A withdrawn CEU decision changed academic completion.');
    }
    $sis->access->staff = false;
    $sis->access->grants = ['sis:student:read', 'sis:academic:ceus:amend'];
    $send('confirm', $confirmation, 403);
    $send('history', [], 403);
    $send('review', $body, 403);
    $sis->access->staff = true;
}
if ($send('confirm', $confirmation) !== $receipt || $send('view')['earned_ceus']['earned_milli'] !== 1250) {
    throw new RuntimeException('Earned CEU confirmation or original retry failed.');
}
$send('history');
$creditScope = ['id' => $earnedFixture->credit->value];
$ceuIndex = $sis->sql->one('sis_academic_credit_streams', $creditScope);
$ceuJournal = $sis->sql->rows('sis_history_events');
$sis->sql->update('sis_academic_credit_streams', ['earned_ceus' => null], $creditScope);
$command = 'sis:projections:earned-ceus';
$console = $kernel->all()[$command]->getApplication();
$autoExit = $console->isAutoExitEnabled();
$console->setAutoExit(false);
$mode = \Application\Provider\MaintenanceServiceProvider::mode($app);
$recover = static function (array $flags, int $exit, string $status) use ($kernel, $command, $creditScope): void {
    $out = new \Symfony\Component\Console\Output\BufferedOutput();
    $input = new \Symfony\Component\Console\Input\ArrayInput($flags + [
        'command' => $command, '--credit' => $creditScope['id'], '--json' => true,
    ]);
    if (
        $kernel->handle($input, $out) !== $exit ||
        json_decode($out->fetch(), true, flags: JSON_THROW_ON_ERROR) !== ['status' => $status]
    ) {
        throw new RuntimeException('CEU recovery returned an unexpected or non-minimized status.');
    }
};
try {
    $recover([], 3, 'needs_reconciliation');
    $recover(['--apply' => true], 1, 'maintenance_required');
    $mode->down();
    $recover(['--apply' => true], 0, 'applied');
    $recover([], 0, 'ready');
} finally {
    $mode->up();
    $console->setAutoExit($autoExit);
}
if (
    $ceuIndex !== $sis->sql->one('sis_academic_credit_streams', $creditScope) ||
    $ceuJournal !== $sis->sql->rows('sis_history_events')
) {
    throw new RuntimeException('CEU recovery changed the verified decision or routing.');
}

$otherStudent = $sis->student();
$originalActor = $sis->access->actor;
$person = $sis->admissions->person($sis->admissions->student($earnedFixture->student)->personId);
$sis->access->staff = false;
$sis->access->grants = [];
$sis->access->actor = $person->ownerUserId;
$read = static function (string $path, int $status = 200) use ($app, $get): array {
    parse_str((string) parse_url($path, PHP_URL_QUERY), $query);
    $response = $app->router->match($get->withUri(new \Laminas\Diactoros\Uri(
        'https://campus.example.invalid' . $path
    ))->withQueryParams($query));
    if (
        $response->getStatusCode() !== $status ||
        !str_contains($response->getHeaderLine('Cache-Control'), 'no-store') || $response->hasHeader('phpdebugbar-id')
    ) {
        throw new RuntimeException('CEU owner read lost its private authorization contract.');
    }
    return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
};
$ownerBase = '/portal/api/students/' . $earnedFixture->student->value . '/transcript/';
$academic = $read($ownerBase);
$continuing = $read($ownerBase . '?purpose=continuing_education');
if (
    array_key_exists('earned_ceus', $academic['items'][0]) ||
    $continuing['items'][0]['earned_ceus']['earned_milli'] !== 1250 ||
    array_key_exists('completed_milli', $continuing['items'][0]) ||
    str_contains(json_encode($continuing, JSON_THROW_ON_ERROR), 'Fictional institutional CEU evidence')
) {
    throw new RuntimeException('Academic/CEU transcript scope or CEU privacy was lost.');
}
$read('/portal/api/students/' . $otherStudent->id->value . '/transcript/?purpose=continuing_education', 403);
$sis->access->actor = $originalActor;
$sis->access->staff = true;
$before = [$sis->sql->rows('sis_history_events'), $sis->sql->rows('sis_academic_credits'),
    $sis->sql->rows('sis_academic_credit_streams'), $sis->sql->rows('sis_audit')];
$sis->access->staff = false;
$sis->access->grants = ['sis:student:read'];
if ($send('view')['can_manage']) {
    throw new RuntimeException('Student-read permission granted CEU authority.');
}
$send('review', $body, 403);
$send('confirm', $confirmation, 403);
$send('history', [], 403);
if (
    $before !== [$sis->sql->rows('sis_history_events'), $sis->sql->rows('sis_academic_credits'),
    $sis->sql->rows('sis_academic_credit_streams'), $sis->sql->rows('sis_audit')]
) {
    throw new RuntimeException('An unauthorized earned CEU action changed records.');
}
$sis->access->grants = ['sis:academic:ceus:amend'];
$send('view', [], 403);
$send('confirm', $confirmation, 403);
if (!$earnedFixture->withdrawn) {
    $sis->access->staff = true;
    $sis->access->grants = [];
    $section = $earnedFixture->offering->section->id;
    $attempt = $sis->service->register($otherStudent->id, $section, true);
    $archiveBase = sprintf(
        '/sis/students/%s/sections/%s/enrollments/%s/earned-ceus/',
        $otherStudent->id->value,
        $section->value,
        $attempt->id->value,
    );
    $archiveSend = static function (
        string $path,
        array $data,
        int $status = 200,
    ) use (
        $teachingPost,
        $archiveBase,
    ): array {
        $response = $teachingPost($archiveBase . $path . '/', $data);
        if ($response->getStatusCode() !== $status) {
            throw new RuntimeException('Archived CEU route returned unexpected status ' . $response->getStatusCode());
        }
        return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
    };
    $save = static function (?int $amount) use ($archiveSend, $body): array {
        $view = $archiveSend('view', []);
        $review = $archiveSend('review', array_replace($body, [
            'expected_version' => $view['expected_version'],
            'expected_position' => $view['expected_position'],
            'earned_milli' => $amount,
        ]));
        return $archiveSend('confirm', ['command' => $review['command'], 'review_token' => $review['review_token']]);
    };
    $original = $save(0);
    $save(null);
    $sis->service->drop($otherStudent->id, $section);
    $query = ['removed' => true, 'decision_id' => $original['operation_id']];
    $selected = $archiveSend('history', $query);
    if (
        $selected['decision_id'] !== $original['operation_id'] || $selected['next_cursor'] !== null ||
        array_column(array_column($selected['items'], 'after'), 'earned_milli') !== [0]
    ) {
        throw new RuntimeException('The exact archive read lost the original recorded zero.');
    }
    $archiveSend('history', $query + ['cursor' => 'fictional-cursor'], 422);
    $sis->access->staff = false;
    $sis->access->grants = ['sis:student:read', 'sis:academic:ceus:amend'];
    $archiveSend('history', $query, 403);
}
echo "Earned CEU route checks passed.\n";
