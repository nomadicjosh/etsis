<?php

declare(strict_types=1);

namespace Tests\Unit;

use Application\Http\Middleware\PayerThrottleMiddleware;
use Application\Http\Security\RegistrationCounterLock;
use Laminas\Diactoros\Response\JsonResponse;
use PHPUnit\Framework\TestCase;
use Qubus\Cache\InMemoryCache;
use Qubus\Config\Collection;
use Qubus\Http\ServerRequest;
use Qubus\Routing\Handlers\CallableRequestHandler;

final class PayerThrottleTest extends TestCase
{
    public function testUntrustedForwardingHeadersCannotBypassThePrivatePeerBudget(): void
    {
        $config = Collection::factory([]);
        $config->setConfigKey("app", [
            "crypto_key" => str_repeat("fictional-key-", 4),
        ]);
        $cache = new InMemoryCache();
        $lock = new class implements RegistrationCounterLock {
            public function run(string $identifier, callable $increment): void
            {
                $increment();
            }
        };
        $middleware = new PayerThrottleMiddleware($config, $cache, $lock);
        $called = 0;
        $handler = new CallableRequestHandler(static function () use (
            &$called,
        ): JsonResponse {
            $called++;
            return new JsonResponse(["ok" => true]);
        });
        for ($i = 0; $i < 30; $i++) {
            $r = new ServerRequest(
                ["REMOTE_ADDR" => "192.0.2.10"],
                [],
                "/payer/api/session/",
                "POST",
            )->withHeader("X-Forwarded-For", "198.51.100." . $i);
            self::assertSame(
                200,
                $middleware->process($r, $handler)->getStatusCode(),
            );
        }
        $response = $middleware->process(
            $r->withHeader("X-Forwarded-For", "203.0.113.50"),
            $handler,
        );
        self::assertSame(429, $response->getStatusCode());
        self::assertSame(30, $called);
        self::assertStringContainsString(
            "no-store",
            $response->getHeaderLine("Cache-Control"),
        );
        self::assertNotSame("", $response->getHeaderLine("Retry-After"));
    }
    public function testMissingCounterConfigurationFailsBeforePaymentOrGrantUse(): void
    {
        $config = Collection::factory([]);
        $lock = new class implements RegistrationCounterLock {
            public function run(string $identifier, callable $increment): void
            {
                throw new \LogicException("Unexpected counter use.");
            }
        };
        $handler = new CallableRequestHandler(
            static fn() => throw new \LogicException(
                "Unexpected payment action.",
            ),
        );
        $r = new ServerRequest([], [], "/payer/api/checkout/", "POST");
        self::assertSame(
            503,
            new PayerThrottleMiddleware($config, new InMemoryCache(), $lock)
                ->process($r, $handler)
                ->getStatusCode(),
        );
    }
}
