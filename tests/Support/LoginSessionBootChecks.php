<?php

declare(strict_types=1);

// Included only by the isolated bootstrap process; no institutional .env, database or mail.
require_once __DIR__ . "/SisFixture.php";
$sis = new SisFixture();
$sis->clock->time = new DateTimeImmutable("now", new DateTimeZone("UTC"));
foreach (["token", "password", "username", "middle_name", "created_on"] as $column) {
    $sis->connection->pdo->exec("ALTER TABLE users ADD COLUMN " . $column . " VARCHAR(191)");
}
$password = "Fictional sign-in password only";
$sis->sql->update(
    "users",
    [
        "token" => "fictional-browser-token",
        "password" => password_hash($password, PASSWORD_BCRYPT, ["cost" => 4]),
        "email" => "fictional@example.invalid",
    ],
    ["user_id" => $sis->access->actor->value],
);
$app->delegate(\Qubus\Expressive\Connection::class, static fn() => $sis->connection);
$app->delegate(\Qubus\Expressive\Database::class, static fn() => $sis->connection->queryBuilder());
$app->delegate(\Infrastructure\Persistence\SqlRecords::class, static fn() => $sis->sql);
$app->delegate(\Domain\Shared\Persistence\UnitOfWork::class, static fn() => $sis->transactions);
$app->delegate(\Domain\Shared\Service\Clock::class, static fn() => $sis->clock);
$app->delegate(\Infrastructure\EventSourcing\ProtectedEventCodec::class, static fn() =>
    new \Infrastructure\EventSourcing\ProtectedEventCodec(EventStoreFixture::config($sis->connection->queryBuilder())));

// The isolated probe is not a CMS page; keep the unrelated catch-all router out of this fixture.
$app->booting(static function () use ($app): void {
    $app->configContainer->getConfigKey("vihzhuo");
    $app->configContainer->setConfigKey("vihzhuo", ["router" => ["use_router" => false]]);
});
$kernel->bootstrap();
if (
    !$app->make(\Domain\User\Service\InstitutionalIdentityProvider::class)
    instanceof \Infrastructure\Security\OpenIdInstitutionalProvider
    || !$app->make(\Domain\User\Repository\InstitutionalAccountReader::class)
        instanceof \Infrastructure\Security\SqlInstitutionalAccountReader
) {
    throw new RuntimeException('Institutional sign-in verification and account source ports did not resolve.');
}
// Several independent sign-in scenarios share this fixture's one address; production remains five attempts.
$app->configContainer->setConfigKey("throttle", ["max_attempts" => 20, "ttl" => 600]);
$app->configContainer->setConfigKey("app", [
    "crypto_key" => \Defuse\Crypto\Key::createNewRandomKey()->saveToAsciiSafeString(),
]);
$attempts = $app->make(\Domain\User\Service\InstitutionalLoginAttempts::class);
if (
    !$app->make(\Domain\User\Repository\InstitutionalAttemptRepository::class)
    instanceof \Infrastructure\Security\SqlInstitutionalAttemptRepository
    || $attempts->prune()['examined'] !== 0
) {
    throw new RuntimeException('Institutional attempt storage did not resolve through the actual provider.');
}
$attemptCleanup = new \Symfony\Component\Console\Tester\CommandTester(
    $kernel->all()['sis:auth:prune-institutional-attempts']
);
if (
    $attemptCleanup->execute([]) !== 0
    || !str_contains($attemptCleanup->getDisplay(), 'Preview only; no records changed')
    || $attemptCleanup->execute(['--limit' => '501']) !== 2
) {
    throw new RuntimeException('Institutional attempt cleanup registration/default/bounds failed.');
}
$app->router->baseMiddleware = [
    "sis.privacy",
    "moodle.session.channel",
    "user.cookie.decrypt",
    "auth.session.authority",
    "csrf.protection",
    "bind.request",
    "workspace.access",
    "php.debugbar",
];
$app->router->get("/portal/session-probe/", static function () use (
    $app,
): \Psr\Http\Message\ResponseInterface {
    $proof = $app
        ->make(\Application\Http\Security\LoginCookieReader::class)
        ->read(\Codefy\Framework\Http\RequestContext::get());
    if ($proof === null) {
        throw new \Domain\Shared\Exception\AccessDeniedException("Sign in required.");
    }
    $session = $app->make(\Domain\User\Service\LoginSessionAuthority::class)->current($proof);
    return new \Laminas\Diactoros\Response\JsonResponse(["reference" => $session->id->value]);
});
$app->router->post('/sis/session-probe/', static fn() => new \Laminas\Diactoros\Response\JsonResponse(['ok' => true]));
$app->router->get('/admin/workspace-access-probe/', static fn() =>
    new \Laminas\Diactoros\Response\JsonResponse(['workspace' => true]));
