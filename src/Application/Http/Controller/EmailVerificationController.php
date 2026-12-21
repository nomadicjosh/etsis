<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Application\View\CampusRenderer;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\User\Command\ConfirmEmailVerificationCommand;
use Domain\User\Command\RequestEmailVerificationCommand;
use Domain\User\Query\ConfirmedEmailVerificationQuery;
use Domain\User\Query\EmailVerificationStatusQuery;
use Domain\User\Query\RequestedEmailVerificationQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class EmailVerificationController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
        private CampusRenderer $renderer,
    ) {
    }

    public function page(): ResponseInterface
    {
        return $this->renderer->render('email-verification', trans('Verify your sign-in email'))
            ->withHeader('Referrer-Policy', 'no-referrer')
            ->withHeader('Content-Security-Policy', "default-src 'self'; script-src 'self'; "
                . "style-src 'self' 'unsafe-inline'; "
                . "img-src 'self' data:; font-src 'self'; connect-src 'self'; frame-ancestors 'none'; "
                . "form-action 'self'; base-uri 'none'; object-src 'none'");
    }

    public function status(): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new EmailVerificationStatusQuery()));
    }

    public function request(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $version = FormInput::from($request)->integer('version', 0, 2147483646);
        $this->commands->execute(new RequestEmailVerificationCommand($version));
        return new JsonResponse($this->queries->execute(new RequestedEmailVerificationQuery($version)));
    }

    public function confirm(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $token = FormInput::from($request)->text('token', 64);
        $this->commands->execute(new ConfirmEmailVerificationCommand($token));
        return new JsonResponse($this->queries->execute(new ConfirmedEmailVerificationQuery($token)));
    }
}
