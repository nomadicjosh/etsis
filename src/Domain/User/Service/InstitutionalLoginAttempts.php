<?php

declare(strict_types=1);

namespace Domain\User\Service;

use Closure;
use Domain\Access\Repository\AccessRepository;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Repository\{InstitutionalAttemptRepository, InstitutionalSsoSettingsRepository};
use Domain\User\ValueObject\{InstitutionalAuthorizationRequest, InstitutionalLoginChallenge};

use function Codefy\Framework\Helpers\trans;

/** Protocol coordinator; the HTTP adapter owns CSRF, browser cookies and response privacy. */
final readonly class InstitutionalLoginAttempts
{
    public function __construct(
        private InstitutionalAttemptRepository $attempts,
        private InstitutionalAttemptData $data,
        private InstitutionalSsoSettingsRepository $settings,
        private InstitutionalSsoSettingsData $configuration,
        private InstitutionalIdentityProvider $provider,
        private InstitutionalBindingGuard $bindings,
        private AccessRepository $permissions,
        private UnitOfWork $transactions,
        private Clock $clock,
        private EmailVerificationPolicy $origin,
    ) {
    }

    /**
     * Never accept a user-supplied return destination. The adapter uses the ordinary post-login landing. A caller
     * may supply the browser secret it generated; only its hash is stored.
     */
    public function begin(
        string $provider,
        #[\SensitiveParameter] ?string $priorBrowser = null,
        #[\SensitiveParameter] ?string $browser = null,
    ): InstitutionalAuthorizationRequest {
        try {
            $this->supported($provider);
            if ($browser !== null && !InstitutionalAttemptData::secret($browser)) {
                throw new InstitutionalSignInException();
            }
            return $this->attempts->independently(function () use (
                $provider,
                $priorBrowser,
                $browser,
            ): InstitutionalAuthorizationRequest {
                $this->permissions->lock();
                $this->collect(true, 20);
                if (InstitutionalAttemptData::secret($priorBrowser)) {
                    $this->removeBrowser($priorBrowser);
                }
                if ($this->attempts->countBounded() >= 10000) {
                    throw new InstitutionalSignInException();
                }
                [$row, $connection] = $this->current($provider);
                $revision = $this->configuration->revision($row);
                $challenge = InstitutionalLoginChallenge::issue(
                    $connection,
                    $this->callback($provider),
                    $this->clock->now()->getTimestamp()
                );
                $browser ??= bin2hex(random_bytes(32));
                $pending = [
                    'id' => EntityId::generate()->value, 'settings_id' => $row['id'], 'provider' => $provider,
                    'state_hash' => hash('sha256', $challenge->state), 'browser_hash' => hash('sha256', $browser),
                    'issued_at' => InstitutionalAttemptData::time($challenge->issuedAt),
                    'expires_at' => InstitutionalAttemptData::time($challenge->issuedAt + 600),
                    'consumed' => 0,
                ];
                $pending['protected_data'] = $this->data->seal($pending, $challenge, $revision);
                // authorization() is local URL construction, never a provider network request.
                $url = $this->provider->authorization($connection, $challenge);
                $this->attempts->add($pending);
                $this->current($provider, $revision, $challenge);
                return new InstitutionalAuthorizationRequest(
                    $provider,
                    $url,
                    $browser,
                    $challenge->issuedAt + 600,
                    $pending['state_hash']
                );
            });
        } catch (\Throwable) {
            throw new InstitutionalSignInException();
        }
    }

    /**
     * @template T
     * @param Closure(\Domain\User\ValueObject\InstitutionalBoundAccount):T $acceptance Local atomic writes only.
     * @return T
     */
    public function exchange(
        string $provider,
        #[\SensitiveParameter] string $state,
        #[\SensitiveParameter] string $code,
        #[\SensitiveParameter] string $browser,
        Closure $acceptance,
    ): mixed {
        try {
            $this->supported($provider);
            if (!InstitutionalAttemptData::secret($state) || !InstitutionalAttemptData::secret($browser)) {
                throw new InstitutionalSignInException();
            }
            $saved = $this->attempts->independently(function () use ($provider, $state, $browser): ?array {
                $this->permissions->lock();
                $row = $this->attempts->forState(hash('sha256', $state));
                if (
                    $row === null || $row['provider'] !== $provider || $row['consumed'] !== 0
                    || !hash_equals($row['browser_hash'], hash('sha256', $browser))
                ) {
                    return null;
                }
                try {
                    $saved = $this->data->open($row);
                } catch (\Throwable) {
                    $this->attempts->remove(new EntityId($row['id']));
                    return null;
                }
                $consumed = $row;
                $consumed['consumed'] = 1;
                $consumed['protected_data'] = $this->data->seal($consumed, null, $saved['revision']);
                $this->attempts->consume($consumed, $row['protected_data']);
                try {
                    [, $connection] = $this->current($provider, $saved['revision'], $saved['challenge']);
                    if (!hash_equals($saved['challenge']->state, $state)) {
                        return null;
                    }
                    return $saved + ['connection' => $connection, 'consumed' => $consumed];
                } catch (\Throwable) {
                    // Return normally so invalid/expired matching attempts stay consumed after commit.
                    return null;
                }
            });
            if ($saved === null) {
                throw new InstitutionalSignInException();
            }
            // Consumption committed and erased protocol secrets. Keep a cancellable in-flight checkpoint.
            $identity = $this->provider->exchange($saved['connection'], $saved['challenge'], $state, $code);
            if ($identity->provider !== $provider) {
                throw new InstitutionalSignInException();
            }
            return $this->transactions->run(function () use ($provider, $saved, $identity, $acceptance): mixed {
                $this->permissions->lock();
                $this->checkpoint($saved['consumed']);
                $this->current($provider, $saved['revision'], $saved['challenge']);
                $result = $this->bindings->withAccount($identity, $acceptance);
                $this->current($provider, $saved['revision'], $saved['challenge']);
                $this->checkpoint($saved['consumed']);
                if (!$this->attempts->remove(new EntityId($saved['consumed']['id']))) {
                    throw new InstitutionalSignInException();
                }
                return $result;
            });
        } catch (\Throwable) {
            throw new InstitutionalSignInException();
        }
    }

    /**
     * Read back the unconsumed attempt the browser secret owns, with the same provider, settings revision and
     * expiry checks the start used. Records nothing; the authorization address is rebuilt locally.
     */
    public function started(
        string $provider,
        #[\SensitiveParameter] string $browser,
    ): InstitutionalAuthorizationRequest {
        $this->supported($provider);
        $row = InstitutionalAttemptData::secret($browser)
            ? $this->attempts->forBrowser(hash('sha256', $browser))
            : null;
        if ($row === null || $row['provider'] !== $provider || (int) $row['consumed'] !== 0) {
            throw new RecordNotFoundException(trans('No started institutional sign-in matches this browser.'));
        }
        try {
            $saved = $this->data->open($row);
            $challenge = $saved['challenge'];
            if (!$challenge instanceof InstitutionalLoginChallenge) {
                throw new InstitutionalSignInException();
            }
            [, $connection] = $this->current($provider, $saved['revision'], $challenge);
            return new InstitutionalAuthorizationRequest(
                $provider,
                $this->provider->authorization($connection, $challenge),
                $browser,
                $challenge->issuedAt + 600,
                $row['state_hash']
            );
        } catch (\Throwable) {
            throw new InstitutionalSignInException();
        }
    }

    /** Possession of the attempt cookie authorizes only disposal. No existence or identity is returned. */
    public function cancel(#[\SensitiveParameter] ?string $browser): void
    {
        if (!InstitutionalAttemptData::secret($browser)) {
            return;
        }
        try {
            $this->attempts->independently(function () use ($browser): void {
                $this->permissions->lock();
                $this->removeBrowser($browser);
            });
        } catch (\Throwable) {
            throw new InstitutionalSignInException();
        }
    }

    /** Operator-only housekeeping; no browser/API entry point. Corrupt candidates remain for review. */
    public function prune(bool $apply = false, int $limit = 100): array
    {
        if ($limit < 1 || $limit > 500) {
            throw new \InvalidArgumentException('Use an institutional attempt cleanup limit of 1–500.');
        }
        return $this->attempts->independently(function () use ($apply, $limit): array {
            $this->permissions->lock();
            return $this->collect($apply, $limit);
        });
    }

    private function collect(bool $apply, int $limit): array
    {
        $now = $this->clock->now()->getTimestamp();
        $rows = $this->attempts->expired(InstitutionalAttemptData::time($now), $limit);
        $eligible = $removed = $invalid = 0;
        foreach ($rows as $row) {
            try {
                $saved = $this->data->open($row);
                if ($saved['issued_at'] + 600 > $now) {
                    throw new InstitutionalSignInException();
                }
            } catch (\Throwable) {
                $invalid++;
                continue;
            }
            $eligible++;
            if ($apply && $this->attempts->remove(new EntityId($row['id']))) {
                $removed++;
            }
        }
        return ['applied' => $apply, 'examined' => count($rows), 'eligible' => $eligible,
            'removed' => $removed, 'invalid' => $invalid, 'batch_full' => count($rows) === $limit];
    }

    private function removeBrowser(#[\SensitiveParameter] string $browser): void
    {
        $row = $this->attempts->forBrowser(hash('sha256', $browser));
        if ($row !== null) {
            $this->attempts->remove(new EntityId($row['id']));
        }
    }

    private function checkpoint(array $expected): void
    {
        $current = $this->attempts->forState($expected['state_hash']);
        if ($current === null || !hash_equals($this->data->revision($expected), $this->data->revision($current))) {
            throw new InstitutionalSignInException();
        }
    }

    private function current(
        string $provider,
        ?string $revision = null,
        ?InstitutionalLoginChallenge $challenge = null,
    ): array {
        $row = $this->settings->settings($provider, true);
        $config = $this->configuration->configuration($row);
        if (
            !$config['enabled'] || $config['connection'] === null
            || ($revision !== null && !hash_equals($revision, $this->configuration->revision($row)))
        ) {
            throw new InstitutionalSignInException();
        }
        $connection = $this->configuration->connection($provider, $config);
        if (
            $challenge !== null && (!$challenge->permits($connection, $this->clock->now()->getTimestamp())
            || $challenge->redirectUri !== $this->callback($provider))
        ) {
            throw new InstitutionalSignInException();
        }
        return [$row, $connection];
    }

    private function callback(string $provider): string
    {
        return $this->origin->origin() . '/auth/sso/' . $provider . '/callback/';
    }

    private function supported(string $provider): void
    {
        if (!in_array($provider, ['google', 'microsoft'], true)) {
            throw new InstitutionalSignInException();
        }
    }

    public function __debugInfo(): array
    {
        return ['institutional_login_attempts' => '[protected]'];
    }
}