$app->router->post('/admin/workspace-access-probe/', static fn() =>
    new \Laminas\Diactoros\Response\JsonResponse(['workspace' => true]));
$app->router->get('/sis/ui/access-probe/', static fn() =>
    new \Laminas\Diactoros\Response\JsonResponse(['workspace' => true]));
$request = static function (
    string $path,
    string $method = "GET",
    ?string $cookie = null,
    array $body = [],
    bool $csrf = true,
): \Qubus\Http\ServerRequest {
    $request = new \Qubus\Http\ServerRequest(
        [],
        [],
        "https://campus.example.invalid" . $path,
        $method,
    )->withParsedBody($body);
    if ($cookie !== null) {
        $request = $request->withCookieParams(["USERSESSID" => $cookie]);
    }
    if ($csrf) {
        $request = $request
            ->withHeader("X-CSRF-Token", "fictionalcsrftoken")
            ->withAttribute(
                \Codefy\Framework\Http\Middleware\Csrf\CsrfTokenMiddleware::CSRF_SESSION_ATTRIBUTE,
                "fictionalcsrftoken",
            );
    }
    return $request;
};
$cookieFrom = static function (\Psr\Http\Message\ResponseInterface $response): ?string {
    foreach ($response->getHeader("Set-Cookie") as $header) {
        $cookie = \Qubus\Http\Cookies\SetCookieCollection::fromSetCookieString($header);
        if ($cookie->getName() === "USERSESSID") {
            return $cookie->getValue();
        }
    }
    return null;
};
foreach (['/admin/', '/admin/profile/', '/admin/workspace-access-probe/'] as $guestPage) {
    $guest = $app->router->match($request($guestPage));
    if ($guest->getStatusCode() !== 302 || $guest->getHeaderLine('Location') !== '/login/') {
        throw new RuntimeException('A workspace page did not require current browser authentication.');
    }
}
$credentials = ["email" => "fictional@example.invalid", "password" => $password];
$missing = $app->router->match($request("/auth/", "POST", body: $credentials, csrf: false));
if ($missing->getStatusCode() !== 403 || $sis->sql->rows("sis_login_sessions") !== []) {
    throw new RuntimeException(
        "Login expected CSRF rejection 403; received HTTP " . $missing->getStatusCode() . ".",
    );
}
$catalogSelection = [
    'section' => \Domain\Shared\ValueObject\EntityId::generate()->value,
    'term' => $sis->term->value,
];
$selection = ['continue' => 'registration'] + $catalogSelection;
$guest = $app->router->match($request('/portal/student/registration/')->withQueryParams(
    $catalogSelection + ['return_url' => 'https://example.invalid', 'enrollment' => $sis->term->value]
));
if ($guest->getHeaderLine('Location') !== '/login/?' . http_build_query($selection)) {
    throw new RuntimeException('Guest registration lost the public selection or retained unrelated fields.');
}
// Initialize the CSRF view helper before rendering the sign-in form.
$app->make(\Codefy\Framework\Http\Middleware\Csrf\CsrfTokenMiddleware::class);
$signIn = $app->router->match($request('/login/')->withQueryParams($selection));
foreach ($selection as $key => $value) {
    if (!str_contains((string) $signIn->getBody(), 'name="' . $key . '" value="' . $value . '"')) {
        throw new RuntimeException('Sign-in lost the public catalog selection.');
    }
}
$login = $app->router->match($request('/auth/', 'POST', body: $credentials + $selection));
$first = $cookieFrom($login);
if (
    $login->getStatusCode() !== 302 ||
    !$first ||
    !str_contains($login->getHeaderLine("Cache-Control"), "no-store")
) {
    throw new RuntimeException("The native sign-in flow failed.");
}
$resume = $app->router->match($request('/portal/sign-in/', cookie: $first)->withQueryParams($selection));
if (
    $login->getHeaderLine('Location') !== '/portal/sign-in/?' . http_build_query($selection)
    || $resume->getHeaderLine('Location') !== '/portal/student/registration/?' . http_build_query($catalogSelection)
) {
    throw new RuntimeException('Sign-in did not restore the chosen public section and term.');
}
$probe = $app->router->match($request("/portal/session-probe/", cookie: $first));
if ($probe->getStatusCode() !== 200) {
    throw new RuntimeException("The real Gate could not register its sign-in reference.");
}
$firstRef = json_decode((string) $probe->getBody(), true, flags: JSON_THROW_ON_ERROR)["reference"];

