<?php

declare(strict_types=1);

namespace Application\Http\Middleware;

use Application\Http\Security\RegistrationCounterLock;
use Codefy\Framework\Http\Throttle\Condition;
use Codefy\Framework\Http\Throttle\RateLimiter;
use Codefy\Framework\Http\Throttle\RateException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Qubus\Config\ConfigContainer;

use function Codefy\Framework\Helpers\trans;

final readonly class PayerThrottleMiddleware implements MiddlewareInterface
{
    public function __construct(
        private ConfigContainer $config,
        private CacheItemPoolInterface $cache,
        private RegistrationCounterLock $lock,
    ) {
    }
    public function process(
        ServerRequestInterface $request,
        RequestHandlerInterface $handler,
    ): ResponseInterface {
        try {
            $key = $this->config->string("app.crypto_key", "");
            if (strlen($key) < 32) {
                throw new \RuntimeException();
            }
            $address = $request->getServerParams()["REMOTE_ADDR"] ?? "unknown";
            $peer =
            is_string($address) &&
            filter_var($address, FILTER_VALIDATE_IP) !== false
            ? inet_pton($address)
            : "unknown";
            if (
                strlen($peer) === 16 &&
                substr($peer, 0, 12) === str_repeat("\0", 10) . "\xff\xff"
            ) {
                $peer = substr($peer, 12);
            }
            $identifier = hash_hmac("sha256", "payer-public:" . $peer, $key);
            $limiter = new RateLimiter($this->cache);
            $limiter->add(new Condition(600, 30));
            $this->lock->run(
                $identifier,
                static fn() => $limiter->increment(
                    "payer-public:" . $identifier,
                ),
            );
        } catch (RateException $e) {
            return new JsonResponse(
                [
                    "error" => trans(
                        "Too many payment requests. Wait before trying again.",
                    ),
                ],
                429,
                [
                    "Cache-Control" => "private, no-store",
                    "Retry-After" => (string) $e->retryAfter,
                ],
            );
        } catch (\Throwable) {
            return new JsonResponse(
                [
                    "error" => trans(
                        "Payment access is temporarily unavailable.",
                    ),
                ],
                503,
                ["Cache-Control" => "private, no-store", "Retry-After" => "5"],
            );
        }
        return $handler->handle($request);
    }
}
