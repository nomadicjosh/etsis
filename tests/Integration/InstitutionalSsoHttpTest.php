<?php

declare(strict_types=1);

namespace Tests\Integration;

use Application\Http\Controller\InstitutionalSsoController;
use Domain\User\Service\InstitutionalSignInHandoff;
use Application\Http\Security\{InstitutionalBrowserCookies, InstitutionalSignInOptions};
use Codefy\Framework\Auth\Gate;
use Defuse\Crypto\{Crypto, Key};
use Infrastructure\Communications\DefuseMessageCipher;
use Infrastructure\Security\ConfiguredEmailVerificationPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\Cookies\SetCookies;
use Qubus\Http\ServerRequest;
use Tests\Support\InstitutionalSessionFixture;

final class InstitutionalSsoHttpTest extends TestCase
{
    private InstitutionalSessionFixture $f;
    private InstitutionalBrowserCookies $browser;
    private InstitutionalSsoController $controller;
    private bool $signedIn = false;

    private function fixture(string $provider = 'google'): void
    {
        require_once dirname(__DIR__) . '/Support/InstitutionalSessionFixture.php';
        $this->f = new InstitutionalSessionFixture($provider);
        $f = $this->f;
        $f->config->setConfigKey('app', ['url' => 'https://campus.example.invalid']);
        $f->config->setConfigKey('auth', ['login_route' => 'institution-login']);
        $this->browser = new InstitutionalBrowserCookies(
            $f->config,
            new DefuseMessageCipher($f->config),
            $f->attempt->bindings->people->sis->clock,
            new ConfiguredEmailVerificationPolicy($f->config)
        );
        $gate = $this->createStub(Gate::class);
        $gate->method('isLoggedIn')->willReturnCallback(fn(): bool => $this->signedIn);
        require_once dirname(__DIR__) . '/Support/ServiceBuses.php';
        $buses = new \ServiceBuses(
            $f->attempt->service(),
            $f->service(),
            $f->authority,
            new InstitutionalSignInHandoff()
        );
        $this->controller = new InstitutionalSsoController(
            $buses->commands(),
            $buses->queries(),
            $this->browser,
            $f->reader,
            $gate,
            $f->config
        );
    }

    private function request(string $path, array $cookies = [], string $method = 'GET', array $body = []): ServerRequest
    {
        return new ServerRequest([], [], 'https://campus.example.invalid' . $path, $method)
            ->withCookieParams($cookies)->withParsedBody($body);
    }

    private function cookie(ResponseInterface $response, string $name = InstitutionalBrowserCookies::NAME): ?string
    {
        return SetCookies::fromResponse($response)->get($name)?->getValue();
    }

    private function begin(array $cookies = [], array $body = []): array
    {
        $provider = $this->f->attempt->provider;
        $response = $this->controller->start(
            $this->request('/auth/sso/' . $provider . '/start/', $cookies, 'POST', $body),
            $provider
        );
        parse_str(parse_url($response->getHeaderLine('Location'), PHP_URL_QUERY) ?: '', $query);
        return [
            $response,
            $cookies + [InstitutionalBrowserCookies::NAME => $this->cookie($response)],
            $query['state'] ?? '',
        ];
    }

    private function finish(array $cookies, string $state, string $extra = '&code=fictional-code'): ResponseInterface
    {
        $provider = $this->f->attempt->provider;
        return $this->controller->callback($this->request(
            '/auth/sso/' . $provider . '/callback/?state=' . $state . $extra,
            $cookies
        ), $provider);
    }

    public static function providers(): iterable
    {
        yield 'Google' => ['google'];
        yield 'Microsoft' => ['microsoft'];
    }

