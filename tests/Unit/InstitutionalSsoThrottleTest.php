<?php

declare(strict_types=1);

namespace Tests\Unit;

use Application\Http\Middleware\InstitutionalSsoThrottleMiddleware;
use Application\Http\Security\RegistrationCounterLock;
use Laminas\Diactoros\Response\JsonResponse;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Http\Message\ResponseInterface;
use Qubus\Cache\InMemoryCache;
use Qubus\Config\Collection;
use Qubus\Http\ServerRequest;
use Qubus\Routing\Handlers\CallableRequestHandler;

final class InstitutionalSsoThrottleTest extends TestCase
{
    private bool $locked = false;

    private function middleware(CacheItemPoolInterface $cache, array $limits = []): InstitutionalSsoThrottleMiddleware
    {
        $config = Collection::factory([]);
        $config->setConfigKey('app', ['crypto_key' => str_repeat('fictional-key-', 4)]);
        $config->setConfigKey('auth', ['login_route' => 'institution-login']);
        $config->setConfigKey('throttle', ['institutional' => $limits + ['max_attempts' => 2]]);
        $lock = new class ($this) implements RegistrationCounterLock {
            public function __construct(private InstitutionalSsoThrottleTest $test)
            {
            }
            public function run(string $identifier, callable $increment): void
            {
                $this->test->counter($identifier, $increment);
            }
        };
        return new InstitutionalSsoThrottleMiddleware($config, $cache, $lock);
    }

    public function counter(string $identifier, callable $increment): void
    {
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', $identifier);
        self::assertFalse($this->locked);
        $this->locked = true;
        try {
            $increment();
        } finally {
            $this->locked = false;
        }
    }

    private function handler(): CallableRequestHandler
    {
        return new CallableRequestHandler(function (): ResponseInterface {
            self::assertFalse($this->locked, 'Counter protection leaked into provider IO.');
            return new JsonResponse(['ok' => true]);
        });
    }

    private function request(string $peer = '192.0.2.10', string $path = '/auth/sso/google/start/'): ServerRequest
    {
        return new ServerRequest(['REMOTE_ADDR' => $peer], [], $path, 'POST');
    }

    public function testAllProviderEndpointsSharePrivatePeerLimitsAcrossMiddlewareInstances(): void
    {
        $cache = new InMemoryCache();
        self::assertSame(200, $this->middleware($cache)->process($this->request(), $this->handler())->getStatusCode());
        self::assertSame(200, $this->middleware($cache)->process(
            $this->request(path: '/auth/sso/microsoft/callback/')->withMethod('GET'),
            $this->handler()
        )->getStatusCode());
        $response = $this->middleware($cache)->process($this->request(path: '/auth/sso/cancel/'), $this->handler());
        self::assertSame(429, $response->getStatusCode());
        self::assertGreaterThanOrEqual(1, (int) $response->getHeaderLine('Retry-After'));
        self::assertSame(200, $this->middleware($cache)->process(
            $this->request('192.0.2.11'),
            $this->handler()
        )->getStatusCode());
    }

    public function testGlobalLimitsBoundDistributedAttemptsAndUntrustedHeadersCannotChooseAnotherPeer(): void
    {
        $middleware = $this->middleware(new InMemoryCache(), ['global_max_attempts' => 2]);
        self::assertSame(200, $middleware->process($this->request(), $this->handler())->getStatusCode());
        self::assertSame(200, $middleware->process($this->request('192.0.2.11'), $this->handler())->getStatusCode());
        self::assertSame(429, $middleware->process($this->request('192.0.2.12'), $this->handler())->getStatusCode());
        $middleware = $this->middleware(new InMemoryCache(), ['max_attempts' => 1]);
        self::assertSame(200, $middleware->process($this->request(), $this->handler())->getStatusCode());
        self::assertSame(429, $middleware->process($this->request()->withHeader('X-Forwarded-For', '192.0.2.55')
            ->withHeader('Forwarded', 'for=192.0.2.56'), $this->handler())->getStatusCode());
    }

    public function testEquivalentAddressesAndUnknownPeersRemainBounded(): void
    {
        foreach (
            [['192.0.2.10', '::ffff:192.0.2.10'], ['2001:db8::1', '2001:0db8:0:0:0:0:0:1'], ['', 'invalid']] as [$a, $b]
        ) {
            $middleware = $this->middleware(new InMemoryCache(), ['max_attempts' => 1]);
            self::assertSame(200, $middleware->process($this->request($a), $this->handler())->getStatusCode());
            self::assertSame(429, $middleware->process($this->request($b), $this->handler())->getStatusCode());
        }
    }

    public function testUnavailableStorageAndMalformedLimitsFailClosedWithoutProtocolWork(): void
    {
        $cache = $this->createStub(CacheItemPoolInterface::class);
        $cache->method('getItem')->willThrowException(new \RuntimeException('Fictional private storage failure.'));
        $handler = new CallableRequestHandler(static function (): never {
            self::fail('Unavailable anonymous protection reached institutional sign-in.');
        });
        self::assertSame(503, $this->middleware($cache)->process($this->request(), $handler)->getStatusCode());
        foreach (['ttl', 'max_attempts', 'global_max_attempts'] as $key) {
            foreach ([0, -1, 100001, 'invalid'] as $value) {
                self::assertSame(503, $this->middleware(new InMemoryCache(), [$key => $value])
                    ->process($this->request(), $handler)->getStatusCode());
            }
        }
    }

    public function testBrowserAndJsonPausesArePrivateAndKeepPasswordRecoveryWithoutReflectingCallbackMaterial(): void
    {
        foreach (['text/html', 'application/json'] as $accept) {
            $middleware = $this->middleware(new InMemoryCache(), ['max_attempts' => 1]);
            $request = $this->request(
                path: '/auth/sso/google/callback/?code=fictional-private-code&state=fictional-private-state'
            )->withHeader('Accept', $accept);
            $middleware->process($request, $this->handler());
            $response = $middleware->process($request, $this->handler());
            self::assertSame(429, $response->getStatusCode());
            self::assertStringStartsWith($accept, $response->getHeaderLine('Content-Type'));
            self::assertSame('no-referrer', $response->getHeaderLine('Referrer-Policy'));
            self::assertStringContainsString('private, no-store', $response->getHeaderLine('Cache-Control'));
            $body = (string) $response->getBody();
            self::assertStringContainsString('email address and password', $body);
            self::assertStringNotContainsString('fictional-private', $body);
            self::assertStringNotContainsString('CAMPUS WORKSPACE', $body);
            if ($accept === 'text/html') {
                self::assertStringContainsString('href="/institution-login/"', $body);
                self::assertStringNotContainsString('Return to Apply', $body);
            }
        }
    }
}
