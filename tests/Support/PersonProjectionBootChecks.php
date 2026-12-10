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
$c->education->save([[
    'key' => 'fictional_school', 'institution' => 'Fictional private school',
    'institution_code' => 'EXAMPLE', 'start_date' => '2020-08-01', 'end_date' => '2024-05-31',
    'major' => 'Arts', 'degree' => 'Diploma', 'conferred_date' => '2024-06-01',
    'gpa' => '3.75', 'gpa_max' => '4.0',
]], 0, '');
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
    $result['status'] !== 'verified' || $result['events_checked'] !== 4 ||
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
$ownerKey = ['user_id' => $person->ownerUserId->value];
$s->sql->update('users', ['first_name' => 'Fictional linked account drift'], $ownerKey);
$otherOwner = $s->user();
$s->sql->update(
    'users',
    ['first_name' => $person->givenName, 'last_name' => $person->familyName],
    ['user_id' => $otherOwner->value],
);
$linkCases = [
    ['account_name_mismatch', ['account_link'], $person->ownerUserId],
    ['recorded_owner_mismatch', ['identity', 'account_link'], $otherOwner],
];
foreach ($linkCases as [$linkIssue, $issues, $owner]) {
    $s->sql->update('sis_persons', ['owner_user_id' => $owner->value], $personKey);
    $before = $digest();
    $s->connection->pdo->exec('PRAGMA query_only = ON');
    try {
        $code = $test->execute($options);
        $display = $test->getDisplay();
        $result = json_decode($display, true, flags: JSON_THROW_ON_ERROR);
        if (
            $code !== 1 || $result['issues'] !== $issues || ($result['account_link_check'] ?? null) !== $linkIssue ||
            array_key_exists('failure_kind', $result) || $before !== $digest() ||
            str_contains($display, 'Fictional') || str_contains($display, $owner->value) ||
            $test->execute(['--person' => $person->id->value]) !== 1 ||
            !str_contains($test->getDisplay(), 'Account link check: ' . $linkIssue . '.')
        ) {
            throw new RuntimeException('Account-link triage misclassified, exposed, or changed a profile.');
        }
    } finally {
        $s->connection->pdo->exec('PRAGMA query_only = OFF');
    }
}
$s->sql->update('sis_persons', ['owner_user_id' => $person->ownerUserId->value], $personKey);
$s->sql->update('users', ['first_name' => $person->givenName], $ownerKey);
if (
    $test->execute($options) !== 0 ||
    array_key_exists('account_link_check', json_decode($test->getDisplay(), true, flags: JSON_THROW_ON_ERROR))
) {
    throw new RuntimeException('A healthy account link retained a stale diagnostic.');
}
$contactKey = ['person_id' => $person->id->value];
$originalContact = $s->sql->one('sis_portal_contacts', $contactKey);
$s->sql->update('sis_portal_contacts', ['encrypted_contact' => 'Fictional private damaged contact'], $contactKey);
try {
    $c->contacts->view($person->id);
    throw new RuntimeException('A damaged contact editor exposed a view.');
} catch (\Domain\Shared\EventSourcing\CorruptHistoryException) {
    // The normal editor refuses the damaged projection until the verified repair is applied.
}
$repairName = 'sis:projections:person-profile';
$repairConsole = $kernel->all()[$repairName]->getApplication();
$autoExit = $repairConsole->isAutoExitEnabled();
$repairConsole->setAutoExit(false);
$mode = \Application\Provider\MaintenanceServiceProvider::mode($app);
$repair = static function (array $extra, int $exit, string $status) use ($kernel, $repairName, $person): array {
    $out = new \Symfony\Component\Console\Output\BufferedOutput();
    $code = $kernel->handle(new \Symfony\Component\Console\Input\ArrayInput($extra + [
        'command' => $repairName, '--person' => $person->id->value, '--component' => 'contact', '--json' => true,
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

$emergency = $c->emergency->view($person->id);
$education = $c->education->view($person->id);
$priorContact = $s->sql->one('sis_portal_contacts', $contactKey);
$parts = [
    'emergency_contacts' => ['sis_person_emergency_contacts', 'encrypted_contacts', $emergency, $c->emergency],
    'education' => ['sis_person_education', 'encrypted_background', $education, $c->education],
];
$originalParts = [];
$independentFacts = static fn(): array => array_map($s->sql->rows(...), [
    'sis_history_events', 'sis_history_streams', 'sis_history_operations', 'sis_persons', 'sis_person_identifiers',
    'sis_person_addresses', 'sis_portal_contacts', 'users', 'sis_audit',
]);
$originalFacts = $independentFacts();
foreach ($parts as $part => [$table, $column, $facts, $editor]) {
    $originalParts[$part] = $s->sql->one($table, $contactKey);
    $s->sql->update($table, [$column => 'Fictional private unusable projection'], $contactKey);
    try {
        $editor->view($person->id);
        throw new RuntimeException('A damaged profile area returned an editor view.');
    } catch (\Domain\Shared\EventSourcing\CorruptHistoryException) {
        // The ordinary view refuses damaged data until an authorized repair restores the projection.
    }
}
$repairConsole->setAutoExit(false);
$mode->down();
try {
    $repair(['--component' => 'sis_person_addresses', '--apply' => true], 2, 'invalid_input');
    foreach ($parts as $part => [$table, $column, $facts, $editor]) {
        $selected = ['--component' => $part];
        $s->connection->pdo->exec('PRAGMA query_only = ON');
        try {
            $repair($selected, 3, 'needs_reconciliation');
        } finally {
            $s->connection->pdo->exec('PRAGMA query_only = OFF');
        }
        $repair($selected + ['--apply' => true], 0, 'applied');
        $fixed = $s->sql->one($table, $contactKey);
        $repair($selected + ['--apply' => true], 0, 'ready');
        if (
            $fixed !== $s->sql->one($table, $contactKey) ||
            array_diff_key($fixed, [$column => true]) !== array_diff_key($originalParts[$part], [$column => true]) ||
            $editor->view($person->id) !== $facts ||
            $originalFacts !== $independentFacts()
        ) {
            throw new RuntimeException('Repair changed the original profile facts or the other protected records.');
        }
        if (
            $part === 'emergency_contacts' &&
            $s->sql->one('sis_person_education', $contactKey)['encrypted_background']
            !== 'Fictional private unusable projection'
        ) {
            throw new RuntimeException('The emergency repair also changed educational background.');
        }
    }
} finally {
    $mode->up();
    $repairConsole->setAutoExit($autoExit);
}
$emergency['contacts'][0]['phone'] = '00089213';
$c->emergency->save($emergency['contacts'], $emergency['version']);
$education['entries'][0]['major'] = 'History';
unset($education['entries'][0]['review_status'], $education['entries'][0]['feedback']);
$c->education->save($education['entries'], $education['version'], 'Fictional normal follow-up edit.');
if (
    $c->emergency->view($person->id)['contacts'][0]['phone'] !== '00089213' ||
    $c->education->view($person->id)['entries'][0]['major'] !== 'History' ||
    $s->sql->one('sis_portal_contacts', $contactKey) !== $priorContact || $test->execute($options) !== 0
) {
    throw new RuntimeException('Normal edits failed after the independent profile repairs.');
}

$mailing = [[
    'id' => \Domain\Shared\ValueObject\EntityId::generate()->value,
    'purpose' => 'mailing', 'lines' => 'Fictional dated mailing line',
    'locality' => 'Example', 'region' => 'MA', 'postal_code' => '00123', 'country_code' => 'US',
    'valid_from' => '2026-01-01', 'valid_until' => null,
]];
$c->addresses->save($mailing, 0);
$originalBook = $c->addresses->view($person->id);
$addressRow = $s->sql->one('sis_person_addresses', $contactKey);
$contactAfterMailing = $s->sql->one('sis_portal_contacts', $contactKey);
if (
    !$originalBook['mailing_managed'] || $c->contacts->view($person->id)['address'] !== $originalBook['mailing_address']
) {
    throw new RuntimeException('The fictional address did not establish dated mailing.');
}
$s->sql->update('sis_person_addresses', ['encrypted_addresses' => 'Fictional private damaged address'], $contactKey);
try {
    $c->contacts->view($person->id);
    throw new RuntimeException('A damaged address view did not block the dependent contact reader.');
} catch (\Domain\Shared\EventSourcing\CorruptHistoryException) {
    // Contact uses the dated address projection after mailing management is accepted.
}
$addressFacts = static fn(): array => array_map($s->sql->rows(...), [
    'sis_history_events', 'sis_history_streams', 'sis_history_operations', 'sis_persons', 'sis_person_identifiers',
    'sis_portal_contacts', 'sis_person_emergency_contacts', 'sis_person_education', 'users', 'sis_audit',
]);
$recordedFacts = $addressFacts();
$unrepaired = $s->sql->one('sis_person_addresses', $contactKey);
$selected = ['--component' => 'addresses'];
$repairConsole->setAutoExit(false);
$mode->down();
try {
    $s->connection->pdo->exec('PRAGMA query_only = ON');
    try {
        $repair($selected, 3, 'needs_reconciliation');
    } finally {
        $s->connection->pdo->exec('PRAGMA query_only = OFF');
    }
    $s->sql->update('sis_portal_contacts', ['encrypted_contact' => 'Fictional private contact damage'], $contactKey);
    $repair($selected + ['--apply' => true], 1, 'not_verified');
    if ($unrepaired !== $s->sql->one('sis_person_addresses', $contactKey)) {
        throw new RuntimeException('A damaged companion contact row did not stop address repair.');
    }
    $s->sql->update('sis_portal_contacts', [
        'encrypted_contact' => $contactAfterMailing['encrypted_contact'],
    ], $contactKey);
    $repair($selected + ['--apply' => true], 0, 'applied');
    $repaired = $s->sql->one('sis_person_addresses', $contactKey);
    $repair($selected + ['--apply' => true], 0, 'ready');
    if (
        $repaired !== $s->sql->one('sis_person_addresses', $contactKey) ||
        $repaired['version'] !== $addressRow['version'] || $repaired['id'] !== $addressRow['id'] ||
        $recordedFacts !== $addressFacts()
    ) {
        throw new RuntimeException('Address repair changed protected facts, contact data, or row identity.');
    }
} finally {
    $mode->up();
    $repairConsole->setAutoExit($autoExit);
}
$recovered = $c->addresses->view($person->id);
if (
    $recovered['addresses'] !== $originalBook['addresses'] || !$recovered['mailing_managed'] ||
    $c->contacts->view($person->id)['address'] !== $originalBook['mailing_address']
) {
    throw new RuntimeException('Address repair lost the recorded mailing choice or blocked the original editor.');
}
$changedAddress = $mailing;
$changedAddress[0]['lines'] = 'Fictional later mailing line';
$c->addresses->save($changedAddress, $recovered['version']);
$laterFacts = $digest();
$c->addresses->save($mailing, 0);
if (
    $digest() !== $laterFacts || !str_contains($c->contacts->view($person->id)['address'], 'later mailing line') ||
    $s->sql->one('sis_portal_contacts', $contactKey) !== $contactAfterMailing || $test->execute($options) !== 0
) {
    throw new RuntimeException('A later address edit or the original accepted retry did not preserve current facts.');
}

$projectionParts = [
    'contact' => ['sis_portal_contacts', 'encrypted_contact'],
    'addresses' => ['sis_person_addresses', 'encrypted_addresses'],
    'emergency_contacts' => ['sis_person_emergency_contacts', 'encrypted_contacts'],
    'education' => ['sis_person_education', 'encrypted_background'],
];
$journalAndIdentity = static fn(): array => array_map($s->sql->rows(...), [
    'sis_history_events', 'sis_history_streams', 'sis_history_operations', 'sis_persons',
    'sis_person_identifiers', 'users', 'sis_audit',
]);
$beforeRestoration = $journalAndIdentity();
$repairConsole->setAutoExit(false);
$mode->down();
try {
    $repair(['--person' => $legacy->id->value, '--apply' => true], 1, 'unrecorded');
    if ($s->sql->rows('sis_portal_contacts', ['person_id' => $legacy->id->value], 1) !== []) {
        throw new RuntimeException('Missing earlier contact history became an invented projection.');
    }
    foreach ($projectionParts as $part => [$table, $column]) {
        $otherTables = array_values(array_diff(array_column($projectionParts, 0), [$table]));
        $otherState = array_map($s->sql->rows(...), $otherTables);
        $original = $s->sql->one($table, $contactKey);
        $s->sql->execute('DELETE FROM ' . $s->sql->quote($table) . ' WHERE person_id = ?', [$person->id->value]);
        $selected = ['--component' => $part];
        $s->connection->pdo->exec('PRAGMA query_only = ON');
        try {
            $repair($selected, 3, 'missing_projection');
            if ($s->sql->rows($table, $contactKey, 1) !== []) {
                throw new RuntimeException('Read-only inspection installed a missing projection.');
            }
        } finally {
            $s->connection->pdo->exec('PRAGMA query_only = OFF');
        }
        $repair($selected + ['--apply' => true], 0, 'restored');
        $restoredRow = $s->sql->one($table, $contactKey);
        $repair($selected + ['--apply' => true], 0, 'ready');
        if (
            $restoredRow !== $s->sql->one($table, $contactKey) ||
            $restoredRow['id'] === $original['id'] ||
            array_diff_key($restoredRow, ['id' => true, $column => true]) !==
                array_diff_key($original, ['id' => true, $column => true]) ||
            $otherState !== array_map($s->sql->rows(...), $otherTables) ||
            $beforeRestoration !== $journalAndIdentity()
        ) {
            throw new RuntimeException('Restoring a missing profile row changed other protected evidence.');
        }
    }

    $pair = ['--component' => 'contact_addresses'];
    $pairTables = array_column(array_intersect_key($projectionParts, array_flip(['contact', 'addresses'])), 0);
    $readPair = static fn(): array => array_map(
        static fn(string $table): array => $s->sql->rows($table, $contactKey, 1),
        $pairTables,
    );
    $originalPair = $readPair();
    $s->sql->update('sis_person_addresses', ['version' => -1], $contactKey);
    $mismatchedPair = $readPair();
    $repair($pair + ['--apply' => true], 1, 'unsupported_projection');
    if ($mismatchedPair !== $readPair()) {
        throw new RuntimeException('The coupled repair touched a view with a mismatched version.');
    }
    foreach ($pairTables as $table) {
        $s->sql->execute('DELETE FROM ' . $s->sql->quote($table) . ' WHERE person_id = ?', [$person->id->value]);
    }
    $repair(['--component' => 'contact'], 1, 'not_verified');
    $repair(['--component' => 'addresses'], 1, 'not_verified');
    $s->connection->pdo->exec('PRAGMA query_only = ON');
    try {
        $repair($pair, 3, 'missing_projection');
    } finally {
        $s->connection->pdo->exec('PRAGMA query_only = OFF');
    }
    $s->connection->pdo->exec(
        "CREATE TRIGGER fail_pair BEFORE INSERT ON sis_person_addresses
            WHEN EXISTS (SELECT 1 FROM sis_portal_contacts WHERE person_id = NEW.person_id)
            BEGIN SELECT RAISE(ABORT, 'fictional-private-pair-failure'); END",
    );
    $repair($pair + ['--apply' => true], 1, 'not_verified');
    $s->connection->pdo->exec('DROP TRIGGER fail_pair');
    if ($readPair() !== [[], []] || $beforeRestoration !== $journalAndIdentity()) {
        throw new RuntimeException('The coupled repair left a partial write.');
    }
    $repair($pair + ['--apply' => true], 0, 'restored');
    $restoredPair = $readPair();
    $repair($pair + ['--apply' => true], 0, 'ready');
    foreach ($restoredPair as $index => [$row]) {
        $originalRow = $originalPair[$index][0];
        if ($row['id'] === $originalRow['id'] || $row['version'] !== $originalRow['version']) {
            throw new RuntimeException('The coupled repair did not restore the recorded version in a new view.');
        }
    }
    if ($restoredPair !== $readPair() || $beforeRestoration !== $journalAndIdentity()) {
        throw new RuntimeException('The coupled repair changed verified views or protected evidence on retry.');
    }

    $all = ['--component' => 'all_profile_views'];
    $readViews = static fn(): array => array_map($s->sql->rows(...), array_column($projectionParts, 0));
    $originalViews = $readViews();
    $repair($all + ['--person' => $legacy->id->value, '--apply' => true], 1, 'unrecorded');
    if ($originalViews !== $readViews()) {
        throw new RuntimeException('An unrecorded profile was changed by grouped recovery.');
    }

    $educationTable = $projectionParts['education'][0];
    $educationRow = $s->sql->one($educationTable, $contactKey);
    $s->sql->update($educationTable, ['encrypted_background' => 'fictional-damaged-education'], $contactKey);
    $s->sql->execute('DELETE FROM sis_portal_contacts WHERE person_id = ?', [$person->id->value]);
    $damagedViews = $readViews();
    $s->connection->pdo->exec('PRAGMA query_only = ON');
    try {
        $repair($all, 3, 'missing_projection');
        if (
            $test->execute($options) !== 1 ||
            (json_decode($test->getDisplay(), true, flags: JSON_THROW_ON_ERROR)['profile_view_checks'] ?? null) !== [
                'contact' => 'missing_projection', 'education' => 'unreadable_projection',
            ] ||
            $test->execute(['--person' => $person->id->value]) !== 1 ||
            !str_contains($test->getDisplay(), 'Profile view check: education (unreadable_projection).')
        ) {
            throw new RuntimeException('The selected diagnostic did not distinguish the two damaged views.');
        }
    } finally {
        $s->connection->pdo->exec('PRAGMA query_only = OFF');
    }
    $repair($all + ['--apply' => true, '--events' => '1'], 3, 'limited');
    if ($readViews() !== $damagedViews) {
        throw new RuntimeException('Inspecting or limiting grouped recovery changed a view.');
    }
    $s->connection->pdo->exec(
        "CREATE TRIGGER fail_full_profile BEFORE UPDATE ON sis_person_education
            WHEN EXISTS (SELECT 1 FROM sis_portal_contacts WHERE person_id = NEW.person_id)
            BEGIN SELECT RAISE(ABORT, 'Fictional private projection failure'); END",
    );
    $repair($all + ['--apply' => true], 1, 'not_verified');
    $s->connection->pdo->exec('DROP TRIGGER fail_full_profile');
    if ($readViews() !== $damagedViews || $beforeRestoration !== $journalAndIdentity()) {
        throw new RuntimeException('A later failure did not roll back the entire profile view repair.');
    }
    $repair($all + ['--apply' => true], 0, 'restored');
    $repairedViews = $readViews();
    $repair($all + ['--apply' => true], 0, 'ready');
    if (
        $repairedViews !== $readViews() ||
        $repairedViews[1] !== $originalViews[1] ||
        $repairedViews[2] !== $originalViews[2] ||
        $educationRow['id'] !== $s->sql->one($educationTable, $contactKey)['id'] ||
        $beforeRestoration !== $journalAndIdentity()
    ) {
        throw new RuntimeException('Grouped recovery changed healthy views, row identity or protected evidence.');
    }
} finally {
    $mode->up();
    $repairConsole->setAutoExit($autoExit);
}
if (
    $test->execute($options) !== 0 ||
    !str_contains($c->contacts->view($person->id)['address'], 'later mailing line') ||
    $c->emergency->view($person->id)['contacts'][0]['phone'] !== '00089213' ||
    $c->education->view($person->id)['entries'][0]['major'] !== 'History'
) {
    throw new RuntimeException('The restored views did not reopen with their retained values.');
}
$beforeAddressRetry = $digest();
$c->addresses->save($mailing, 0);
if ($digest() !== $beforeAddressRetry) {
    throw new RuntimeException('A retry of the original address command changed the restored profile.');
}

// Simulate damaged installations without the normal uniqueness constraint.
$repairConsole->setAutoExit(false);
$mode->down();
try {
    foreach (['sis_portal_contacts', 'sis_person_addresses', 'sis_person_identifiers'] as $table) {
        $s->sql->execute("ALTER TABLE $table RENAME TO saved_projection");
        $s->sql->execute("CREATE TABLE $table AS SELECT * FROM saved_projection");
        try {
            $s->sql->execute(
                "INSERT INTO $table SELECT * FROM saved_projection WHERE person_id = ?",
                [$person->id->value],
            );
            $ambiguous = $digest();
            $repair([], 1, 'not_verified');
            $repair(['--apply' => true], 1, 'not_verified');
            if ($ambiguous !== $digest()) {
                throw new RuntimeException('Repair selected or changed a row from an ambiguous profile.');
            }
        } finally {
            $s->sql->execute("DROP TABLE $table");
            $s->sql->execute("ALTER TABLE saved_projection RENAME TO $table");
        }
    }

    $contactRow = $s->sql->one('sis_portal_contacts', $contactKey);
    $s->sql->update('sis_portal_contacts', ['encrypted_contact' => 'Fictional damaged contact'], $contactKey);
    $beforeCompanionChange = $digest();
    $replacementId = $s->connection->pdo->quote(\Domain\Shared\ValueObject\EntityId::generate()->value);
    $s->connection->pdo->exec(
        "CREATE TRIGGER replace_companion AFTER UPDATE ON sis_portal_contacts
            BEGIN UPDATE sis_person_addresses SET id = $replacementId WHERE person_id = NEW.person_id; END",
    );
    try {
        $repair(['--apply' => true], 3, 'changed');
        if ($beforeCompanionChange !== $digest()) {
            throw new RuntimeException('Repair committed despite a replacement of the companion row.');
        }
    } finally {
        $s->connection->pdo->exec('DROP TRIGGER replace_companion');
    }
    $repair(['--apply' => true], 0, 'applied');
    if (
        $contactRow['id'] !== $s->sql->one('sis_portal_contacts', $contactKey)['id'] ||
        $test->execute($options) !== 0
    ) {
        throw new RuntimeException('Profile repair did not reopen after the controlled failure.');
    }
} finally {
    $mode->up();
    $repairConsole->setAutoExit($autoExit);
}

$head = $s->sql->rows('sis_history_streams', [
    'stream_type' => 'person_profile', 'aggregate_id' => $person->id->value,
])[0];
$event = $s->sql->rows('sis_history_events', ['stream_id' => $head['id'], 'position' => 2])[0];
$repairConsole->setAutoExit(false);
$mode->down();
try {
    foreach ([0, (int) $head['version'] + 1] as $position) {
        $extra = array_replace($event, [
            'id' => \Domain\Shared\ValueObject\EntityId::generate()->value,
            'event_id' => \Domain\Shared\ValueObject\EntityId::generate()->value,
            'position' => $position,
        ]);
        $s->sql->insert('sis_history_events', $extra);
        $beforeExtra = $digest();
        $s->connection->pdo->exec('PRAGMA query_only = ON');
        try {
            $refused = $test->execute($options);
            $output = $test->getDisplay();
            $check = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
            if (
                $refused !== 1 || $check['issues'] !== ['journal'] ||
                ($check['chain_check'] ?? null) !== 'chain_continuity' ||
                array_key_exists('profile_view_checks', $check) || str_contains($output, $extra['id'])
            ) {
                throw new RuntimeException('Person diagnosis accepted a journal row outside the committed range.');
            }
        } finally {
            $s->connection->pdo->exec('PRAGMA query_only = OFF');
        }
        $failure = $repair(['--apply' => true], 1, 'not_verified');
        if (($failure['chain_check'] ?? null) !== 'chain_continuity' || $digest() !== $beforeExtra) {
            throw new RuntimeException('Person repair accepted or changed an out-of-range journal row.');
        }
        $s->sql->execute('DELETE FROM sis_history_events WHERE id = ?', [$extra['id']]);
    }
    $tip = EventStoreFixture::history($s->connection->queryBuilder())->latest(
        new \Domain\Shared\EventSourcing\StreamReference(
            new \Domain\Person\ValueObject\PersonProfileId($person->id->value),
            'person_profile',
        ),
    );
    $receiptKey = ['id' => $tip->context->correlation->value];
    $receipt = $s->sql->one('sis_history_operations', $receiptKey);
    $s->sql->update('sis_portal_contacts', ['encrypted_contact' => 'Fictional damaged contact'], $contactKey);
    $envelope = json_decode($receipt['sealed_receipt'], true, flags: JSON_THROW_ON_ERROR);
    $lastByte = substr($envelope['ciphertext'], -1);
    $envelope['ciphertext'] = substr($envelope['ciphertext'], 0, -1) . ($lastByte === '0' ? '1' : '0');
    $s->sql->update(
        'sis_history_operations',
        ['sealed_receipt' => json_encode($envelope, JSON_THROW_ON_ERROR)],
        $receiptKey,
    );
    $receiptFailure = [
        'status' => 'not_verified', 'failure_kind' => 'envelope_authentication', 'failure_stage' => 'operation_receipt',
    ];
    $beforeReceiptRefusal = $digest();
    $s->connection->pdo->exec('PRAGMA query_only = ON');
    try {
        $inspection = $repair([], 1, 'not_verified');
    } finally {
        $s->connection->pdo->exec('PRAGMA query_only = OFF');
    }
    if (
        $inspection !== $receiptFailure || $repair(['--apply' => true], 1, 'not_verified') !== $receiptFailure ||
        $beforeReceiptRefusal !== $digest()
    ) {
        throw new RuntimeException('A damaged tip receipt was misclassified or changed during Person recovery.');
    }
    $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$receiptKey['id']]);
    $beforeReceiptRefusal = $digest();
    $receiptFailure['failure_kind'] = 'journal_integrity';
    if ($repair(['--apply' => true], 1, 'not_verified') !== $receiptFailure || $beforeReceiptRefusal !== $digest()) {
        throw new RuntimeException('Person recovery applied without the tip operation receipt.');
    }
    $s->sql->insert('sis_history_operations', $receipt);
    $repair(['--apply' => true], 0, 'applied');
    $olderPage = EventStoreFixture::history($s->connection->queryBuilder())->page(
        new \Domain\Shared\EventSourcing\StreamReference(
            new \Domain\Person\ValueObject\PersonProfileId($person->id->value),
            'person_profile',
        ),
        limit: 1,
    );
    $olderKey = ['id' => $olderPage->events[0]->context->correlation->value];
    $olderReceipt = $s->sql->one('sis_history_operations', $olderKey);
    $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$olderKey['id']]);
    $beforeReceiptRefusal = $digest();
    if (
        $olderKey === $receiptKey || $repair(['--apply' => true], 1, 'not_verified') !== $receiptFailure ||
        $beforeReceiptRefusal !== $digest()
    ) {
        throw new RuntimeException('A valid tip receipt masked a missing earlier Person receipt.');
    }
    $s->sql->insert('sis_history_operations', $olderReceipt);
    $s->sql->update('sis_portal_contacts', ['encrypted_contact' => 'Fictional damaged contact'], $contactKey);
    $beforeReceiptChange = $digest();
    $quotedOlderReceipt = $s->connection->pdo->quote($olderKey['id']);
    $s->connection->pdo->exec(
        "CREATE TRIGGER change_older_receipt AFTER UPDATE ON sis_portal_contacts
            BEGIN DELETE FROM sis_history_operations WHERE id = $quotedOlderReceipt; END",
    );
    try {
        $repair(['--apply' => true], 3, 'changed');
        if ($beforeReceiptChange !== $digest()) {
            throw new RuntimeException('Changing an earlier receipt did not roll back the staged repair.');
        }
    } finally {
        $s->connection->pdo->exec('DROP TRIGGER change_older_receipt');
    }
    $repair(['--apply' => true], 0, 'applied');
    $repair(['--apply' => true], 0, 'ready');
} finally {
    $mode->up();
    $repairConsole->setAutoExit($autoExit);
}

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
