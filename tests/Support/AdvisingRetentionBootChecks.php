<?php

declare(strict_types=1);

// Actual routes and providers with fictional records and in-memory storage only.
require_once __DIR__ . '/SisFixture.php';
require_once __DIR__ . '/AdvisingAppointmentsFixture.php';
$advising = new \Tests\Support\AdvisingAppointmentsFixture();
$advising->schedule();
$httpSis = $advising->sis;
require __DIR__ . '/SisHttpFixture.php';
$student = $advising->student->value;
// Never enrolled: measured from the appointment on 2026-08-11, so past five years in 2032.
$sis->clock->time = new DateTimeImmutable('2032-01-10T09:00:00-08:00');
$scan = $app->make(\Domain\Advising\Service\AdvisingRetention::class)->scan(50);
if ($scan['queued'] !== 1 || $sis->sql->rows('sis_advising_appointments', ['student_id' => $student]) === []) {
    throw new RuntimeException('The scan did not list the student, or deleted a record.');
}
$uri = static fn (string $path): \Laminas\Diactoros\Uri => new \Laminas\Diactoros\Uri($path);
$list = $app->router->match($get->withUri($uri('/sis/ui/advising-retention/')));
$body = (string) $list->getBody();
$page = json_decode($body, true);
$queue = $sis->sql->rows('sis_advising_retention_queue')[0];
if (
    $list->getStatusCode() !== 200 || !str_contains($list->getHeaderLine('Cache-Control'), 'no-store')
    || $list->hasHeader('phpdebugbar-id') || str_contains($body, 'phpdebugbar')
    || ($page['queue'][0]['id'] ?? null) !== $queue['id'] || str_contains($body, 'Fictional meeting instructions')
    || str_contains($body, 'sealed')
) {
    throw new RuntimeException('The retention queue was not private or leaked record content.');
}
$base = '/sis/ui/advising-retention/' . $queue['id'] . '/';
$command = ['version' => (int) $queue['version'], 'action' => 'dispose', 'reason' => 'Fictional: past retention.'];
$stale = $teachingPost($base . 'review/', ['version' => (int) $queue['version'] + 1] + $command);
if ($stale->getStatusCode() !== 409) {
    throw new RuntimeException('A stale retention review was not refused as a conflict.');
}
$reviewed = $teachingPost($base . 'review/', $command);
$review = json_decode((string) $reviewed->getBody(), true);
if ($reviewed->getStatusCode() !== 200 || !is_string($review['review_token'] ?? null)) {
    throw new RuntimeException('The retention review failed through the actual protected provider.');
}
$confirm = $command + ['operation_id' => $review['operation_id'], 'review_token' => $review['review_token']];
foreach ([1, 2] as $attempt) {
    $confirmed = $teachingPost($base . 'confirm/', $confirm);
    $result = json_decode((string) $confirmed->getBody(), true);
    if (
        $confirmed->getStatusCode() !== 200 || ($result['action'] ?? null) !== 'dispose'
        || ($result['operation_id'] ?? null) !== $review['operation_id'] || ($result['appointments'] ?? null) !== 1
    ) {
        throw new RuntimeException('The reviewed deletion was not accepted exactly once through actual routes.');
    }
}
if (
    $sis->sql->rows('sis_advising_appointments', ['student_id' => $student]) !== []
    || count($sis->sql->rows('sis_advising_retention_decisions')) !== 1
) {
    throw new RuntimeException('Deletion did not remove the records once with one disposition record.');
}
// Workspace entry alone, or a duty without student read, is refused.
$sis->access->staff = false;
foreach ([['admin:dashboard'], ['admin:dashboard', 'sis:advising:retention']] as $grants) {
    $sis->access->grants = $grants;
    $denied = $app->router->match($get->withUri($uri('/sis/ui/advising-retention/')));
    if ($denied->getStatusCode() !== 403 || str_contains((string) $denied->getBody(), $queue['id'])) {
        throw new RuntimeException('The retention queue was readable without its duties.');
    }
}
echo "Advising retention routes: private queue, 409 on a stale review, one deletion, 403 without duties.\n";
