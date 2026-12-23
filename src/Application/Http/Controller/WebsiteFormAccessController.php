<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\WebsiteForms\Command\AssignWebsiteFormRoutingCommand;
use Domain\WebsiteForms\Query\WebsiteFormAdministrationQuery;
use Domain\WebsiteForms\Query\WebsiteFormRoutingChoicesQuery;
use Domain\WebsiteForms\Query\WebsiteFormRoutingFormsQuery;
use Domain\WebsiteForms\Query\WebsiteFormRoutingMembersQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class WebsiteFormAccessController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function screen(): ResponseInterface
    {
        $this->queries->execute(new WebsiteFormAdministrationQuery());
        return \Codefy\Framework\Helpers\view('framework::backend/manager/site', [
            'mode' => 'form-access', 'replyOnly' => true, 'canAdminister' => true,
        ]);
    }

    public function choices(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return new JsonResponse($this->queries->execute(new WebsiteFormRoutingChoicesQuery(
            $f->text('kind', 12),
            $f->search('search', 80),
            $f->optionalText('after', 191)
        )));
    }

    public function forms(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new WebsiteFormRoutingFormsQuery(new FormInput($request->getQueryParams())->text('page', 191))
        ));
    }

    public function members(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return new JsonResponse($this->queries->execute(new WebsiteFormRoutingMembersQuery(
            $f->text('kind', 12),
            $f->text('scope', 191),
            $f->search('form', 40),
            $f->optionalId('after')
        )));
    }

    public function assign(ServerRequest $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        if (!is_array($body) || !array_key_exists('expected', $body) || !array_key_exists('grant', $body)) {
            throw new \InvalidArgumentException();
        }
        $f = FormInput::from($request);
        $this->commands->execute(new AssignWebsiteFormRoutingCommand(
            $f->text('kind', 12),
            $f->text('scope', 191),
            $f->search('form', 40),
            $f->id('user_id'),
            $f->boolean('grant'),
            $f->optionalId('expected')
        ));
        return new JsonResponse(['saved' => true]);
    }
}
