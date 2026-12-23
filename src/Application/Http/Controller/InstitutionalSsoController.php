<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\Security\{PortalContinuation, InstitutionalBrowserCookies, LoginCookieReader};
use Codefy\CommandBus\CommandBus;
use Codefy\Framework\Auth\Gate;
use Codefy\QueryBus\QueryBus;
use Domain\User\Command\{BeginInstitutionalSignInCommand, CancelInstitutionalSignInCommand,
CompleteInstitutionalSignInCommand};
use Domain\User\Query\{InstitutionalAuthorizationQuery, InstitutionalSessionQuery, SignInPermittedQuery};
use Domain\User\ValueObject\{InstitutionalSignInSecret, VerifiedLoginCookie};
use Laminas\Diactoros\Response\RedirectResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Config\ConfigContainer;
use Qubus\Http\Cookies\CookiesResponse;
use Qubus\Http\ServerRequest;

final readonly class InstitutionalSsoController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
        private InstitutionalBrowserCookies $browser,
        private LoginCookieReader $cookies,
        private Gate $gate,
        private ConfigContainer $config,
    ) {
    }

    public function start(ServerRequest $request, string $provider): ResponseInterface
    {
        if ($request->getMethod() !== 'POST') {
            return $this->failure([]);
        }
        $body = $request->getParsedBody();
        $continuation = InstitutionalBrowserCookies::continuation(is_array($body) ? $body : []);
        try {
            $this->browser->assertReady($request);
            $previous = $this->previous($request);
            // The browser secret is generated here, stored only as a hash, and carried by the attempt cookie.
            $secret = InstitutionalSignInSecret::generate();
            $this->commands->execute(new BeginInstitutionalSignInCommand(
                $provider,
                $secret,
                $this->browser->read($request)?->secret,
                $previous
            ));
            $authorization = $this->queries->execute(new InstitutionalAuthorizationQuery($provider, $secret))
                ->open($secret);
            return CookiesResponse::set(
                $this->redirect($authorization->authorizationUrl),
                $this->browser->pending($authorization, $previous, $continuation)
            );
        } catch (\Throwable) {
            return $this->failure($continuation);
        }
    }

    public function callback(ServerRequest $request, string $provider): ResponseInterface
    {
        if ($request->getMethod() !== 'GET') {
            return $this->failure([]);
        }
        $pending = $this->browser->read($request);
        try {
            $this->browser->assertReady($request);
            $query = $this->query($request->getUri()->getQuery());
        } catch (\Throwable) {
            return $this->failure([]);
        }
        // An unrelated callback may not cancel a genuine flow or clear its browser cookie.
        if (
            $pending === null || $provider !== $pending->provider || !is_string($query['state'] ?? null)
            || !hash_equals($pending->stateHash, hash('sha256', $query['state']))
        ) {
            return $this->failure([]);
        }
        try {
            $previous = $this->previous($request);
            if ($pending->previousCookieHash !== $previous?->cookieHash || isset($query['error'])) {
                throw new \UnexpectedValueException();
            }
            $code = $query['code'] ?? null;
            if (!is_string($code) || $code === '' || strlen($code) > 8192) {
                throw new \UnexpectedValueException();
            }
            // The session cookie is stored only as a hash; it comes back sealed under a secret generated here.
            $handoff = InstitutionalSignInSecret::generate();
            $this->commands->execute(new CompleteInstitutionalSignInCommand(
                $provider,
                $query['state'],
                $code,
                $pending->secret,
                $previous,
                $handoff
            ));
            $cookie = $this->queries->execute(new InstitutionalSessionQuery($handoff))->open($handoff);
            $response = $this->redirect('/portal/sign-in/' . PortalContinuation::query($pending->continuation));
            return CookiesResponse::set($this->browser->clear($response), $this->browser->session($cookie));
        } catch (\Throwable) {
            $this->dispose($pending->secret);
            return $this->browser->clear($this->failure($pending->continuation));
        }
    }

    public function cancel(ServerRequest $request): ResponseInterface
    {
        if ($request->getMethod() !== 'POST') {
            return $this->failure([]);
        }
        try {
            $this->browser->assertReady($request);
            $pending = $this->browser->read($request);
            $this->commands->execute(new CancelInstitutionalSignInCommand($pending?->secret));
            return $this->browser->clear($this->failure($pending?->continuation ?? [], 'institutional-cancelled'));
        } catch (\Throwable) {
            return $this->failure([]);
        }
    }

    private function previous(ServerRequest $request): ?VerifiedLoginCookie
    {
        $proof = $this->cookies->read($request);
        return $proof !== null && $this->gate->isLoggedIn()
            && $this->queries->execute(new SignInPermittedQuery($proof)) ? $proof : null;
    }

    /** Critical protocol parameters must occur once, as scalars, before any framework query normalization. */
    private function query(#[\SensitiveParameter] string $raw): array
    {
        if (strlen($raw) > 16384) {
            throw new \UnexpectedValueException();
        }
        $values = [];
        foreach (explode('&', $raw) as $pair) {
            [$key, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $key = urldecode($key);
            if (in_array($key, ['state', 'code', 'error'], true)) {
                if (array_key_exists($key, $values)) {
                    throw new \UnexpectedValueException();
                }
                $values[$key] = urldecode($value);
            } elseif (preg_match('/^(?:state|code|error)\[/', $key)) {
                throw new \UnexpectedValueException();
            }
        }
        if (isset($values['code'], $values['error'])) {
            throw new \UnexpectedValueException();
        }
        return $values;
    }

    private function dispose(#[\SensitiveParameter] string $secret): void
    {
        try {
            $this->commands->execute(new CancelInstitutionalSignInCommand($secret));
        } catch (\Throwable) {
            // A consumed/expiring checkpoint cannot authenticate; bounded operator cleanup remains available.
        }
    }

    private function failure(array $continuation, string $notice = 'institutional'): ResponseInterface
    {
        return $this->redirect('/' . trim($this->config->string('auth.login_route', 'login'), '/') . '/?'
            . http_build_query(['notice' => $notice] + $continuation));
    }

    private function redirect(#[\SensitiveParameter] string $location): ResponseInterface
    {
        return new RedirectResponse($location, 303, [
            'Cache-Control' => 'private, no-store, max-age=0', 'Pragma' => 'no-cache',
            'Referrer-Policy' => 'no-referrer', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
