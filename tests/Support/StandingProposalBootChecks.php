<?php

declare(strict_types=1);

// Actual providers and private routes, using fictional SQLite records only.
require_once __DIR__ . '/StandingScopeFixture.php';
$standingScopeFixture = new \Tests\Support\StandingScopeFixture();
$scopedRules = $standingScopeFixture->override('academic_level', $standingScopeFixture->undergraduate);
$scopedRules['rules']['gpa_basis'] = 'term';
$standingScopeFixture->publish([$scopedRules]);
$standingFixture = $standingScopeFixture->base;
$httpSis = $standingFixture->sis;
$kernel->bootstrap();
require __DIR__ . '/SisHttpFixture.php';
$standingPost = static function (string $path, array $data, int $status = 200) use ($teachingPost): array {
    $response = $teachingPost($path, $data);
    if ($response->getStatusCode() !== $status) {
        throw new RuntimeException(
            'Standing proposal route returned an unexpected status: ' . $response->getStatusCode()
        );
    }
    return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
};
$f = $standingFixture;
$base = '/sis/students/' . $f->student->value . '/programs/' . $f->pursuit->value . '/standing/';
$policyBase = '/sis/academic-standing/proposal-policy/';
$actor = $sis->access->actor;
$sis->access->staff = false;
foreach ([['sis:standing:configure'], ['sis:student:read'], ['sis:standing:manage', 'sis:student:read']] as $grants) {
    $sis->access->grants = $grants;
    $standingPost($policyBase, [], 403);
    $standingPost($policyBase . 'targets/', ['kind' => 'program'], 403);
}
$sis->access->grants = ['sis:standing:configure', 'sis:student:read'];
$levels = $standingPost($policyBase . 'targets/', ['kind' => 'academic_level', 'search' => 'UG']);
$programs = $standingPost($policyBase . 'targets/', ['kind' => 'program']);
if (
    ($levels['items'][0]['id'] ?? null) !== $standingScopeFixture->undergraduate->value
    || !in_array($sis->program->value, array_column($programs['items'], 'id'), true)
) {
    throw new RuntimeException('Scoped targets required unrelated catalog authority or lost their type.');
}
$standingPost($policyBase . 'targets/', ['kind' => 'department'], 422);
$standingPost($policyBase . 'targets/', ['kind' => 'academic_level', 'after' => 'invalid'], 422);
$current = $standingPost($policyBase, []);
$review = $standingPost($policyBase . 'review/', ['rules' => $current['rules'], 'version' => $current['version'],
    'reason' => 'Fictional configured policy HTTP review.']);
$standingPost($policyBase . 'publish/', $review);
$standingPost($base . 'propose/', [], 403);
$standingPost($base . 'proposal-terms/', [], 403);
$sis->access->grants = ['sis:standing:manage', 'sis:student:read', 'sis:audit:read'];
$before = $f->facts();
$terms = $standingPost($base . 'proposal-terms/', []);
if (!in_array($sis->term->value, array_column($terms['items'], 'id'), true)) {
    throw new RuntimeException('The standing term chooser required unrelated catalog authority.');
}
$standingPost($base . 'propose/', [], 422);
$standingPost($base . 'propose/', ['term_id' => 'invalid'], 422);
$proposal = $standingPost($base . 'propose/', ['term_id' => $sis->term->value]);
if (
    $proposal['gpa_milli'] !== 2000 || ($proposal['assessment']['basis'] ?? null) !== 'term'
    || $proposal['standing']['code'] !== 'REVIEW'
    || ($proposal['scope']['kind'] ?? null) !== 'academic_level' || ($proposal['scope']['code'] ?? null) !== 'UG'
    || str_contains(json_encode($proposal), 'level_source')
    || str_contains(json_encode($proposal), 'program_version_id')
    || str_contains(json_encode($proposal), 'source_positions') || str_contains(json_encode($proposal), 'attempts')
    || $f->facts() !== $before
) {
    throw new RuntimeException('The proposal exposed protected inputs or wrote a decision.');
}
$viewUri = new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $base);
$viewResponse = $app->router->match($get->withUri($viewUri));
$view = json_decode((string) $viewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
$review = $standingPost($base . 'review/', ['rows' => [$f->row($proposal)], 'revision' => $view['revision'],
    'reason' => 'Fictional HTTP proposal acceptance.', 'proposal' => $proposal['proposal']]);
$saved = $standingPost($base . 'commit/', $review);
if ($standingPost($base . 'commit/', $review) !== $saved) {
    throw new RuntimeException('An accepted proposal did not preserve its original receipt.');
}
$history = $standingPost($base . 'history/', []);
if (
    ($history['items'][0]['proposal']['gpa_milli'] ?? null) !== 2000
    || ($history['items'][0]['proposal']['assessment']['basis'] ?? null) !== 'term'
    || str_contains(json_encode($history), 'posting_term_id')
    || ($history['items'][0]['proposal']['scope']['code'] ?? null) !== 'UG'
    || str_contains(json_encode($history), 'level_source') || str_contains(json_encode($history), 'program_version_id')
    || str_contains(json_encode($history), 'source_positions') || str_contains(json_encode($history), 'attempts')
) {
    throw new RuntimeException('Staff history lost the minimized GPA evidence boundary.');
}
$sis->access->grants = [];
$sis->access->actor = $sis->admissions->person($sis->admissions->student($f->student)->personId)->ownerUserId;
$standingPost($base . 'propose/', [], 403);
$standingPost($base . 'proposal-terms/', [], 403);
$ownerBase = '/portal/api/students/' . $f->student->value . '/programs/' . $f->pursuit->value . '/standing/';
$owner = $standingPost($ownerBase, []);
if (
    str_contains(json_encode($owner), 'proposal') || str_contains(json_encode($owner), 'gpa_milli')
    || str_contains(json_encode($owner), 'assessment')
) {
    throw new RuntimeException('Staff calculation evidence leaked into the owner standing response.');
}
$sis->access->actor = $actor;

$checkpoint = ['id' => \Domain\Student\StandingProposalPolicy::ID];
$sis->sql->update('sis_standing_proposal_policy_state', ['version' => 0], $checkpoint);
$command = 'sis:projections:standing-policy';
$console = $kernel->all()[$command]->getApplication();
$autoExit = $console->isAutoExitEnabled();
$console->setAutoExit(false);
$mode = \Application\Provider\MaintenanceServiceProvider::mode($app);
$run = static function (array $flags, int $exit, string $status) use ($kernel, $command): void {
    $out = new \Symfony\Component\Console\Output\BufferedOutput();
    $input = new \Symfony\Component\Console\Input\ArrayInput($flags + ['command' => $command, '--json' => true]);
    if (
        $kernel->handle($input, $out) !== $exit ||
        json_decode($out->fetch(), true, flags: JSON_THROW_ON_ERROR) !== ['status' => $status]
    ) {
        throw new RuntimeException('Standing policy recovery returned an unexpected status.');
    }
};
try {
    $run([], 3, 'needs_reconciliation');
    $run(['--apply' => true], 1, 'maintenance_required');
    $mode->down();
    $run(['--apply' => true], 0, 'applied');
    $run([], 0, 'ready');
} finally {
    $mode->up();
    $console->setAutoExit($autoExit);
}