    #[DataProvider('providers')]
    public function testBrowserExchangeDeliversSecureCookiesAndRetainsApplicationContinuation(string $provider): void
    {
        $this->fixture($provider);
        $s = $this->f->attempt->bindings->people->sis;
        $before = array_map($s->sql->rows(...), ['sis_history_events', 'sis_persons', 'sis_access_user_roles']);
        [$start, $cookies, $state] = $this->begin(body: [
            'continue' => 'apply', 'program' => $s->program->value, 'term' => $s->term->value,
            'return_url' => 'https://fictional-attacker.invalid/',
        ]);
        self::assertSame(303, $start->getStatusCode());
        self::assertStringStartsWith($provider === 'google' ? 'https://accounts.google.com/'
            : 'https://login.microsoftonline.com/', $start->getHeaderLine('Location'));
        $pending = $this->browser->read($this->request('/login/', $cookies));
        self::assertNotNull($pending);
        self::assertStringNotContainsString($pending->secret, $cookies[InstitutionalBrowserCookies::NAME]);
        self::assertStringNotContainsString($pending->secret, json_encode($pending));
        $attemptCookie = SetCookies::fromResponse($start)->get(InstitutionalBrowserCookies::NAME);
        self::assertSame(600, $attemptCookie->getMaxAge());
        $finish = $this->finish($cookies, $state);
        self::assertSame(303, $finish->getStatusCode());
        self::assertSame('/portal/sign-in/?' . http_build_query([
            'continue' => 'apply', 'program' => $s->program->value, 'term' => $s->term->value,
        ]), $finish->getHeaderLine('Location'));
        self::assertSame('', $this->cookie($finish));
        $userCookie = $this->cookie($finish, 'USERSESSID');
        self::assertNotNull($userCookie);
        $proof = $this->f->reader->read($this->request('/portal/student/', ['USERSESSID' => $userCookie]));
        self::assertSame($provider, $proof->method);
        self::assertTrue($this->f->authority->permits($proof));
        foreach ([$start, $finish] as $response) {
            self::assertSame('no-referrer', $response->getHeaderLine('Referrer-Policy'));
            self::assertStringContainsString('private, no-store', $response->getHeaderLine('Cache-Control'));
            self::assertSame('', (string) $response->getBody());
            foreach ($response->getHeader('Set-Cookie') as $header) {
                self::assertStringContainsString('Secure; HttpOnly; SameSite=Lax', $header);
                self::assertStringContainsString('Path=/', $header);
                self::assertStringNotContainsString('Domain=', $header);
            }
        }
        self::assertSame([], $s->sql->rows('sis_sso_attempts'));
        self::assertSame($before, array_map(
            $s->sql->rows(...),
            ['sis_history_events', 'sis_persons', 'sis_access_user_roles']
        ));
        $replay = $this->finish($cookies, $state);
        self::assertNull($this->cookie($replay, 'USERSESSID'));
        self::assertSame(1, $this->f->attempt->exchanges);
    }

    #[DataProvider('providers')]
    public function testSignInRestoresOnlyThePublicRegistrationSelection(string $provider): void
    {
        $this->fixture($provider);
        $selection = [
            'continue' => 'registration',
            'section' => \Domain\Shared\ValueObject\EntityId::generate()->value,
            'term' => $this->f->attempt->bindings->people->sis->term->value,
        ];
        [, $cookies, $state] = $this->begin(body: $selection + [
            'return_url' => 'https://example.invalid',
            'student_id' => \Domain\Shared\ValueObject\EntityId::generate()->value,
        ]);
        $finish = $this->finish($cookies, $state);
        self::assertSame(303, $finish->getStatusCode());
        self::assertSame('/portal/sign-in/?' . http_build_query($selection), $finish->getHeaderLine('Location'));
    }

    public static function unrelated(): iterable
    {
        yield 'wrong state' => ['state'];
        yield 'wrong provider' => ['provider'];
        yield 'duplicate state' => ['duplicate'];
        yield 'array state' => ['array'];
        yield 'code and error' => ['ambiguous'];
        yield 'oversized query' => ['oversized'];
        yield 'tampered cookie' => ['cookie'];
        yield 'HEAD callback' => ['method'];
    }

