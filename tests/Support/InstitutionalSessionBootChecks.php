<?php

declare(strict_types=1);

// Included by the isolated real-application fixture; fixed fictional provider responses, never network IO.
$fakeProvider = new class ($sis->clock) implements \Domain\User\Service\InstitutionalIdentityProvider {
    public function __construct(private \Domain\Shared\Service\Clock $clock)
    {
    }
    public function authorization(
        \Domain\User\ValueObject\InstitutionalSsoConnection $connection,
        \Domain\User\ValueObject\InstitutionalLoginChallenge $challenge
    ): string {
        return (new \Infrastructure\Security\OpenIdInstitutionalProvider($this->clock))
            ->authorization($connection, $challenge);
    }
    public function exchange(
        \Domain\User\ValueObject\InstitutionalSsoConnection $connection,
        \Domain\User\ValueObject\InstitutionalLoginChallenge $challenge,
        string $state,
        string $code
    ): \Domain\User\ValueObject\InstitutionalIdentity {
        return new \Domain\User\ValueObject\InstitutionalIdentity(
            'google',
            'https://accounts.google.com',
            'fictional-protected-route-subject',
            'directory-target@fictional.example'
        );
    }
};
$fakeAttempts = new \Domain\User\Service\InstitutionalLoginAttempts(
    $app->make(\Domain\User\Repository\InstitutionalAttemptRepository::class),
    $app->make(\Domain\User\Service\InstitutionalAttemptData::class),
    $app->make(\Domain\User\Repository\InstitutionalSsoSettingsRepository::class),
    $app->make(\Domain\User\Service\InstitutionalSsoSettingsData::class),
    $fakeProvider,
    $app->make(\Domain\User\Service\InstitutionalBindingGuard::class),
    $accessRepository,
    $sis->transactions,
    $sis->clock,
    $app->make(\Domain\User\Service\EmailVerificationPolicy::class)
);
$app->delegate(\Domain\User\Service\InstitutionalLoginAttempts::class, static fn() => $fakeAttempts);
$institutional = $app->make(\Domain\User\Service\InstitutionalLoginService::class);
require __DIR__ . '/InstitutionalHttpBootChecks.php';
$issueInstitutional = static function () use (
    $fakeAttempts,
    $institutional,
): \Domain\User\ValueObject\InstitutionalLoginCookie {
    $authorization = $fakeAttempts->begin('google');
    parse_str(parse_url($authorization->authorizationUrl, PHP_URL_QUERY), $query);
    return $institutional->exchange(
        'google',
        $query['state'],
        'fictional-local-code',
        $authorization->browserSecret,
        null
    );
};
$eventsBeforeLogin = $sis->sql->rows('sis_history_events');
$federated = $issueInstitutional();
$federatedProbe = $app->router->match($request('/portal/session-probe/', cookie: $federated->value));
if (
    $federatedProbe->getStatusCode() !== 200 || $federatedProbe->hasHeader('phpdebugbar-id')
    || !str_contains($federatedProbe->getHeaderLine('Cache-Control'), 'private, no-store')
    || $eventsBeforeLogin !== $sis->sql->rows('sis_history_events')
    || $app->make(\Domain\User\Repository\LoginSessionRepository::class)
        ->byId($federated->proof->sessionId)?->user->value !== $targetUser->value
) {
    throw new RuntimeException('Institutional cookie/session did not enter the actual private owner boundary.');
}
if (
    $app->router->match($request('/logout/', 'POST', $federated->value, csrf: false))->getStatusCode() !== 403
    || $app->router->match($request('/logout/', 'POST', $federated->value))->getStatusCode() !== 302
    || $app->router->match($request('/portal/session-probe/', cookie: $federated->value))->getStatusCode() !== 403
) {
    throw new RuntimeException('Institutional logout lost CSRF or allowed its original cookie to return.');
}
$federated = $issueInstitutional();
$removeLink = ['version' => 1, 'reason' => 'Fictional removal during active sign-in.', 'identity' => [
    'provider' => 'google', 'action' => 'unlinked', 'subject' => null, 'provider_email' => null,
    'evidence_reference' => 'FICTIONAL-SESSION-REVOCATION', 'verified_identity' => true,
]];
$removeReview = $app->router->match($request($bindingPath . 'review/', 'POST', $first, $removeLink));
$proof = json_decode((string) $removeReview->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($removeReview->getStatusCode() !== 200 || !isset($proof['operation_id'], $proof['review_token'])) {
    throw new RuntimeException('Actual link-removal review failed.');
}
$removeLink += array_intersect_key($proof, array_flip(['operation_id', 'review_token']));
if (
    $app->router->match($request($bindingPath . 'confirm/', 'POST', $first, $removeLink))->getStatusCode() !== 200
    || $app->router->match($request('/portal/session-probe/', cookie: $federated->value))->getStatusCode() !== 403
    || $app->make(\Domain\User\Service\LoginSessionAuthority::class)
        ->activeReference($federated->proof->sessionId, $targetUser)
) {
    throw new RuntimeException('Unlinking failed to close the actual institutional cookie and integration reference.');
}