// Exercise workspace exclusion with the real SQL Gate and the authenticated browser envelope.
$accessRepository = $app->make(\Domain\Access\Repository\AccessRepository::class);
foreach (['parent', 'student', 'user', 'staff', 'faculty', 'admin', 'super', 'manager'] as $roleName) {
    $roleId = $accessRepository->roleNamed($roleName)->id;
    $accessRepository->assign(\Domain\Access\Enum\GrantKind::UserRole, $sis->access->actor, $roleId, true);
    $portalOnly = in_array($roleName, ['parent', 'student', 'user'], true);
    if ($portalOnly) {
        $dashboardId = new \Domain\Shared\ValueObject\EntityId(
            $sis->sql->one('sis_access_permissions', ['name' => 'admin:dashboard'])['id']
        );
        $accessRepository->assign(\Domain\Access\Enum\GrantKind::RolePermission, $roleId, $dashboardId, true);
    }

    foreach (['/admin/', '/admin/profile/', '/admin/workspace/people/', '/admin/workspace-access-probe/'] as $path) {
        $result = $app->router->match($request($path, cookie: $first));
        if (
            $portalOnly && ($result->getStatusCode() !== 302
            || $result->getHeaderLine('Location') !== '/portal/student/')
        ) {
            throw new RuntimeException('A portal-only role reached a direct workspace page.');
        }
        if (!str_contains($result->getHeaderLine('Cache-Control'), 'no-store')) {
            throw new RuntimeException('Workspace access responses lost their privacy headers.');
        }
    }
    $api = $app->router->match($request('/sis/ui/access-probe/', cookie: $first));
    $write = $app->router->match($request('/admin/workspace-access-probe/', 'POST', $first));
    if (
        $api->getStatusCode() !== ($portalOnly ? 403 : 200)
        || $write->getStatusCode() !== ($portalOnly ? 403 : 200)
    ) {
        throw new RuntimeException('The workspace server boundary disagreed with current role authority.');
    }
    $landing = $app->router->match($request('/portal/sign-in/', cookie: $first));
    if (
        $landing->getStatusCode() !== 302
        || $landing->getHeaderLine('Location') !== ($portalOnly ? '/portal/student/' : '/admin/')
    ) {
        throw new RuntimeException('The post-login landing did not match the current workspace audience.');
    }
    if ($app->router->match($request('/portal/session-probe/', cookie: $first))->getStatusCode() !== 200) {
        throw new RuntimeException('Workspace exclusion blocked the signed-in owner portal.');
    }
    if ($portalOnly) {
        $accessRepository->assign(\Domain\Access\Enum\GrantKind::RolePermission, $roleId, $dashboardId, false);
    }
    $accessRepository->assign(\Domain\Access\Enum\GrantKind::UserRole, $sis->access->actor, $roleId, false);
}

