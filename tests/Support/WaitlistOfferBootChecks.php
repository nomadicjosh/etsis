<?php

declare(strict_types=1);

// Isolated fictional database; no institutional configuration or network.
require_once __DIR__ . '/SisFixture.php';

use Domain\Registration\Waitlist\WaitlistPolicy;
use Domain\Shared\ValueObject\EntityId;

$early = new \Symfony\Component\Console\Tester\CommandTester(
    new \Application\Console\Commands\WaitlistOffersCommand($app),
);
if ($early->execute(['--apply' => true, '--limit' => '0']) !== 2) {
    throw new RuntimeException('Waitlist offers did not validate options before resolving storage.');
}
$sis = new SisFixture();
$app->delegate(\Qubus\Expressive\Connection::class, static fn() => $sis->connection);
$app->delegate(\Qubus\Expressive\Database::class, static fn() => $sis->connection->queryBuilder());
$app->delegate(\Infrastructure\Persistence\SqlRecords::class, static fn() => $sis->sql);
$app->delegate(\Domain\Shared\Persistence\UnitOfWork::class, static fn() => $sis->transactions);
$app->delegate(\Domain\Shared\Service\Clock::class, static fn() => $sis->clock);
$app->delegate(\Domain\Communications\Service\MessageCipher::class, static fn() => $sis->dropCipher);
$app->delegate(
    \Infrastructure\EventSourcing\ProtectedEventCodec::class,
    static fn() => new \Infrastructure\EventSourcing\ProtectedEventCodec(
        \EventStoreFixture::config($sis->connection->queryBuilder()),
    ),
);
$kernel->bootstrap();

