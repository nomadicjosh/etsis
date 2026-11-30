<?php

declare(strict_types=1);

namespace Tests\Integration;

use Application\Http\Middleware\TwilioSmsWebhookMiddleware;
use Domain\Communications\Service\SmsWebhookService;
use Laminas\Diactoros\Response\TextResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Diactoros\Stream;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Tests\Support\SmsFixture;

final class SmsWebhookBoundaryTest extends TestCase
{
    public function testOnlyExactSignedBoundedProviderPostsBypassTheBrowserHandler(): void
    {
        require_once dirname(__DIR__) . '/Support/SmsFixture.php';
        $f = new SmsFixture();
        $f->verify();
        $container = new class ($f->webhook()) implements ContainerInterface {
            public function __construct(private SmsWebhookService $service)
            {
            }
            public function get(string $id): mixed
            {
                self::assertService($id);
                return $this->service;
            }
            public function has(string $id): bool
            {
                return $id === SmsWebhookService::class;
            }
            private static function assertService(string $id): void
            {
                if ($id !== SmsWebhookService::class) {
                    throw new \RuntimeException('Unexpected container resolution.');
                }
            }
        };
        $handler = new class implements RequestHandlerInterface {
            public int $calls = 0;
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                ++$this->calls;
                return new TextResponse('Ordinary browser middleware.', 418);
            }
        };
        $middleware = new TwilioSmsWebhookMiddleware($container);
        $fields = ['AccountSid' => $f->input()['account_sid'],
            'MessagingServiceSid' => $f->input()['messaging_service_sid'],
            'MessageSid' => 'SM' . str_repeat('1', 32), 'From' => '+15005550006', 'OptOutType' => 'STOP'];
        $raw = http_build_query($fields, '', '&', PHP_QUERY_RFC3986);
        $signature = $f->signature('inbound', null, $fields);
        $make = static function (string $body, string $sig = '', string $path = '/integrations/twilio/sms/inbound/') {
            $stream = new Stream('php://temp', 'w+');
            $stream->write($body);
            $stream->rewind();
            return new ServerRequest(
                uri: 'https://campus.example.invalid' . $path,
                method: 'POST',
                body: $stream,
                headers: ['Content-Type' => 'application/x-www-form-urlencoded', 'X-Twilio-Signature' => $sig]
            );
        };
        $cases = [
            [$make($raw, $signature)->withMethod('GET'), 405],
            [$make($raw, $signature)->withHeader('Content-Type', 'application/json'), 403],
            [$make($raw, $signature, '/integrations/twilio/sms/inbound/?unexpected=1'), 403],
            [$make($raw, $signature, '/integrations/twilio/sms/inbound/extra'), 404],
            [$make($raw, $signature, '/integrations/twilio/sms/status/not-a-ulid/'), 404],
            [$make($raw), 403],
            [$make($raw, 'forged'), 403],
            [$make($raw . '&From=%2B15005550006', $signature), 403],
            [$make($raw . '&malformed', $signature), 403],
            [$make(str_repeat('x', 32769), $signature), 403],
            [$make(http_build_query(array_combine(range(1, 129), range(1, 129))), $signature), 403],
        ];
        foreach (['AccountSid', 'MessagingServiceSid'] as $key) {
            $wrong = array_replace($fields, [$key => substr($fields[$key], 0, 2) . str_repeat('0', 32)]);
            $cases[] = [$make(http_build_query($wrong), $f->signature('inbound', null, $wrong)), 403];
        }
        foreach ($cases as [$request, $expected]) {
            $response = $middleware->process($request, $handler);
            self::assertSame($expected, $response->getStatusCode());
            self::assertStringContainsString('no-store', $response->getHeaderLine('Cache-Control'));
            self::assertSame('Unavailable.', (string) $response->getBody());
            self::assertFalse($response->hasHeader('phpdebugbar-id'));
            self::assertTrue($f->preferences()->view($f->person)['enabled']);
        }
        self::assertSame(0, $handler->calls);
        $ordinary = $middleware->process($make('', path: '/portal/api/notification-preferences/sms/'), $handler);
        self::assertSame(418, $ordinary->getStatusCode());
        self::assertSame(1, $handler->calls);
        $accepted = $middleware->process($make($raw, $signature), $handler);
        self::assertSame(200, $accepted->getStatusCode());
        self::assertSame('<Response/>', (string) $accepted->getBody());
        self::assertFalse($f->preferences()->view($f->person)['enabled']);
        self::assertSame([], $f->sent);
    }
}
