<?php

declare(strict_types=1);

namespace Application\Http\Middleware;

use Codefy\Framework\Auth\Gate;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\AuthenticationRequiredException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final readonly class ModuleAccessMiddleware implements MiddlewareInterface
{
    public function __construct(private Gate $gate, private ?string $permission = null)
    {
    }

    public function withArguments(string $permission): self
    {
        return new self($this->gate, $permission);
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (!$this->gate->isLoggedIn()) {
            throw new AuthenticationRequiredException();
        }
        if ($this->permission === null || !$this->gate->can($this->permission)) {
            throw new AccessDeniedException();
        }
        $response = $handler->handle($request);
        if (str_starts_with(strtolower($response->getHeaderLine('Content-Type')), 'text/html')) {
            return $response->withAddedHeader(
                'Content-Security-Policy',
                "default-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'"
            );
        }
        return $response;
    }
}
