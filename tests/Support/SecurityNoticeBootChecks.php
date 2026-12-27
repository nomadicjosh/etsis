<?php

declare(strict_types=1);

// Isolated fictional database; no institutional configuration, mail or network.
require_once __DIR__ . '/SisFixture.php';
require_once __DIR__ . '/SecurityNoticeMail.php';
$sis = new SisFixture();
$mail = new \Tests\Support\SecurityNoticeMail();
$app->delegate(\Qubus\Expressive\Connection::class, static fn() => $sis->connection);
$app->delegate(\Qubus\Expressive\Database::class, static fn() => $sis->connection->queryBuilder());
$app->delegate(\Infrastructure\Persistence\SqlRecords::class, static fn() => $sis->sql);
$app->delegate(\Domain\Shared\Persistence\UnitOfWork::class, static fn() => $sis->transactions);
$app->delegate(\Domain\Shared\Service\Clock::class, static fn() => $sis->clock);
$app->delegate(\Domain\Communications\Service\MessageCipher::class, static fn() => $sis->dropCipher);
$app->delegate(\Domain\Communications\Service\MailTransport::class, static fn() => $mail);
$app->delegate(\Domain\User\Service\EmailVerificationPolicy::class, static fn() => $sis->securityMailPolicy());
$kernel->bootstrap();
// Run the registered command through a tester: the kernel's own call exits the process when the command ends.
$registered = $kernel->all()['sis:accounts:security-notices'] ?? null;
if (!$registered instanceof \Application\Console\Commands\AccountSecurityNoticesCommand) {
    throw new RuntimeException('Account security notices are not registered.');
}
$tester = new \Symfony\Component\Console\Tester\CommandTester($registered);
foreach ([[[], 0], [['--apply' => true, '--limit' => '0'], 2], [['--apply' => true, '--limit' => '21'], 2]] as $case) {
    if ($tester->execute($case[0]) !== $case[1] || $mail->attempts !== 0) {
        throw new RuntimeException('Security notice usage or invalid limits reached delivery.');
    }
}
// The registered worker stages through the real container wiring and sends with the fictional transport.
$sis->securityMail = true;
$notices = $app->make(\Domain\User\Service\AccountSecurityNotices::class);
$person = $sis->registrationService()->staff(
    \Domain\Shared\ValueObject\EntityId::generate(),
    'Fictional',
    'Notice',
    'notice-old@example.invalid',
);
$sis->transactions->run(fn () => $notices->requested(
    $person->ownerUserId,
    'notice-new@example.invalid',
    \Domain\Shared\ValueObject\EntityId::generate(),
));
if (
    $tester->execute(['--apply' => true, '--limit' => '5']) !== 0
    || !str_contains($tester->getDisplay(), 'sent 1;') || count($mail->sent) !== 1
    || $mail->sent[0]['recipient'] !== 'notice-old@example.invalid'
    || str_contains($tester->getDisplay(), 'example.invalid')
) {
    throw new RuntimeException('Registered security notices did not deliver once with aggregate output.');
}
$sis->connection->pdo->exec('DROP TABLE sis_account_security_notices');
if (
    $tester->execute(['--apply' => true]) !== 1
    || str_contains($tester->getDisplay(), 'sis_account_security_notices')
) {
    throw new RuntimeException('Security notice storage failures must remain private.');
}
