<?php

declare(strict_types=1);

// Included inside the isolated connector sandbox; every account and value is fictional.

namespace core\event {
    final class user_updated
    {
        public static function create_from_userid(int $id): self
        {
            return new self();
        }
        public function trigger(): void
        {
            $GLOBALS['privacyEvents'] = ($GLOBALS['privacyEvents'] ?? 0) + 1;
        }
    }
}

namespace {
    if (!class_exists('context_user')) {
        final class context_user
        {
            public function __construct(public int $id)
            {
            }
            public static function instance(int $user): self
            {
                return new self($user + 1000);
            }
        }
    }
    function get_file_storage(): object
    {
        return new class {
            public function delete_area_files(int $context, string $component, string $area): void
            {
                global $DB;
                $q = $DB->pdo->prepare('DELETE FROM files WHERE contextid = ? AND component = ? AND filearea = ?');
                $q->execute([$context, $component, $area]);
            }
        };
    }
    foreach (
        [
            'ALTER TABLE user ADD COLUMN phone1 TEXT DEFAULT ""',
            'ALTER TABLE user ADD COLUMN phone2 TEXT DEFAULT ""',
            'ALTER TABLE user ADD COLUMN picture INTEGER DEFAULT 0',
            'CREATE TABLE files (id INTEGER PRIMARY KEY, contextid INTEGER, component TEXT, filearea TEXT)',
            'CREATE TABLE user_enrolments (id INTEGER PRIMARY KEY, enrolid INTEGER, userid INTEGER, status INTEGER)',
            "INSERT INTO user(id,username,email,maildisplay,phone1,phone2,picture,deleted,suspended) "
                . "VALUES(501,'fictional','fictional@example.invalid',2,'555-0100','555-0101',7,0,0)",
            "INSERT INTO files VALUES(1,1501,'user','icon'),(2,1501,'user','draft')",
            'INSERT INTO user_enrolments VALUES(1,1,501,0)',
        ] as $statement
    ) {
        $DB->pdo->exec($statement);
    }
    $settings['rostersync'] = 1;
    require $plugin . '/classes/local/contact_privacy.php';
    $instance = hash('sha256', $settings['instanceid']);
    $p = ['person' => '01KAT5HZXS0000000000000002', 'user' => '501', 'version' => 1];
    $scenario = $argv[1];
    $refused = false;
    $status = 'none';
    try {
        if ($scenario === 'privacy_disabled') {
            $settings['rostersync'] = 0;
        }
        if ($scenario === 'privacy_denied') {
            $authorized = false;
        }
        if ($scenario === 'privacy_admin') {
            $GLOBALS['fictionalSiteAdmin'] = true;
        }
        if ($scenario === 'privacy_instance') {
            $instance = str_repeat('f', 64);
        }
        if ($scenario === 'privacy_extra') {
            $p['reason'] = 'fictional';
        }
        $status = \local_etsis\local\contact_privacy::execute(
            $instance,
            json_encode($p, JSON_THROW_ON_ERROR),
        )['status'];
        if ($scenario === 'privacy_retry') {
            $status = \local_etsis\local\contact_privacy::execute(
                $instance,
                json_encode($p, JSON_THROW_ON_ERROR),
            )['status'];
        }
    } catch (Throwable) {
        $refused = true;
    }
    $user = $DB->pdo->query('SELECT * FROM user WHERE id = 501')->fetch(PDO::FETCH_ASSOC);
    return [
        'status' => $status,
        'refused' => $refused,
        'maildisplay' => (int) $user['maildisplay'],
        'phone1' => $user['phone1'],
        'phone2' => $user['phone2'],
        'picture' => (int) $user['picture'],
        'email' => $user['email'],
        'icons' => (int) $DB->pdo->query("SELECT COUNT(*) FROM files WHERE filearea = 'icon'")->fetchColumn(),
        'other_files' => (int) $DB->pdo->query("SELECT COUNT(*) FROM files WHERE filearea <> 'icon'")->fetchColumn(),
        'enrollments' => (int) $DB->pdo->query('SELECT COUNT(*) FROM user_enrolments')->fetchColumn(),
        'events' => $GLOBALS['privacyEvents'] ?? 0,
    ];
}