// Institutional connection settings use real Gate, protected storage, request binding and CSRF.
$ssoPermission = new \Domain\Shared\ValueObject\EntityId(
    $sis->sql->one('sis_access_permissions', ['name' => 'admin:sso:configure'])['id']
);
$staffRole = $accessRepository->roleNamed('staff')->id;
$accessRepository->assign(\Domain\Access\Enum\GrantKind::UserRole, $sis->access->actor, $staffRole, true);
$ssoPath = '/sis/ui/sso/settings/';
if ($app->router->match($request($ssoPath, cookie: $first))->getStatusCode() !== 403) {
    throw new RuntimeException('Workspace entry alone granted sign-in configuration.');
}
$accessRepository->assign(\Domain\Access\Enum\GrantKind::UserPermission, $sis->access->actor, $ssoPermission, true);
$settingsView = $app->router->match($request($ssoPath, cookie: $first));
if (
    $settingsView->getStatusCode() !== 200 || $settingsView->hasHeader('phpdebugbar-id')
    || !str_contains($settingsView->getHeaderLine('Cache-Control'), 'private, no-store')
) {
    throw new RuntimeException('Private sign-in configuration did not resolve through actual providers.');
}
$ssoCommand = ['version' => 0, 'reason' => 'Fictional institutional setup.', 'settings' => [
    'enabled' => true, 'students_enabled' => false, 'remove_credentials' => false,
    'client_id' => 'fictional-client.apps.googleusercontent.com',
    'client_secret' => 'Fictional-secret-for-route-only',
    'authority' => 'fictional.example', 'email_domains' => ['fictional.example'],
]];
$reviewPath = '/sis/ui/sso/google/review/';
if ($app->router->match($request($reviewPath, 'POST', $first, $ssoCommand, csrf: false))->getStatusCode() !== 403) {
    throw new RuntimeException('Sign-in setup review lost CSRF protection.');
}
$ssoReviewResponse = $app->router->match($request($reviewPath, 'POST', $first, $ssoCommand));
$ssoReview = json_decode((string) $ssoReviewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $ssoReviewResponse->getStatusCode() !== 200 || !isset($ssoReview['operation_id'], $ssoReview['review_token'])
    || str_contains((string) $ssoReviewResponse->getBody(), $ssoCommand['settings']['client_secret'])
) {
    throw new RuntimeException('Sign-in review failed or exposed a client secret.');
}
$ssoCommand += array_intersect_key($ssoReview, array_flip(['operation_id', 'review_token']));
$confirmPath = '/sis/ui/sso/google/confirm/';
if ($app->router->match($request($confirmPath, 'POST', $first, $ssoCommand, csrf: false))->getStatusCode() !== 403) {
    throw new RuntimeException('Sign-in confirmation lost CSRF protection.');
}
$ssoResult = $app->router->match($request($confirmPath, 'POST', $first, $ssoCommand));
$ssoRetry = $app->router->match($request($confirmPath, 'POST', $first, $ssoCommand));
if (
    $ssoResult->getStatusCode() !== 200 || (string) $ssoResult->getBody() !== (string) $ssoRetry->getBody()
    || str_contains((string) $ssoResult->getBody(), $ssoCommand['settings']['client_secret'])
) {
    throw new RuntimeException('Sign-in configuration did not preserve its private accepted retry.');
}
$accessRepository->assign(\Domain\Access\Enum\GrantKind::UserPermission, $sis->access->actor, $ssoPermission, false);
if ($app->router->match($request($ssoPath, cookie: $first))->getStatusCode() !== 403) {
    throw new RuntimeException('Revoked sign-in configuration authority remained usable.');
}
// The institution name uses the same real Gate, its own configuration permission and CSRF.
$institutionPermission = new \Domain\Shared\ValueObject\EntityId(
    $sis->sql->one('sis_access_permissions', ['name' => 'admin:institution:configure'])['id']
);
$institutionPath = '/sis/ui/institution/profile/';
if ($app->router->match($request($institutionPath, cookie: $first))->getStatusCode() !== 403) {
    throw new RuntimeException('Workspace entry alone granted the institution name.');
}
$accessRepository->assign(
    \Domain\Access\Enum\GrantKind::UserPermission,
    $sis->access->actor,
    $institutionPermission,
    true,
);
$institutionView = $app->router->match($request($institutionPath, cookie: $first));
if (
    $institutionView->getStatusCode() !== 200 || $institutionView->hasHeader('phpdebugbar-id')
    || !str_contains($institutionView->getHeaderLine('Cache-Control'), 'private, no-store')
    || json_decode((string) $institutionView->getBody(), true)['version'] !== 0
) {
    throw new RuntimeException('The private institution name did not resolve through actual providers.');
}
$institutionCommand = ['version' => 0, 'name' => 'Fictional Route College'];
$unprotected = $app->router->match($request($institutionPath, 'POST', $first, $institutionCommand, csrf: false));
if ($unprotected->getStatusCode() !== 403) {
    throw new RuntimeException('Saving the institution name lost CSRF protection.');
}
$unsafe = $app->router->match($request($institutionPath, 'POST', $first, ['version' => 0,
    'name' => "Fictional\u{2028}Route"]));
