<?php

declare(strict_types=1);

namespace Application\Http\Middleware;

use Domain\Communications\Service\SmsWebhookService;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\TextResponse;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;

/** Two exact provider-only POSTs. Browser mutations retain the unchanged framework CSRF boundary. */
final readonly class TwilioSmsWebhookMiddleware implements MiddlewareInterface
{
    public function __construct(private ContainerInterface $container)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $path = $request->getUri()->getPath();
        if (!preg_match('~^/integrations/twilio/sms/(inbound|status/([0-9A-HJKMNP-TV-Z]{26}))/$~D', $path, $match)) {
            if (str_starts_with($path, '/integrations/twilio/sms/')) {
                return new TextResponse('Unavailable.', 404, ['Cache-Control' => 'private, no-store']);
            }
            return $handler->handle($request);
        }
        $headers = ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];
        if ($request->getMethod() !== 'POST') {
            return new TextResponse('Unavailable.', 405, $headers + ['Allow' => 'POST']);
        }
        try {
            if (
                $request->getUri()->getQuery() !== ''
                || strtolower(trim(explode(';', $request->getHeaderLine('Content-Type'))[0]))
                    !== 'application/x-www-form-urlencoded'
            ) {
                throw new AccessDeniedException();
            }
            $body = $request->getBody();
            if ($body->isSeekable()) {
                $body->rewind();
            }
            $raw = $body->read(32769);
            if (strlen($raw) > 32768 || !$body->eof()) {
                throw new AccessDeniedException();
            }
            $fields = [];
            foreach (explode('&', $raw) as $pair) {
                $parts = explode('=', $pair, 2);
                if (count($parts) !== 2) {
                    throw new AccessDeniedException();
                }
                $name = urldecode($parts[0]);
                if ($name === '' || strlen($name) > 100 || array_key_exists($name, $fields) || count($fields) >= 128) {
                    throw new AccessDeniedException();
                }
                $fields[$name] = urldecode($parts[1]);
            }
            $delivery = isset($match[2]) ? new EntityId($match[2]) : null;
            $this->container->get(SmsWebhookService::class)->receive(
                $delivery === null ? 'inbound' : 'status',
                $delivery,
                $fields,
                $request->getHeaderLine('X-Twilio-Signature'),
            );
            return $delivery === null
            ? new TextResponse('<Response/>', 200, $headers + ['Content-Type' => 'application/xml'])
            : new TextResponse('', 204, $headers);
        } catch (AccessDeniedException) {
            return new TextResponse('Unavailable.', 403, $headers);
        } catch (Throwable) {
            // Provider retry is safe; no request body, signature, number or exception reaches collectors.
            return new TextResponse('Unavailable.', 503, $headers);
        }
    }
}
