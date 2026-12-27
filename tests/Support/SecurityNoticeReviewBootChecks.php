<?php

declare(strict_types=1);

// Actual routes and providers with fictional accounts, configuration and in-memory storage only.
require_once __DIR__ . '/PersonManagementFixture.php';
require_once __DIR__ . '/SecurityNoticeMail.php';
$management = new PersonManagementFixture();
$httpSis = $management->sis;
require __DIR__ . '/SisHttpFixture.php';
$person = $management->person();
$sis->securityMail = true;
$management->accounts->password(
    $person->id,
    'fictional-replacement-password-for-tests',
    $management->accounts->view($person->id)['version'],
);
$failing = new \Tests\Support\SecurityNoticeMail();
$failing->fail = true;
$worker = new \Domain\User\Service\AccountSecurityNoticeWorker(
    new \Infrastructure\Persistence\Repository\SqlAccountSecurityNoticeRepository($sis->sql),
    $sis->accountSecurityNotices(),
    $failing,
    $sis->transactions,
    $sis->clock,
    $sis->securityMailPolicy(),
);
if ($worker->run()['uncertain'] !== 1) {
    throw new RuntimeException('The fictional notice did not become uncertain.');
}
$email = $management->accounts->view($person->id)['email'];
$notice = $sis->sql->rows('sis_account_security_notices')[0];
$list = $app->router->match($get->withUri(new \Laminas\Diactoros\Uri('/sis/ui/security-notices/')));
$body = (string) $list->getBody();
$page = json_decode($body, true);
if (
    $list->getStatusCode() !== 200 || !str_contains($list->getHeaderLine('Cache-Control'), 'no-store')
    || $list->hasHeader('phpdebugbar-id') || str_contains($body, 'phpdebugbar')
    || ($page['notices'][0]['id'] ?? null) !== $notice['id'] || str_contains($body, $email)
    || str_contains($body, 'sealed') || str_contains($body, 'attempt_id')
) {
    throw new RuntimeException('The uncertain notice list was not private or leaked notice details.');
}
$base = '/sis/ui/security-notices/' . $notice['id'] . '/';
$command = ['version' => (int) $notice['version'], 'action' => 'resend',
    'reason' => 'Fictional: the owner says nothing arrived.'];
$stale = $teachingPost($base . 'review/', ['version' => (int) $notice['version'] + 1] + $command);
if ($stale->getStatusCode() !== 409) {
    throw new RuntimeException('A stale notice review was not refused as a conflict.');
}
$reviewed = $teachingPost($base . 'review/', $command);
$review = json_decode((string) $reviewed->getBody(), true);
if ($reviewed->getStatusCode() !== 200 || !is_string($review['review_token'] ?? null)) {
    throw new RuntimeException('The notice review failed through the actual protected provider.');
}
$confirm = $command + ['operation_id' => $review['operation_id'], 'review_token' => $review['review_token']];
foreach ([1, 2] as $attempt) {
    $confirmed = $teachingPost($base . 'confirm/', $confirm);
    $result = json_decode((string) $confirmed->getBody(), true);
    if (
        $confirmed->getStatusCode() !== 200 || ($result['action'] ?? null) !== 'resend'
        || ($result['operation_id'] ?? null) !== $review['operation_id'] || ($result['resend_number'] ?? null) !== 1
    ) {
        throw new RuntimeException('The reviewed resend was not accepted exactly once through actual routes.');
    }
}
$row = $sis->sql->rows('sis_account_security_notices')[0];
if (
    $row['state'] !== 'queued' || (int) $row['resends'] !== 1 || count($sis->sql->rows(
        'sis_account_security_notice_reviews',
    )) !== 1 || $failing->attempts !== 1
) {
    throw new RuntimeException('A resend was applied twice or sent from the request.');
}
// Workspace entry alone, or the duty alone, is refused.
$sis->access->staff = false;
foreach ([['admin:dashboard'], ['admin:security-notices:review']] as $grants) {
    $sis->access->grants = $grants;
    $denied = $app->router->match($get->withUri(new \Laminas\Diactoros\Uri('/sis/ui/security-notices/')));
    if ($denied->getStatusCode() !== 403 || str_contains((string) $denied->getBody(), $notice['id'])) {
        throw new RuntimeException('Uncertain notices were readable without both duties.');
    }
}