    #[DataProvider('unrelated')]
    public function testUnrelatedOrAmbiguousCallbacksCannotDisposeOfTheLegitimateAttempt(string $change): void
    {
        $this->fixture();
        [, $cookies, $state] = $this->begin();
        $s = $this->f->attempt->bindings->people->sis;
        $before = $s->sql->rows('sis_sso_attempts');
        $path = '/auth/sso/google/callback/?state=' . $state . '&code=fictional-code';
        $provider = 'google';
        switch ($change) {
            case 'state':
                $path = str_replace($state, str_repeat('b', 64), $path);
                break;
            case 'provider':
                $provider = 'microsoft';
                $path = str_replace('google', 'microsoft', $path);
                break;
            case 'duplicate':
                $path .= '&%73tate=' . $state;
                break;
            case 'array':
                $path .= '&state%5B%5D=fictional';
                break;
            case 'ambiguous':
                $path .= '&error=fictional';
                break;
            case 'oversized':
                $path .= '&unused=' . str_repeat('x', 16384);
                break;
            case 'cookie':
                $cookies[InstitutionalBrowserCookies::NAME] .= 'tampered';
                break;
        }
        $response = $this->controller->callback(
            $this->request($path, $cookies, $change === 'method' ? 'HEAD' : 'GET'),
            $provider
        );
        self::assertSame('/institution-login/?notice=institutional', $response->getHeaderLine('Location'));
        self::assertSame([], $response->getHeader('Set-Cookie'));
        self::assertSame($before, $s->sql->rows('sis_sso_attempts'));
        self::assertSame(0, $this->f->attempt->exchanges);
    }

    public static function failures(): iterable
    {
        foreach (['provider-error', 'outage', 'missing-code', 'disabled', 'cancel-during-exchange'] as $case) {
            yield $case => [$case];
        }
    }

    #[DataProvider('failures')]
    public function testMatchingFailedAttemptsAreDiscardedWithoutProviderDetailsOrASisCookie(string $case): void
    {
        $this->fixture();
        [, $cookies, $state] = $this->begin();
        $s = $this->f->attempt->bindings->people->sis;
        $extra = '&code=fictional-code';
        switch ($case) {
            case 'provider-error':
                $extra = '&error=access_denied&error_description=Fictional-private-description';
                break;
            case 'outage':
                $this->f->attempt->providerFailure = true;
                break;
            case 'missing-code':
                $extra = '';
                break;
            case 'disabled':
                $this->f->attempt->setup['enabled'] = false;
                $this->f->attempt->configure();
                break;
            case 'cancel-during-exchange':
                $this->f->attempt->duringExchange = fn() => $this->controller->cancel(
                    $this->request('/auth/sso/cancel/', $cookies, 'POST')
                );
                break;
        }
        $response = $this->finish($cookies, $state, $extra);
        self::assertSame('/institution-login/?notice=institutional', $response->getHeaderLine('Location'));
        self::assertSame('', $this->cookie($response));
        self::assertNull($this->cookie($response, 'USERSESSID'));
        self::assertSame([], $s->sql->rows('sis_sso_attempts'));
        self::assertSame([], $s->sql->rows('sis_login_sessions'));
        self::assertStringNotContainsString('Fictional-private', (string) $response->getBody());
        $calls = $this->f->attempt->exchanges;
        $this->finish($cookies, $state);
        self::assertSame($calls, $this->f->attempt->exchanges);
    }

    private function previous(): array
    {
        $s = $this->f->attempt->bindings->people->sis;
        $other = $this->f->attempt->bindings->person();
        $row = $s->sql->one('users', ['user_id' => $other->ownerUserId->value]);
        $s->access->actor = $other->ownerUserId;
        $this->signedIn = true;
        return ['USERSESSID' => Crypto::encrypt(json_encode([
            'version' => 1, 'token' => $row['token'], 'expires' => $s->clock->now()->getTimestamp() + 3600,
        ], JSON_THROW_ON_ERROR), Key::loadFromAsciiSafeString($this->f->config->string('app.crypto_key')))];
    }