$section = $sis->section(capacity: 1);
$filler = $sis->student($sis->user());
$sis->service->register($filler->id, $section->id, true);
$waitlists = $sis->waitlists();
$policy = $waitlists->reviewPolicy(
    $section->id,
    new WaitlistPolicy(true, 50, WaitlistPolicy::TIMED_OFFER, 48)->describe(),
    0,
    'Fictional timed offer approval.',
);
$waitlists->confirmPolicy(
    $section->id,
    new EntityId($policy['operation_id']),
    $policy['policy'],
    $policy['version'],
    $policy['reason'],
    $policy['review_token'],
);
$student = $sis->student($sis->user());
$join = $waitlists->review($student->id, $section->id, 'requested', true, null);
$waitlists->confirm(
    $student->id,
    $section->id,
    new EntityId($join['operation_id']),
    $join['action'],
    true,
    $join['revision'],
    $join['review_token'],
    $join['reason'],
);
$drop = $sis->drops->review($filler->id, $section->id);
$sis->drops->commit(
    $filler->id,
    $section->id,
    new EntityId($drop['enrollment_id']),
    $drop['version'],
    new EntityId($drop['operation_id']),
    $drop['revision'],
    $drop['effective_on'],
);
$events = count($sis->sql->rows('sis_history_events'));
// Run the registered command through a tester: the kernel's own call exits the process when the command ends,
// which would skip every check below.
$registered = $kernel->all()['sis:waitlists:offers'] ?? null;
if (
    !$registered instanceof \Application\Console\Commands\WaitlistOffersCommand
    || new \Symfony\Component\Console\Tester\CommandTester($registered)->execute([]) !== 0
    || count($sis->sql->rows('sis_history_events')) !== $events
) {
    throw new RuntimeException('Registered waitlist offers must default to a preview that records nothing.');
}
$tester = new \Symfony\Component\Console\Tester\CommandTester(
    $app->make(\Application\Console\Commands\WaitlistOffersCommand::class),
);
foreach (['0', '501', '1junk', 'Fictional private option'] as $limit) {
    if (
        $tester->execute(['--apply' => true, '--limit' => $limit]) !== 2 ||
        str_contains($tester->getDisplay(), 'Fictional private option') ||
        count($sis->sql->rows('sis_history_events')) !== $events
    ) {
        throw new RuntimeException('Invalid offer options must not reach the queue or leak input.');
    }
}
if (
    $tester->execute(['--apply' => true, '--limit' => '5']) !== 0 ||
    !str_contains($tester->getDisplay(), '1 sections checked; 1 offered; 0 expired') ||
    str_contains($tester->getDisplay(), $section->id->value) ||
    str_contains($tester->getDisplay(), $student->id->value) ||
    count($sis->sql->rows('sis_history_events')) !== $events + 1
) {
    throw new RuntimeException('Applied offers must record one offer and report only aggregate counts.');
}
// The offer now holds the only seat: the minute run has nothing due there, and the hourly pass verifies it.
if (
    $tester->execute(['--apply' => true]) !== 0 ||
    !str_contains($tester->getDisplay(), '0 sections checked; 0 offered; 0 expired') ||
    count($sis->sql->rows('sis_history_events')) !== $events + 1
) {
    throw new RuntimeException('A rerun must not issue a second offer.');
}
if (
    $tester->execute(['--apply' => true, '--every-section' => true]) !== 0 ||
    !str_contains($tester->getDisplay(), '1 sections checked; 0 offered; 0 expired') ||
    count($sis->sql->rows('sis_history_events')) !== $events + 1
) {
    throw new RuntimeException('The every-section pass must verify the section without recording anything.');
}
$sis->clock->time = $sis->clock->time->modify('+49 hours');
if (
    $tester->execute(['--apply' => true]) !== 0 ||
    !str_contains($tester->getDisplay(), '0 offered; 1 expired') ||
    count($sis->sql->rows('sis_history_events')) !== $events + 2
) {
    throw new RuntimeException('A passed deadline must be recorded once as an expiry.');
}
// A second section past the first page is reached in the same run.
$other = $sis->section(capacity: 1);
$otherFiller = $sis->student($sis->user());
$sis->service->register($otherFiller->id, $other->id, true);
$otherPolicy = $waitlists->reviewPolicy(
    $other->id,
    new WaitlistPolicy(true, 50, WaitlistPolicy::TIMED_OFFER, 48)->describe(),
    0,
    'Fictional timed offer approval.',
);
$waitlists->confirmPolicy(
    $other->id,
    new EntityId($otherPolicy['operation_id']),
    $otherPolicy['policy'],
    $otherPolicy['version'],
    $otherPolicy['reason'],
    $otherPolicy['review_token'],
);
$third = $sis->student($sis->user());
$otherJoin = $waitlists->review($third->id, $other->id, 'requested', true, null);
$waitlists->confirm(
    $third->id,
    $other->id,
    new EntityId($otherJoin['operation_id']),
    $otherJoin['action'],
    true,
    $otherJoin['revision'],
    $otherJoin['review_token'],
    $otherJoin['reason'],
);
$otherDrop = $sis->drops->review($otherFiller->id, $other->id);
$sis->drops->commit(
    $otherFiller->id,
    $other->id,
    new EntityId($otherDrop['enrollment_id']),
    $otherDrop['version'],
    new EntityId($otherDrop['operation_id']),
    $otherDrop['revision'],
    $otherDrop['effective_on'],
);
$events = count($sis->sql->rows('sis_history_events'));
$active = $sis->sql->rows('sis_waitlist_entries', ['status' => 'active']);
$waiting = count(array_unique(array_column($active, 'section_id')));
if (
    $tester->execute(['--apply' => true, '--limit' => '1']) !== 0 ||
    !str_contains($tester->getDisplay(), $waiting . ' sections checked; 1 offered') ||
    str_contains($tester->getDisplay(), 'more sections remain') ||
    str_contains($tester->getDisplay(), $other->id->value) ||
    str_contains($tester->getDisplay(), $third->id->value) ||
    count($sis->sql->rows('sis_history_events')) !== $events + 1
) {
    throw new RuntimeException('One run must walk every page of sections and report only aggregate counts.');
}
