<?php

declare(strict_types=1);

namespace Tests\Support;

use Closure;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Service\{EmailVerificationPolicy, InstitutionalAttemptData, InstitutionalIdentityProvider,
InstitutionalLoginAttempts};
use Domain\User\ValueObject\{InstitutionalIdentity, InstitutionalLoginChallenge, InstitutionalSsoConnection};
use Infrastructure\Security\{OpenIdInstitutionalProvider, SqlInstitutionalAttemptRepository};

final class InstitutionalAttemptFixture
{
    public InstitutionalBindingFixture $bindings;
    public \Domain\Person\Person $person;
    public array $input;
    public array $setup;
    public int $exchanges = 0;
    public ?Closure $duringExchange = null;
    public bool $providerFailure = false;
    public string $origin = 'https://campus.example.invalid';

    public function __construct(public string $provider = 'google')
    {
        require_once __DIR__ . '/InstitutionalBindingFixture.php';
        $this->bindings = new InstitutionalBindingFixture();
        $this->person = $this->bindings->person();
        $this->setup = $this->bindings->configure($provider);
        $this->setup['enabled'] = true;
        $this->configure();
        $this->input = $this->bindings->input($this->person, $provider);
        $service = $this->bindings->service();
        $review = $service->review($this->person->id, 0, $this->input, 'Fictional verified sign-in mapping.');
        $service->confirm(
            $this->person->id,
            0,
            $this->input,
            'Fictional verified sign-in mapping.',
            new EntityId($review['operation_id']),
            $review['review_token']
        );
    }

    public function configure(): void
    {
        $version = (int) $this->bindings->settings->settings($this->provider)['version'];
        $review = $this->bindings->setup->review($this->provider, $version, $this->setup, 'Fictional settings.');
        $this->bindings->setup->confirm(
            $this->provider,
            $version,
            $this->setup,
            'Fictional settings.',
            new EntityId($review['operation_id']),
            $review['review_token']
        );
    }

    public function identity(): InstitutionalIdentity
    {
        return new InstitutionalIdentity(
            $this->provider,
            $this->provider === 'google'
            ? 'https://accounts.google.com'
            : 'https://login.microsoftonline.com/' . $this->setup['authority'] . '/v2.0',
            $this->input['subject'],
            $this->input['provider_email']
        );
    }

    public function service(?InstitutionalIdentityProvider $provider = null): InstitutionalLoginAttempts
    {
        $s = $this->bindings->people->sis;
        $provider ??= new class ($this) implements InstitutionalIdentityProvider {
            public function __construct(private InstitutionalAttemptFixture $f)
            {
            }
            public function authorization(
                InstitutionalSsoConnection $connection,
                InstitutionalLoginChallenge $challenge
            ): string {
                return new OpenIdInstitutionalProvider($this->f->bindings->people->sis->clock)
                    ->authorization($connection, $challenge);
            }
            public function exchange(
                InstitutionalSsoConnection $connection,
                InstitutionalLoginChallenge $challenge,
                string $state,
                string $code
            ): InstitutionalIdentity {
                $this->f->exchanges++;
                ($this->f->duringExchange)?->__invoke($challenge);
                if ($this->f->providerFailure) {
                    throw new \RuntimeException('Fictional private upstream diagnostic.');
                }
                return $this->f->identity();
            }
        };
        return new InstitutionalLoginAttempts(
            new SqlInstitutionalAttemptRepository($s->sql, $s->transactions),
            new InstitutionalAttemptData($s->dropCipher),
            $this->bindings->settings,
            $this->bindings->data,
            $provider,
            $this->bindings->guard(),
            $this->bindings->people->access,
            $s->transactions,
            $s->clock,
            new class ($this) implements EmailVerificationPolicy {
                public function __construct(private InstitutionalAttemptFixture $f)
                {
                }
                public function origin(): string
                {
                    return $this->f->origin;
                }
                public function deliveryEnabled(): bool
                {
                    return false;
                }
                public function requiredForApplications(): bool
                {
                    return false;
                }
            }
        );
    }

    public function state(\Domain\User\ValueObject\InstitutionalAuthorizationRequest $request): string
    {
        parse_str(parse_url($request->authorizationUrl, PHP_URL_QUERY), $query);
        return $query['state'];
    }
}