    public function testBrowserAccountSwitchRegistersAndRevokesOnlyTheActualPreviousSession(): void
    {
        $this->fixture();
        $cookies = $this->previous();
        $proof = $this->f->reader->read($this->request('/login/', $cookies));
        [$start, $pending, $state] = $this->begin($cookies);
        self::assertSame(303, $start->getStatusCode());
        self::assertTrue($this->f->authority->permits($proof));
        $finish = $this->finish($pending, $state);
        self::assertNotNull($this->cookie($finish, 'USERSESSID'));
        self::assertFalse($this->f->authority->permits($proof));
    }

    public static function browserChanges(): iterable
    {
        yield 'guest signed in' => ['guest'];
        yield 'different account' => ['different'];
        yield 'previous logged out' => ['logout'];
        yield 'previous revoked during provider exchange' => ['revoked'];
    }

    #[DataProvider('browserChanges')]
    public function testLateProviderCallbackCannotReplaceChangedBrowserAuthority(string $case): void
    {
        $this->fixture();
        $old = $case === 'guest' ? [] : $this->previous();
        [, $pending, $state] = $this->begin($old);
        if ($case === 'revoked') {
            $proof = $this->f->reader->read($this->request('/login/', $old));
            $this->f->attempt->duringExchange = fn() => $this->f->authority->revokeCurrent($proof);
        } elseif ($case === 'logout') {
            unset($pending['USERSESSID']);
            $this->signedIn = false;
        } else {
            $pending['USERSESSID'] = $this->previous()['USERSESSID'];
        }
        $response = $this->finish($pending, $state);
        self::assertNull($this->cookie($response, 'USERSESSID'));
        self::assertSame('', $this->cookie($response));
        self::assertSame('/institution-login/?notice=institutional', $response->getHeaderLine('Location'));
    }

    public static function scopes(): iterable
    {
        yield 'insecure cookie' => ['secure', false];
        yield 'domain cookie' => ['domain', '.example.invalid'];
        yield 'path cookie' => ['path', '/portal/'];
        yield 'strict cookie' => ['samesite', 'strict'];
    }

    #[DataProvider('scopes')]
    public function testUnqualifiedCookieScopeHidesProvidersAndRefusesProtocolStart(string $key, mixed $value): void
    {
        $this->fixture();
        $this->f->config->setConfigKey('cookies', [$key => $value]);
        $options = new InstitutionalSignInOptions(
            $this->browser,
            $this->f->attempt->bindings->settings,
            $this->f->attempt->bindings->data
        );
        self::assertSame([], $options->providers($this->request('/login/')));
        [$response] = $this->begin();
        self::assertSame('/institution-login/?notice=institutional', $response->getHeaderLine('Location'));
        self::assertSame([], $this->f->attempt->bindings->people->sis->sql->rows('sis_sso_attempts'));
    }

    public function testOnlyCanonicalHttpsOriginCanStartOrFinishAndExplicitCancellationErasesTheAttempt(): void
    {
        $this->fixture();
        foreach (['http://campus.example.invalid', 'https://fictional-attacker.invalid'] as $origin) {
            $response = $this->controller->start(
                new ServerRequest([], [], $origin . '/auth/sso/google/start/', 'POST'),
                'google'
            );
            self::assertSame([], $response->getHeader('Set-Cookie'));
        }
        [, $cookies, $state] = $this->begin();
        $this->f->config->setConfigKey('app', ['url' => 'https://another-campus.example.invalid']);
        self::assertNull($this->cookie($this->finish($cookies, $state), 'USERSESSID'));
        $this->f->config->setConfigKey('app', ['url' => 'https://campus.example.invalid']);
        $cancel = $this->controller->cancel($this->request('/auth/sso/cancel/', $cookies, 'POST'));
        self::assertSame('/institution-login/?notice=institutional-cancelled', $cancel->getHeaderLine('Location'));
        self::assertSame('', $this->cookie($cancel));
        self::assertSame([], $this->f->attempt->bindings->people->sis->sql->rows('sis_sso_attempts'));
    }
}