if ($unsafe->getStatusCode() < 400 || $unsafe->getStatusCode() >= 500) {
    throw new RuntimeException('An unsafe institution name was not refused as invalid input.');
}
$institutionSaved = $app->router->match($request($institutionPath, 'POST', $first, $institutionCommand));
$savedProfile = json_decode((string) $institutionSaved->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $institutionSaved->getStatusCode() !== 200 || $savedProfile['name'] !== 'Fictional Route College'
    || $savedProfile['version'] !== 1
    || !str_contains($institutionSaved->getHeaderLine('Cache-Control'), 'private, no-store')
    || $app->make(\Domain\Shared\Service\InstitutionIdentity::class)->name() !== 'Fictional Route College'
) {
    throw new RuntimeException('The institution name was not saved through the actual providers.');
}
if ($app->router->match($request($institutionPath, 'POST', $first, $institutionCommand))->getStatusCode() !== 409) {
    throw new RuntimeException('A stale institution name save was not refused.');
}
$accessRepository->assign(
    \Domain\Access\Enum\GrantKind::UserPermission,
    $sis->access->actor,
    $institutionPermission,
    false,
);
if ($app->router->match($request($institutionPath, cookie: $first))->getStatusCode() !== 403) {
    throw new RuntimeException('Revoked institution name authority remained usable.');
}
// The system administrator role carries the duty; removing that role removes it again.
$adminRole = $accessRepository->roleNamed('admin')->id;
$accessRepository->assign(\Domain\Access\Enum\GrantKind::UserRole, $sis->access->actor, $adminRole, true);
$adminSaved = $app->router->match($request($institutionPath, 'POST', $first, ['version' => 1,
    'name' => 'Fictional Administrator College']));
if ($adminSaved->getStatusCode() !== 200) {
    throw new RuntimeException('The system administrator role could not save the institution name.');
}
$accessRepository->assign(\Domain\Access\Enum\GrantKind::UserRole, $sis->access->actor, $adminRole, false);
if ($app->router->match($request($institutionPath, cookie: $first))->getStatusCode() !== 403) {
    throw new RuntimeException('Removing the administrator role left institution name authority.');
}
$accessRepository->assign(\Domain\Access\Enum\GrantKind::UserRole, $sis->access->actor, $staffRole, false);

