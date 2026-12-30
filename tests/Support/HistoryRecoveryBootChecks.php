<?php

declare(strict_types=1);

// Real providers and console commands with fictional SQLite only; included by the isolated console fixture.
use Codefy\Domain\Metadata;
use Domain\Finance\Event\AccountEntryWasPosted;
use Domain\Finance\Event\StudentAccountWasOpened;
use Domain\Finance\ValueObject\AccountId;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\StreamContainedException;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\ValueObject\EntityId;
use Symfony\Component\Console\Tester\CommandTester;

$triage = new CommandTester($kernel->all()['sis:history:triage']);
$contain = new CommandTester($kernel->all()['sis:history:contain']);
foreach (
    [
    [$triage, ['--streams' => '0']], [$triage, ['--events' => '20001']], [$triage, ['--cursor' => 'PRIVATE cursor']],
    [$contain, []], [$contain, ['--stream-reference' => 'PRIVATE', '--reason' => 'Fictional reason']],
    [$contain, ['--stream-reference' => '00000000000000000000000000']],
    [$contain, ['--stream-type' => 'student_account', '--stream-reference' => '00000000000000000000000000',
        '--reason' => 'Fictional reason']],
    [$contain, ['--list' => true, '--release' => true]],
    [$contain, ['--after-restore' => true, '--stream-reference' => '00000000000000000000000000',
        '--reason' => 'Fictional reason']],
    ] as [$tester, $options]
) {
    $code = $tester->execute(['--json' => true] + $options);
    if (!in_array($code, [1, 2], true) || str_contains($tester->getDisplay(), 'PRIVATE')) {
        throw new RuntimeException('Invalid triage or containment input was accepted or echoed.');
    }
}
$store = $app->make(\Domain\Shared\EventSourcing\HistoricalEventStore::class);
$actor = $sis->access->actor;
$context = static fn(): EventContext => new EventContext($actor, $sis->clock->now(), EntityId::generate(),
    reason: 'Fictional posting');
$entry = static fn(StreamReference $stream, int $position): AccountEntryWasPosted => AccountEntryWasPosted::occur(
    $stream->aggregateId,
    ['operation_id' => EntityId::generate()->value, 'type' => 'charge', 'minor' => 100, 'currency' => 'USD',
        'actor_id' => $actor->value],
    [Metadata::AGGREGATE_TYPE => 'student_account'],
)->withPlayhead($position);
$stream = new StreamReference(new AccountId(), 'student_account');
$store->append($stream, EntityId::generate(), 0, $context(), [
    StudentAccountWasOpened::occur($stream->aggregateId, ['student_id' => EntityId::generate()->value,
        'term_id' => $sis->term->value, 'currency' => 'USD'], [Metadata::AGGREGATE_TYPE => 'student_account'])
        ->withPlayhead(1),
    $entry($stream, 2),
    $entry($stream, 3),
]);
$run = static function (CommandTester $tester, array $options, int $expected) {
    $code = $tester->execute(['--json' => true] + $options);
    if ($code !== $expected || str_contains($tester->getDisplay(), 'Fictional posting')) {
        throw new RuntimeException('Unexpected console result ' . $code . ': ' . $tester->getDisplay());
    }
    return json_decode($tester->getDisplay(), true, flags: JSON_THROW_ON_ERROR);
};
if ($run($triage, [], 0)['classification'] !== 'healthy_journal') {
    throw new RuntimeException('A healthy fictional history was not classified as healthy.');
}
$head = $sis->sql->rows('sis_history_streams', ['stream_type' => 'student_account',
    'aggregate_id' => (string) $stream->aggregateId], 1)[0]['id'];
$event = $sis->sql->rows('sis_history_events', ['stream_id' => $head, 'position' => 2], 1)[0];
$sis->sql->update('sis_history_events', ['sealed_event' => 'Fictional damaged journal'], ['id' => $event['id']]);
$result = $run($triage, [], 1);
if (
    $result['classification'] !== 'isolated' || $result['failing_streams'][0]['stream_reference'] !== $head
    || str_contains(json_encode($result), (string) $stream->aggregateId)
) {
    throw new RuntimeException('The real triage command did not isolate the damaged stream.');
}
if ($triage->execute([]) !== 1 || !str_contains($triage->getDisplay(), 'finance: 1 streams, 0 verified, 1 failed')) {
    throw new RuntimeException('The plain triage summary did not name the affected area.');
}
$reason = 'Fictional incident containment';
if ($run($contain, ['--stream-reference' => $head, '--reason' => $reason], 0)['status'] !== 'contained') {
    throw new RuntimeException('The containment command did not contain the stream.');
}
if ($run($contain, ['--list' => true], 0)['contained'][0]['stream_reference'] !== $head) {
    throw new RuntimeException('The contained stream was not listed.');
}
try {
    $store->append($stream, EntityId::generate(), 3, $context(), [$entry($stream, 4)]);
    throw new RuntimeException('The real event store accepted a write to a contained stream.');
} catch (StreamContainedException) {
}
if ($run($contain, ['--stream-reference' => $head, '--reason' => $reason, '--release' => true], 1)['status']
    !== 'still_failing') {
    throw new RuntimeException('A damaged stream was released.');
}
$sis->sql->update('sis_history_events', ['sealed_event' => $event['sealed_event']], ['id' => $event['id']]);
if ($run($contain, ['--stream-reference' => $head, '--reason' => $reason, '--release' => true], 0)['status']
    !== 'released') {
    throw new RuntimeException('A verified stream was not released.');
}
$store->append($stream, EntityId::generate(), 3, $context(), [$entry($stream, 4)]);
if (!\Application\Console\MaintenanceCommandPolicy::permits(new \Symfony\Component\Console\Input\StringInput(
    'sis:history:contain'
)) || !\Application\Console\MaintenanceCommandPolicy::permits(new \Symfony\Component\Console\Input\StringInput(
    'sis:history:triage'
))) {
    throw new RuntimeException('Incident commands must run during maintenance.');
}
