<?php

declare(strict_types=1);

// Isolated fictional bootstrap. No institutional configuration, profile values or external providers.
$early = new \Symfony\Component\Console\Tester\CommandTester(
    new \Application\Console\Commands\VerifyHistoryCommand($app)
);
foreach (
    [
    ['--person' => 'fictional-private-input'],
    ['--person' => '00000000000000000000000000', '--streams' => '10'],
    ['--person' => '00000000000000000000000000', '--events' => '0'],
    ['--person' => '00000000000000000000000000', '--events' => '2001'],
    ['--person' => '00000000000000000000000000', '--cursor' => 'fictional-private-input'],
    ['--person' => '00000000000000000000000000', '--account' => '00000000000000000000000000'],
    ['--person' => '00000000000000000000000000', '--student' => '00000000000000000000000000'],
    ] as $options
) {
    if (
        $early->execute(['--json' => true] + $options) !== 2 ||
        str_contains($early->getDisplay(), 'fictional-private-input')
    ) {
        throw new RuntimeException('Invalid person verification resolved storage or exposed input.');
    }
}
require_once __DIR__ . '/CampusFixture.php';
$c = new CampusFixture();
$s = $c->sis;
$person = $s->registrationService()->register(
    \Domain\Shared\ValueObject\EntityId::generate(),
    'Fictional',
    'Profile',
    'profile@example.invalid',
    'fictional_profile',
    \Codefy\Framework\Support\Password::hash('fictional-profile-password-long-enough')
);
$s->access->actor = $person->ownerUserId;
$c->contacts->save('Fictional private preferred', '00012345', 'Fictional private mailing', 0);
$c->emergency->save([['name' => 'Fictional private contact', 'phone' => '00098765',
    'relationship' => 'Parent', 'email' => 'contact@example.invalid']], 0);
$app->delegate(\Qubus\Expressive\Connection::class, static fn() => $s->connection);
$app->delegate(\Qubus\Expressive\Database::class, static fn() => $s->connection->queryBuilder());
$app->delegate(\Infrastructure\Persistence\SqlRecords::class, static fn() => $s->sql);
$app->delegate(\Infrastructure\EventSourcing\ProtectedEventCodec::class, static fn() =>
    new \Infrastructure\EventSourcing\ProtectedEventCodec(EventStoreFixture::config($s->connection->queryBuilder())));
$app->delegate(\Infrastructure\EventSourcing\SqlHistoricalEventStore::class, static fn() =>
    EventStoreFixture::history($s->connection->queryBuilder()));
$app->delegate(\Infrastructure\Communications\DefuseMessageCipher::class, static fn() => $c->cipher);
$kernel->bootstrap();
$test = new \Symfony\Component\Console\Tester\CommandTester($kernel->all()['sis:history:verify']);
$digest = static fn(): array => array_map($s->sql->rows(...), [
    'sis_history_events', 'sis_history_streams', 'sis_history_operations', 'sis_persons',
    'sis_person_identifiers', 'sis_portal_contacts', 'sis_person_addresses', 'sis_person_emergency_contacts',
    'sis_person_education', 'users', 'sis_audit',
]);
$options = ['--person' => $person->id->value, '--json' => true];
$before = $digest();
$s->connection->pdo->exec('PRAGMA query_only = ON');
if ($test->execute($options) !== 0) {
    throw new RuntimeException('The actual provider failed a healthy read-only person check.');
}
$result = json_decode($test->getDisplay(), true, flags: JSON_THROW_ON_ERROR);
if (
    $result['status'] !== 'verified' || $result['events_checked'] !== 3 ||
    $result['scope'] !== 'person_profile' || $result['records_changed'] !== false ||
    array_key_exists('failure_kind', $result) || array_key_exists('chain_check', $result)
) {
    throw new RuntimeException('Person verification returned incorrect minimized evidence.');
}
foreach (['Fictional', 'profile@example', '00012345', '00098765', 'encrypted', 'sealed', 'password'] as $private) {
    if (str_contains($test->getDisplay(), $private)) {
        throw new RuntimeException('Person verification exposed protected values.');
    }
}
if (
    $test->execute(['--events' => '1'] + $options) !== 3 ||
    json_decode($test->getDisplay(), true)['status'] !== 'limited'
) {
    throw new RuntimeException('A bounded person check claimed completion.');
}
if (
    $test->execute(['--person' => '00000000000000000000000000', '--json' => true]) !== 1 ||
    json_decode($test->getDisplay(), true)['issues'] !== ['identity']
) {
    throw new RuntimeException('A missing person was certified as a known empty profile.');
}
if (
    $test->execute(['--person' => $person->id->value]) !== 0 ||
    !str_contains($test->getDisplay(), 'No records were changed') || $before !== $digest()
) {
    throw new RuntimeException('Text person verification changed records or failed its provider path.');
}
$s->connection->pdo->exec('PRAGMA query_only = OFF');
$legacy = $s->admissions->person($s->student($s->user())->personId);
$s->sql->update(
    'users',
    ['first_name' => $legacy->givenName, 'last_name' => $legacy->familyName],
    ['user_id' => $legacy->ownerUserId->value]
);
$before = $digest();
if (
    $test->execute(['--person' => $legacy->id->value, '--json' => true]) !== 3 ||
    json_decode($test->getDisplay(), true)['unrecorded_components'] !== ['identity'] || $before !== $digest()
) {
    throw new RuntimeException('Earlier unknown profiles were adopted or claimed complete.');
}
$personKey = ['id' => $person->id->value];
$directory = $s->sql->one('sis_persons', $personKey)['directory_restricted'];
$s->sql->update('sis_persons', ['directory_restricted' => 0], $personKey);
$before = $digest();
$code = $test->execute($options);
$result = json_decode($test->getDisplay(), true, flags: JSON_THROW_ON_ERROR);
if (
    $code !== 1 || $result['issues'] !== ['identity'] ||
    array_key_exists('failure_kind', $result) || array_key_exists('chain_check', $result) ||
    $before !== $digest()
) {
    throw new RuntimeException('Profile privacy drift was silently repaired or not identified.');
}

