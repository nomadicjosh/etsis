<?php

declare(strict_types=1);

namespace Application\Http\Middleware;

use Application\Aid\PellFeature;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Qubus\Routing\Exceptions\NotFoundHttpException;

/** Pell and federal exchange routes answer as missing while the institution has Pell turned off. */
final readonly class PellEnabledMiddleware implements MiddlewareInterface
{
    public function __construct(private PellFeature $pell)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (!$this->pell->enabled()) {
            throw new NotFoundHttpException('Not found.');
        }
        return $handler->handle($request);
    }
}
