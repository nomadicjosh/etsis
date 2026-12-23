<?php

declare(strict_types=1);

// Included by the isolated real-application login fixture, after its original SSO session checks.
$recoveryPath = $bindingPath . 'recovery/';
if ($app->router->match($request($recoveryPath, cookie: $first))->getStatusCode() !== 403) {
    throw new RuntimeException('Delegated linking authority incorrectly allowed ownership recovery.');
}
$superRole = $accessRepository->roleNamed('super')->id;
$accessRepository->assign(\Domain\Access\Enum\GrantKind::UserRole, $sis->access->actor, $superRole, true);
$relink = ['version' => 2, 'reason' => 'Fictional independent link review before recovery.',
    'identity' => $linkBody['identity']];
$relinkReview = $app->router->match($request($bindingPath . 'review/', 'POST', $first, $relink));
$relinkProof = json_decode((string) $relinkReview->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($relinkReview->getStatusCode() !== 200 || !isset($relinkProof['operation_id'], $relinkProof['review_token'])) {
    throw new RuntimeException('The fictional recovery source could not independently relink.');
}
$relink += array_intersect_key($relinkProof, array_flip(['operation_id', 'review_token']));
if ($app->router->match($request($bindingPath . 'confirm/', 'POST', $first, $relink))->getStatusCode() !== 200) {
    throw new RuntimeException('The fictional recovery source relink was not accepted.');
}
$beforeCorrectionCookie = $issueInstitutional();
if (
    $app->router->match($request('/portal/session-probe/', cookie: $beforeCorrectionCookie->value))
    ->getStatusCode() !== 200
) {
    throw new RuntimeException('The fictional provider session was not active before correction.');
}
$recoveryTarget = \Domain\User\User::createUser(
    new \Domain\User\ValueObject\UserId(),
    new \Domain\User\ValueObject\Username('fictional_recovery'),
    new \Domain\User\ValueObject\UserToken(),
    new \Qubus\ValueObjects\Person\Name(
        new \Qubus\ValueObjects\StringLiteral\StringLiteral('Fictional'),
        new \Qubus\ValueObjects\StringLiteral\StringLiteral(''),
        new \Qubus\ValueObjects\StringLiteral\StringLiteral('Recovery target')
    ),
    new \Qubus\ValueObjects\Web\EmailAddress('recovery-target@fictional.example'),
    new \Domain\User\ValueObject\UserRole('user'),
    new \Qubus\ValueObjects\StringLiteral\StringLiteral(
        password_hash('Fictional recovery target password', PASSWORD_BCRYPT, ['cost' => 4])
    ),
    $sis->clock->now()
);
$app->make(\Domain\User\Repository\UserAggregateRepository::class)->saveProfile($recoveryTarget, new \Domain\Shared\EventSourcing\EventContext(\Domain\Shared\ValueObject\EntityId::generate(), new \DateTimeImmutable(), \Domain\Shared\ValueObject\EntityId::generate(), reason: 'Fictional test setup.'));
$intended = $sis->sql->one('sis_persons', ['owner_user_id' => (string) $recoveryTarget->userId()]);
$ownershipBody = ['reason' => 'Fictional wrong-person reservation correction.', 'identity' => [
    'provider' => 'google', 'issuer' => 'https://accounts.google.com',
    'subject' => 'fictional-protected-route-subject', 'target_person_id' => $intended['id'],
    'evidence_reference' => 'FICTIONAL-OWNERSHIP-CASE', 'verified_identity' => true, 'reviewed_impact' => true,
]];
$context = $app->router->match($request($recoveryPath, cookie: $first));
$contextData = json_decode((string) $context->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $context->getStatusCode() !== 200 || ($contextData['source']['person_id'] ?? null) !== $targetPerson['id']
    || $context->hasHeader('phpdebugbar-id')
    || !str_contains($context->getHeaderLine('Cache-Control'), 'private, no-store')
) {
    throw new RuntimeException('Ownership recovery lost its private selected-person context.');
}
foreach (['review/', 'confirm/'] as $action) {
    if (
        $app->router->match($request(
            $recoveryPath . $action,
            'POST',
            $first,
            $ownershipBody,
            csrf: false
        ))->getStatusCode() !== 403
    ) {
        throw new RuntimeException('Ownership recovery lost CSRF protection.');
    }
}
$reviewResponse = $app->router->match($request($recoveryPath . 'review/', 'POST', $first, $ownershipBody));
$ownershipReview = json_decode((string) $reviewResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $reviewResponse->getStatusCode() !== 200 || ($ownershipReview['will_unlink'] ?? null) !== true
    || ($ownershipReview['target']['person_id'] ?? null) !== $intended['id']
) {
    throw new RuntimeException('The actual ownership review did not resolve the two existing people.');
}
$ownershipBody += array_intersect_key($ownershipReview, array_flip(['operation_id', 'review_token']));
$before = $sis->sql->rows('sis_history_events');
$tables = ['users', 'sis_persons', 'sis_access_user_roles', 'sis_access_user_permissions'];
$preserved = array_map($sis->sql->rows(...), $tables);
$accepted = $app->router->match($request($recoveryPath . 'confirm/', 'POST', $first, $ownershipBody));
$after = $sis->sql->rows('sis_history_events');
$retry = $app->router->match($request($recoveryPath . 'confirm/', 'POST', $first, $ownershipBody));
if (
    $accepted->getStatusCode() !== 200 || (string) $accepted->getBody() !== (string) $retry->getBody()
    || count($after) !== count($before) + 2 || $after !== $sis->sql->rows('sis_history_events')
    || $preserved !== array_map($sis->sql->rows(...), $tables)
    || str_contains((string) $accepted->getBody(), 'fictional-protected-route-subject')
    || str_contains((string) $accepted->getBody(), 'FICTIONAL-OWNERSHIP-CASE')
) {
    throw new RuntimeException('Ownership acceptance/retry changed unrelated facts or exposed protected evidence.');
}
if (
    $app->router->match($request('/portal/session-probe/', cookie: $beforeCorrectionCookie->value))
    ->getStatusCode() !== 403 || $app->make(\Domain\User\Service\LoginSessionAuthority::class)
        ->activeReference($beforeCorrectionCookie->proof->sessionId, $targetUser)
) {
    throw new RuntimeException('Actual ownership correction did not close the old cookie/integration authority.');
}
$accessRepository->assign(\Domain\Access\Enum\GrantKind::UserRole, $sis->access->actor, $superRole, false);
if (
    $app->router->match($request($recoveryPath . 'confirm/', 'POST', $first, $ownershipBody))->getStatusCode() !== 403
    || $app->router->match($request($bindingPath, cookie: $first))->getStatusCode() !== 200
) {
    throw new RuntimeException('Recovery retained revoked super authority or removed ordinary delegated linking.');
}