$config = EventStoreFixture::config($s->connection->queryBuilder());
$originalKeys = $config->getConfigKey('event_history');
$replacement = \Defuse\Crypto\Key::createNewRandomKey()->saveToAsciiSafeString();
$failureKeys = ['key_unavailable' => ['retired' => $replacement], 'envelope_authentication' => ['v1' => $replacement]];
foreach ($failureKeys as $kind => $keys) {
    $config->setConfigKey('event_history', ['active_key_id' => 'v1', 'keys' => $keys]);
    $s->connection->pdo->exec('PRAGMA query_only = ON');
    try {
        $code = $test->execute($options);
        $result = json_decode($test->getDisplay(), true, flags: JSON_THROW_ON_ERROR);
        if (
            $code !== 1 || $result['issues'] !== ['journal'] ||
            ($result['failure_kind'] ?? null) !== $kind || ($result['chain_check'] ?? null) !== 'stream_head' ||
            str_contains($test->getDisplay(), $replacement) || $before !== $digest()
        ) {
            throw new RuntimeException('The selected Person key diagnostic leaked data or changed recorded facts.');
        }
    } finally {
        $s->connection->pdo->exec('PRAGMA query_only = OFF');
        $config->setConfigKey('event_history', $originalKeys);
    }
}
$s->sql->update('sis_persons', ['directory_restricted' => $directory], $personKey);
$contactKey = ['person_id' => $person->id->value];
$originalContact = $s->sql->one('sis_portal_contacts', $contactKey);
$s->sql->update('sis_portal_contacts', ['encrypted_contact' => 'Fictional private damaged contact'], $contactKey);
try {
    $c->contacts->view($person->id);
    throw new RuntimeException('A damaged contact editor exposed a view.');
} catch (\Domain\Shared\EventSourcing\CorruptHistoryException) {
    // The normal editor refuses the damaged projection until the verified repair is applied.
}
$repairName = 'sis:projections:person-contact';
$repairConsole = $kernel->all()[$repairName]->getApplication();
$autoExit = $repairConsole->isAutoExitEnabled();
$repairConsole->setAutoExit(false);
$mode = \Application\Provider\MaintenanceServiceProvider::mode($app);
$repair = static function (array $extra, int $exit, string $status) use ($kernel, $repairName, $person): array {
    $out = new \Symfony\Component\Console\Output\BufferedOutput();
    $code = $kernel->handle(new \Symfony\Component\Console\Input\ArrayInput($extra + [
        'command' => $repairName, '--person' => $person->id->value, '--json' => true,
    ]), $out);
    $text = $out->fetch();
    $result = json_decode($text, true, flags: JSON_THROW_ON_ERROR);
    if (
        $code !== $exit || ($result['status'] ?? null) !== $status ||
        str_contains($text, 'Fictional') || str_contains($text, $person->id->value)
    ) {
        throw new RuntimeException('Person contact repair returned unexpected or private output.');
    }
    return $result;
};
$businessState = static fn(): array => array_map($s->sql->rows(...), [
    'sis_history_events', 'sis_history_streams', 'sis_history_operations', 'sis_persons',
    'sis_person_identifiers', 'sis_person_addresses', 'sis_person_emergency_contacts', 'sis_person_education',
    'users', 'sis_audit',
]);
$unchanged = $businessState();
$brokenContact = $s->sql->one('sis_portal_contacts', $contactKey);
try {
    $repair(['--apply' => true], 1, 'maintenance_required');
    $s->connection->pdo->exec('PRAGMA query_only = ON');
    try {
        $repair([], 3, 'needs_reconciliation');
    } finally {
        $s->connection->pdo->exec('PRAGMA query_only = OFF');
    }
    $mode->down();
    $s->sql->update('sis_portal_contacts', ['version' => 99], $contactKey);
    $repair(['--apply' => true], 1, 'unsupported_projection');
    $mismatched = $s->sql->one('sis_portal_contacts', $contactKey);
    if (
        (int) $mismatched['version'] !== 99 || $mismatched['encrypted_contact'] !== $brokenContact['encrypted_contact']
    ) {
        throw new RuntimeException('A mismatched contact version was silently adopted.');
    }
    $s->sql->update('sis_portal_contacts', ['version' => $originalContact['version']], $contactKey);
    $repair(['--apply' => true, '--events' => '1'], 3, 'limited');
    if ($brokenContact !== $s->sql->one('sis_portal_contacts', $contactKey)) {
        throw new RuntimeException('Inspecting or limiting a Person repair changed its target.');
    }
    $config->setConfigKey('event_history', ['active_key_id' => 'v1', 'keys' => ['v1' => $replacement]]);
    try {
        $refusal = $repair(['--apply' => true], 1, 'not_verified');
        if (
            ($refusal['failure_kind'] ?? null) !== 'envelope_authentication' ||
            $brokenContact !== $s->sql->one('sis_portal_contacts', $contactKey)
        ) {
            throw new RuntimeException('Unverified Person history did not stop contact repair.');
        }
    } finally {
        $config->setConfigKey('event_history', $originalKeys);
    }
    $repair(['--apply' => true], 0, 'applied');
    $fixed = $s->sql->one('sis_portal_contacts', $contactKey);
    $repair(['--apply' => true], 0, 'ready');
    if (
        $fixed !== $s->sql->one('sis_portal_contacts', $contactKey) || $fixed['id'] !== $originalContact['id'] ||
        $fixed['version'] !== $originalContact['version'] || !$mode->status()->paused() ||
        $unchanged !== $businessState()
    ) {
        throw new RuntimeException('Contact repair changed original identifiers, facts, or later retries.');
    }
} finally {
    $mode->up();
    $repairConsole->setAutoExit($autoExit);
}
$restored = $c->contacts->view($person->id);
if ($restored['version'] !== 1 || $restored['phone'] !== '00012345' || $test->execute($options) !== 0) {
    throw new RuntimeException('The repaired Person contact could not be verified and read.');
}
$c->contacts->save('Fictional new preferred name', '00045678', $restored['address'], $restored['version']);
if ($c->contacts->view($person->id)['phone'] !== '00045678' || $test->execute($options) !== 0) {
    throw new RuntimeException('A repaired Person contact could not accept a normal later edit.');
}