// A real protected User/person supplies the identity-link workflow; the signed-in actor stays the same.
$target = \Domain\User\User::createUser(
    new \Domain\User\ValueObject\UserId(),
    new \Domain\User\ValueObject\Username('sso_directory_target'),
    new \Domain\User\ValueObject\UserToken(),
    new \Qubus\ValueObjects\Person\Name(
        new \Qubus\ValueObjects\StringLiteral\StringLiteral('Fictional'),
        new \Qubus\ValueObjects\StringLiteral\StringLiteral(''),
        new \Qubus\ValueObjects\StringLiteral\StringLiteral('Directory target')
    ),
    new \Qubus\ValueObjects\Web\EmailAddress('directory-target@fictional.example'),
    new \Domain\User\ValueObject\UserRole('user'),
    new \Qubus\ValueObjects\StringLiteral\StringLiteral(
        password_hash('Fictional target password', PASSWORD_BCRYPT, ['cost' => 4])
    ),
    $sis->clock->now()
);
$app->make(\Domain\User\Repository\UserAggregateRepository::class)->saveProfile($target, new \Domain\Shared\EventSourcing\EventContext(\Domain\Shared\ValueObject\EntityId::generate(), new \DateTimeImmutable(), \Domain\Shared\ValueObject\EntityId::generate(), reason: 'Fictional test setup.'));
$targetUser = new \Domain\Shared\ValueObject\EntityId((string) $target->userId());
$targetPerson = $sis->sql->one('sis_persons', ['owner_user_id' => $targetUser->value]);
$accessRepository->assign(\Domain\Access\Enum\GrantKind::UserRole, $targetUser, $staffRole, true);
$accessRepository->assign(\Domain\Access\Enum\GrantKind::UserRole, $sis->access->actor, $staffRole, true);
$bindingDuties = [];
foreach (['sis:person:manage', 'admin:edit:user'] as $duty) {
    $dutyId = new \Domain\Shared\ValueObject\EntityId(
        $sis->sql->one('sis_access_permissions', ['name' => $duty])['id']
    );
    $bindingDuties[] = $dutyId;
    $accessRepository->assign(\Domain\Access\Enum\GrantKind::UserPermission, $sis->access->actor, $dutyId, true);
}
$bindingPath = '/sis/ui/people/' . $targetPerson['id'] . '/institutional-identities/';
if ($app->router->match($request($bindingPath, cookie: $first))->getStatusCode() !== 403) {
    throw new RuntimeException('Ordinary account management implicitly granted identity linking.');
}
$linkDuty = new \Domain\Shared\ValueObject\EntityId(
    $sis->sql->one('sis_access_permissions', ['name' => 'admin:sso:link'])['id']
);
$accessRepository->assign(\Domain\Access\Enum\GrantKind::UserPermission, $sis->access->actor, $linkDuty, true);
$bindingContextResponse = $app->router->match($request($bindingPath, cookie: $first));
$bindingContext = json_decode((string) $bindingContextResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $bindingContextResponse->getStatusCode() !== 200 || ($bindingContext['person_id'] ?? null) !== $targetPerson['id']
    || $bindingContextResponse->hasHeader('phpdebugbar-id')
    || !str_contains($bindingContextResponse->getHeaderLine('Cache-Control'), 'private, no-store')
) {
    throw new RuntimeException('The real identity link context lost its protected owner or private boundary.');
}
$linkBody = ['version' => 0, 'reason' => 'Fictional verified directory reference.', 'identity' => [
    'provider' => 'google', 'action' => 'linked', 'subject' => 'fictional-protected-route-subject',
    'provider_email' => 'directory-target@fictional.example', 'evidence_reference' => 'FICTIONAL-IT-CASE-1',
    'verified_identity' => true,
]];
if (
    $app->router->match($request(
        $bindingPath . 'review/',
        'POST',
        $first,
        $linkBody,
        csrf: false
    ))->getStatusCode() !== 403
) {
    throw new RuntimeException('Identity review lost CSRF protection.');
}
$linkReviewResponse = $app->router->match($request($bindingPath . 'review/', 'POST', $first, $linkBody));
$linkReview = json_decode((string) $linkReviewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($linkReviewResponse->getStatusCode() !== 200 || !isset($linkReview['review_token'], $linkReview['operation_id'])) {
    throw new RuntimeException('Identity-link review did not resolve through the real providers.');
}
$linkBody += array_intersect_key($linkReview, array_flip(['operation_id', 'review_token']));
if (
    $app->router->match($request(
        $bindingPath . 'confirm/',
        'POST',
        $first,
        $linkBody,
        csrf: false
    ))->getStatusCode() !== 403
) {
    throw new RuntimeException('Identity confirmation lost CSRF protection.');
}
$linkResult = $app->router->match($request($bindingPath . 'confirm/', 'POST', $first, $linkBody));
$linkEvents = $sis->sql->rows('sis_history_events');
$linkRetry = $app->router->match($request($bindingPath . 'confirm/', 'POST', $first, $linkBody));
if (
    $linkResult->getStatusCode() !== 200 || (string) $linkResult->getBody() !== (string) $linkRetry->getBody()
    || $linkEvents !== $sis->sql->rows('sis_history_events')
) {
    throw new RuntimeException('The actual identity link retry changed its accepted protected facts.');
}
require __DIR__ . '/InstitutionalSessionBootChecks.php';
require __DIR__ . '/InstitutionalOwnershipBootChecks.php';
$accessRepository->assign(\Domain\Access\Enum\GrantKind::UserPermission, $sis->access->actor, $linkDuty, false);
if ($app->router->match($request($bindingPath, cookie: $first))->getStatusCode() !== 403) {
    throw new RuntimeException('A revoked identity-link duty retained private access.');
}
foreach ($bindingDuties as $dutyId) {
    $accessRepository->assign(\Domain\Access\Enum\GrantKind::UserPermission, $sis->access->actor, $dutyId, false);
}
$accessRepository->assign(\Domain\Access\Enum\GrantKind::UserRole, $sis->access->actor, $staffRole, false);

foreach ([null, 'fictional-invalid-cookie'] as $cookie) {
    $expiredWorkspace = $app->router->match($request('/sis/session-probe/', 'POST', $cookie, csrf: false));
    if (
        $expiredWorkspace->getStatusCode() !== 401
        || !str_contains($expiredWorkspace->getHeaderLine('Cache-Control'), 'no-store')
    ) {
        throw new RuntimeException('The real workspace pipeline mistook an expired sign-in for CSRF or access denial.');
    }
}
if (
    $app->router->match($request('/sis/session-probe/', 'POST', $first, csrf: false))->getStatusCode() !== 403
    || $app->router->match($request('/sis/session-probe/', 'POST', $first))->getStatusCode() !== 200
) {
    throw new RuntimeException('Workspace authentication weakened CSRF for signed-in users.');
}

// Exercise direct launch through real providers, Gate, CSRF and route middleware.
$app->configContainer->setConfigKey("moodle", [
    "enabled" => true,
    "launch_enabled" => true,
    "launch_secret" => str_repeat("c", 64),
    "url" => "https://learning.example.invalid",
]);
$person = new \Domain\Person\Person(
    \Domain\Shared\ValueObject\EntityId::generate(),
    $sis->access->actor,
    "Alex",
    "Example",
    new \Domain\Person\ValueObject\InstitutionalId("FICTIONAL-SSO"),
);
$sis->admissions->addPerson($person);
$binding = new \Domain\Lms\ValueObject\MoodleBinding(
    \Domain\Shared\ValueObject\EntityId::generate(),
    hash("sha256", "https://learning.example.invalid"),
    hash("sha256", str_repeat("a", 32)),
    $sis->access->actor,
    "2026-11-12T12:00:00Z",
);
$app->make(\Domain\Lms\Repository\MoodleBindingRepository::class)->add(
    $binding,
    "fictional-encrypted-review",
);
$app->make(\Domain\Lms\Repository\MoodlePersonLinkRepository::class)->add(
    new \Domain\Lms\ValueObject\MoodlePersonLink(
        \Domain\Shared\ValueObject\EntityId::generate(),
        $binding->id,
        $person->id,
        new \Domain\Lms\ValueObject\MoodleExternalId("123"),
        $sis->access->actor,
        "2026-11-12T12:00:00Z",
    ),
    "fictional-encrypted-review",
);
if (
    $app->router->match($request("/portal/moodle/"))->getStatusCode() !== 302 ||
    $app->router->match($request("/portal/moodle/", cookie: $first))->getStatusCode() !== 200
) {
    throw new RuntimeException("The Moodle page did not enforce the signed-in owner.");
}
if (
    $app->router->match($request("/portal/moodle/launch/", "POST", $first, csrf: false))->getStatusCode() !==
        403 ||
    $sis->sql->rows("sis_moodle_launches") !== []
) {
    throw new RuntimeException("The Moodle browser launch lost CSRF protection.");
}
$handoff = $app->router->match(
    $request("/portal/moodle/launch/", "POST", $first, ["moodle_user_id" => "456"]),
);
if (
    $handoff->getStatusCode() !== 200 ||
    !str_contains($handoff->getHeaderLine("Cache-Control"), "no-store") ||
    !str_contains(
        $handoff->getHeaderLine("Content-Security-Policy"),
        "form-action https://learning.example.invalid",
    ) ||
    !preg_match('/name="ticket" value="([a-f0-9]{64})"/', (string) $handoff->getBody(), $match)
) {
    throw new RuntimeException("The private Moodle POST handoff failed.");
}
if ($sis->sql->rows("sis_moodle_launches")[0]["moodle_user_id"] !== "123") {
    throw new RuntimeException("Browser input changed the launch identity.");
}
$channelRequest = static function (array $data) use ($sis): \Qubus\Http\ServerRequest {
    $body = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    $time = (string) $sis->clock->now()->getTimestamp();
    $nonce = str_repeat("d", 64);
    $stream = new \Laminas\Diactoros\Stream("php://temp", "w+");
    $stream->write($body);
    $stream->rewind();
    return new \Qubus\Http\ServerRequest([], [], "/sis/moodle/session-channel/", "POST", $stream, [
        "Content-Type" => "application/json",
        "X-Etsis-Time" => $time,
        "X-Etsis-Nonce" => $nonce,
        "X-Etsis-Signature" => hash_hmac(
            "sha256",
            "etsis-moodle/v1\nrequest\n$time\n$nonce\n$body",
            hex2bin(str_repeat("c", 64)),
        ),
    ]);
};
$exchange = $app->router->match(
    $channelRequest([
        "op" => "exchange",
        "ticket" => $match[1],
        "instance_hash" => $binding->instanceFingerprint,
    ]),
);
$grant = json_decode((string) $exchange->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $exchange->getStatusCode() !== 200 ||
    ($grant["active"] ?? false) !== true ||
    $grant["moodle_user_id"] !== "123" ||
    $exchange->getHeaderLine("X-Etsis-Signature") === "" ||
    !str_contains($exchange->getHeaderLine("Cache-Control"), "no-store") ||
    str_contains((string) $exchange->getBody(), "phpdebugbar")
) {
    throw new RuntimeException("The machine channel did not authenticate independently of browser CSRF.");
}
$grantCheck = [
    "op" => "check",
    "grant_id" => $grant["grant_id"],
    "moodle_user_id" => "123",
    "instance_hash" => $binding->instanceFingerprint,
];

$failed = $app->router->match(
    $request("/auth/", "POST", $first, [
        "email" => "fictional@example.invalid",
        "password" => "wrong fictional password",
    ]),
);
if (
    $failed->getStatusCode() !== 302 ||
    $app->router->match($request("/portal/session-probe/", cookie: $first))->getStatusCode() !== 200
) {
    throw new RuntimeException("Failed authentication ended a valid sign-in.");
}

if ($failed->getStatusCode() !== 302 || $failed->getHeaderLine("Location") !== "/login/?notice=credentials") {
    throw new RuntimeException("Wrong credentials did not produce the fixed sign-in notice.");
}
$failurePage = $app->router->match($request("/login/")->withQueryParams(["notice" => "credentials"]));
if (
    $failurePage->getStatusCode() !== 200 ||
    !str_contains((string) $failurePage->getBody(), "Check your email address and password") ||
    !str_contains((string) $failurePage->getBody(), 'role="alert"') ||
    str_contains((string) $failurePage->getBody(), "wrong fictional password")
) {
    throw new RuntimeException("Sign-in rejection did not render accessible, private feedback.");
}
$unknown = $app->router->match(
    $request(
        "/auth/",
        "POST",
        body: [
            "email" => "absent@example.invalid",
            "password" => "wrong fictional password",
            "continue" => "apply",
        ],
    ),
);
if (
    $unknown->getStatusCode() !== 302 ||
    $unknown->getHeaderLine("Location") !== "/login/?notice=credentials&continue=apply"
) {
    throw new RuntimeException(
        "Unknown identities must receive the same notice and retain only the allowed continuation.",
    );
}

$missing = $app->router->match($request("/logout/", "POST", $first, csrf: false));
if (
    $missing->getStatusCode() !== 403 ||
    (int) $sis->sql->one("sis_login_sessions", ["id" => $firstRef])["revoked"] !== 0
) {
    throw new RuntimeException("Logout did not retain CSRF protection.");
}
$logout = $app->router->match($request("/logout/", "POST", $first));
if (
    $logout->getStatusCode() !== 302 ||
    (int) $sis->sql->one("sis_login_sessions", ["id" => $firstRef])["revoked"] !== 1
) {
    throw new RuntimeException("Logout did not revoke its server-side reference.");
}

$ended = $app->router->match($channelRequest($grantCheck));
if (json_decode((string) $ended->getBody(), true, flags: JSON_THROW_ON_ERROR) !== ["active" => false]) {
    throw new RuntimeException("Logging out did not end the linked Moodle grant.");
}

if ($app->router->match($request("/portal/session-probe/", cookie: $first))->getStatusCode() !== 403) {
    throw new RuntimeException("A replayed logout cookie was accepted.");
}
$relogin = $app->router->match($request("/auth/", "POST", $first, $credentials));
$second = $cookieFrom($relogin);
if (
    !$second ||
    $second === $first ||
    $app->router->match($request("/portal/session-probe/", cookie: $second))->getStatusCode() !== 200
) {
    throw new RuntimeException("Password re-sign-in did not produce a new usable envelope.");
}
$reauth = $app->router->match($request("/auth/", "POST", $second, $credentials));
$third = $cookieFrom($reauth);
if (
    !$third ||
    $third === $second ||
    $app->router->match($request("/portal/session-probe/", cookie: $second))->getStatusCode() !== 403 ||
    $app->router->match($request("/portal/session-probe/", cookie: $third))->getStatusCode() !== 200
) {
    throw new RuntimeException("Explicit re-authentication did not end the earlier reference.");
}
$other = $sis->user();
$sis->sql->update(
    "users",
    [
        "token" => "fictional-second-user-token",
        "password" => password_hash($password, PASSWORD_BCRYPT, ["cost" => 4]),
        "email" => "other@example.invalid",
    ],
    ["user_id" => $other->value],
);
$switch = $app->router->match(
    $request("/auth/", "POST", $third, ["email" => "other@example.invalid", "password" => $password]),
);
$switched = $cookieFrom($switch);
if (
    !$switched ||
    $app->router->match($request("/portal/session-probe/", cookie: $third))->getStatusCode() !== 403
) {
    throw new RuntimeException("Account switching left the prior browser reference active.");
}
$switchedProbe = $app->router->match($request("/portal/session-probe/", cookie: $switched));
if ($switchedProbe->getStatusCode() !== 200) {
    throw new RuntimeException("The switched account could not establish its own reference.");
}
$switchedId = json_decode((string) $switchedProbe->getBody(), true, flags: JSON_THROW_ON_ERROR)["reference"];
if ($sis->sql->one("sis_login_sessions", ["id" => $switchedId])["user_id"] !== $other->value) {
    throw new RuntimeException("A sign-in reference crossed account ownership.");
}
$before = count($sis->sql->rows("sis_login_sessions"));
$anonymous = $app->router->match($request("/logout/", "POST"));
if ($anonymous->getStatusCode() !== 302 || count($sis->sql->rows("sis_login_sessions")) !== $before) {
    throw new RuntimeException("Anonymous logout changed sign-in records.");
}
