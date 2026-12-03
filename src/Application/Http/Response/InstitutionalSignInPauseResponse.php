<?php

declare(strict_types=1);

namespace Application\Http\Response;

use Laminas\Diactoros\Response\{HtmlResponse, JsonResponse};
use Psr\Http\Message\{ResponseInterface, ServerRequestInterface};
use Qubus\View\Native\NativeLoader;

use function Codefy\Framework\Helpers\trans;

final class InstitutionalSignInPauseResponse
{
    public static function make(
        ServerRequestInterface $request,
        int $status,
        int $retry,
        string $loginPath,
    ): ResponseInterface {
        $retry = max(1, min(3600, $retry));
        if (preg_match('~^/(?:[a-zA-Z0-9_-]+/)+$~D', $loginPath) !== 1) {
            $loginPath = '/login/';
        }
        $message = trans('Institutional sign-in is temporarily unavailable. '
            . 'Return to Login and try again shortly, or use your email address and password.');
        $headers = [
            'Retry-After' => (string) $retry, 'Cache-Control' => 'private, no-store, max-age=0',
            'Vary' => 'Accept', 'Referrer-Policy' => 'no-referrer', 'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'self'; script-src 'none'; style-src 'self'; "
                . "img-src 'self'; font-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'",
        ];
        if (!PrivateErrorResponse::acceptsHtml($request)) {
            return new JsonResponse(['error' => $message, 'retry_after' => $retry], $status, $headers);
        }
        $loader = new NativeLoader(['framework' => dirname(__DIR__, 4) . '/resources/views']);
        return new HtmlResponse($loader->render('framework::backend/errors/registration', [
            'institutionalPause' => true, 'limited' => $status === 429, 'message' => $message,
            'retryAfter' => $retry, 'loginPath' => $loginPath,
        ]), $status, $headers);
    }
}