$head = $s->sql->rows('sis_history_streams', [
    'stream_type' => 'person_profile', 'aggregate_id' => $person->id->value,
])[0];
$event = $s->sql->rows('sis_history_events', ['stream_id' => $head['id'], 'position' => 2])[0];
$s->sql->update('sis_history_events', ['sealed_event' => 'fictional-private-damaged-event'], ['id' => $event['id']]);
$damaged = $digest();
$s->connection->pdo->exec('PRAGMA query_only = ON');
if ($test->execute($options) !== 1) {
    throw new RuntimeException('A damaged Person event returned success.');
}
$result = json_decode($test->getDisplay(), true, flags: JSON_THROW_ON_ERROR);
if (
    $result['issues'] !== ['journal'] || ($result['failure_kind'] ?? null) !== 'journal_integrity' ||
    ($result['chain_check'] ?? null) !== 'recorded_event' || str_contains($test->getDisplay(), $event['id']) ||
    str_contains($test->getDisplay(), 'fictional-private-damaged-event') ||
    $test->execute(['--person' => $person->id->value]) !== 1 ||
    !str_contains($test->getDisplay(), 'Chain check: recorded_event.') || $damaged !== $digest()
) {
    throw new RuntimeException('The selected Person event diagnostic misclassified, exposed or changed history.');
}
