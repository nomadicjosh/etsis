<?php

declare(strict_types=1);

namespace Domain\User\Service;

use Domain\Access\Repository\AccessRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\LoginSession;
use Domain\User\Repository\{LoginSessionRepository, LoginAccountStateReader};
use Domain\User\ValueObject\{InstitutionalBoundAccount, InstitutionalLoginCookie,
InstitutionalSessionContext, VerifiedLoginCookie};

/** Internal login only: no account/role creation. HTTP must register an existing browser sign-in first. */
final readonly class InstitutionalLoginService
{
    public function __construct(
        private InstitutionalLoginAttempts $attempts,
        private InstitutionalCookieIssuer $cookies,
        private LoginSessionRepository $sessions,
        private LoginAccountStateReader $accounts,
        private AccessRepository $permissions,
        private AuditTrail $audit,
        private MaintenanceMode $maintenance,
        private Clock $clock,
    ) {
    }

    public function exchange(
        string $provider,
        #[\SensitiveParameter] string $state,
        #[\SensitiveParameter] string $code,
        #[\SensitiveParameter] string $browser,
        ?VerifiedLoginCookie $previous,
    ): InstitutionalLoginCookie {
        return $this->attempts->exchange(
            $provider,
            $state,
            $code,
            $browser,
            function (InstitutionalBoundAccount $bound) use ($previous): InstitutionalLoginCookie {
                $this->admit($bound);
                $id = EntityId::generate();
                $cookie = $this->cookies->issue($bound, $id);
                $proof = $cookie->proof;
                $credentials = $this->accounts->current($bound->account->user);
                if (
                    $credentials === null || $proof->sessionId?->value !== $id->value
                    || $proof->method !== $bound->provider || $proof->expiresAt <= $this->clock->now()->getTimestamp()
                    || !hash_equals($proof->cookieHash, hash('sha256', $cookie->value))
                    || !hash_equals($credentials->tokenHash, $proof->tokenHash)
                ) {
                    throw new InstitutionalSignInException();
                }
                $old = $this->previous($previous);
                $session = new LoginSession(
                    $id,
                    $bound->account->user,
                    $proof->cookieHash,
                    $credentials->revision,
                    $proof->expiresAt,
                    $this->clock->now()->getTimestamp(),
                    method: $bound->provider,
                    institutional: InstitutionalSessionContext::of($bound)
                );
                $this->sessions->add($session);
                if ($old !== null) {
                    $this->sessions->revoke($old->id, $this->clock->now()->getTimestamp());
                }
                $expectedOld = $old === null ? null : $this->sessions->byId($old->id);
                if ($old !== null && $expectedOld?->revokedAt === null) {
                    throw new InstitutionalSignInException();
                }
                $this->audit->record($bound->account->user, 'auth.institutional_signed_in', $session->id);
                $this->admit($bound);
                if (
                    $this->sessions->byId($id) != $session || $proof->expiresAt <= $this->clock->now()->getTimestamp()
                    || ($old !== null && $this->sessions->byId($old->id) != $expectedOld)
                ) {
                    throw new InstitutionalSignInException();
                }
                return $cookie;
            }
        );
    }

    private function previous(?VerifiedLoginCookie $proof): ?LoginSession
    {
        if ($proof === null) {
            return null;
        }
        if ($proof->expiresAt <= $this->clock->now()->getTimestamp()) {
            throw new InstitutionalSignInException();
        }
        $old = $this->sessions->forCookie($proof->cookieHash);
        // The HTTP adapter must call LoginSessionAuthority::current() on its current valid browser first.
        if ($old === null || !$old->matches($proof) || !$old->activeAt($this->clock->now()->getTimestamp())) {
            throw new InstitutionalSignInException();
        }
        $credentials = $this->accounts->current($old->user);
        if (
            $credentials === null || !hash_equals($credentials->tokenHash, $proof->tokenHash)
            || !hash_equals($credentials->revision, $old->accountRevision)
        ) {
            throw new InstitutionalSignInException();
        }
        return $old;
    }

    private function admit(InstitutionalBoundAccount $bound): void
    {
        if ($this->maintenance->status()->paused() && !$this->permissions->isSuper($bound->account->user->value)) {
            throw new InstitutionalSignInException();
        }
    }

    public function __debugInfo(): array
    {
        return ['institutional_login_service' => '[protected]'];
    }
}
