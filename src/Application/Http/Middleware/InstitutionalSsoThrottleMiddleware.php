<?php

declare(strict_types=1);

namespace Application\Http\Middleware;

use Application\Http\Response\InstitutionalSignInPauseResponse;
use Application\Http\Security\RegistrationCounterLock;
use Codefy\Framework\Http\Throttle\{Condition, RateException, RateLimiter};
use Psr\Cache\CacheItemPoolInterface;
use Psr\Http\Message\{ResponseInterface, ServerRequestInterface};
use Psr\Http\Server\{MiddlewareInterface, RequestHandlerInterface};
use Qubus\Config\ConfigContainer;

final readonly class InstitutionalSsoThrottleMiddleware implements MiddlewareInterface
{
    public function __construct(
        private ConfigContainer $config,
        private CacheItemPoolInterface $cache,
        private RegistrationCounterLock $lock,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $loginPath = '/login/';
        try {
            $loginPath = '/' . trim($this->config->string('auth.login_route', 'login'), '/') . '/';
            $ttl = $this->config->integer('throttle.institutional.ttl', 60);
            $attempts = $this->config->integer('throttle.institutional.max_attempts', 30);
            $global = $this->config->integer('throttle.institutional.global_max_attempts', 2000);
            $key = $this->config->string('app.crypto_key', '');
            if (
                $ttl < 1 || $ttl > 3600 || $attempts < 1 || $attempts > 10000
                || $global < 1 || $global > 100000 || strlen($key) < 32
            ) {
                throw new \RuntimeException('Institutional sign-in counters are unavailable.');
            }
            $address = $request->getServerParams()['REMOTE_ADDR'] ?? null;
            $peer = is_string($address) && filter_var($address, FILTER_VALIDATE_IP) !== false
            ? inet_pton($address) : 'unknown';
            if (strlen($peer) === 16 && substr($peer, 0, 12) === str_repeat("\0", 10) . "\xff\xff") {
                $peer = substr($peer, 12);
            }
            // Shared across start/callback/cancel and both providers; forwarded headers cannot change it.
            foreach ([['peer:' . $peer, $attempts], ['global', $global]] as [$scope, $maximum]) {
                $identifier = hash_hmac('sha256', 'institutional-sign-in:' . $scope, $key);
                $limiter = new RateLimiter($this->cache);
                $limiter->add(new Condition($ttl, $maximum));
                $this->lock->run($identifier, static function () use ($limiter, $identifier): void {
                    $limiter->increment('institutional-sign-in:' . $identifier);
                });
            }
        } catch (RateException $limit) {
            return InstitutionalSignInPauseResponse::make($request, 429, $limit->retryAfter, $loginPath);
        } catch (\Throwable) {
            return InstitutionalSignInPauseResponse::make($request, 503, 5, $loginPath);
        }
        // Counter locks never span provider IO or account/session acceptance.
        return $handler->handle($request);
    }
}
