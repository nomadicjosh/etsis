<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\Framework\Http\Middleware\Csrf\CsrfTokenMiddleware;
use Codefy\Framework\Http\RequestContext;
use Codefy\QueryBus\QueryBus;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\ValueObject\EntityId;
use Domain\WebsiteForms\Command\AssignWebsiteInquiryCommand;
use Domain\WebsiteForms\Command\ChangeWebsiteInquiryCommand;
use Domain\WebsiteForms\Command\RetryWebsiteInquiryNewsletterCommand;
use Domain\WebsiteForms\Command\SubmitWebsiteFormCommand;
use Domain\WebsiteForms\Query\AssignedWebsiteInquiryQuery;
use Domain\WebsiteForms\Query\SubmittedWebsiteFormQuery;
use Domain\WebsiteForms\Query\WebsiteFormInboxQuery;
use Domain\WebsiteForms\Query\WebsiteFormInboxScreenQuery;
use Domain\WebsiteForms\Query\WebsiteFormManagerQuery;
use Domain\WebsiteForms\Query\WebsiteFormPreviewDefinitionQuery;
use Domain\WebsiteForms\Query\WebsiteFormTicketQuery;
use Domain\WebsiteForms\Query\WebsiteInquiryAssigneesQuery;
use Domain\WebsiteForms\Query\WebsiteInquiryQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class WebsiteFormController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function prepare(ServerRequest $request, string $page, string $form): ResponseInterface
    {
        $locale = new FormInput($request->getQueryParams())->text('locale', 12);
        $csrf = (string) RequestContext::get()->getAttribute(CsrfTokenMiddleware::CSRF_SESSION_ATTRIBUTE);
        return new JsonResponse($this->queries->execute(new WebsiteFormTicketQuery($page, $form, $locale, $csrf)) + [
            'csrf' => $csrf, 'csrf_header' => \Codefy\Framework\Helpers\config('csrf.header', 'X-CSRF-Token'),
        ]);
    }

    public function submit(ServerRequest $request, string $page, string $form): ResponseInterface
    {
        $body = $request->getParsedBody();
        if (!is_array($body) || !is_array($body['answers'] ?? null)) {
            throw new \InvalidArgumentException();
        }
        $f = FormInput::from($request);
        $values = [
            $page,
            $form,
            (string) RequestContext::get()->getAttribute(CsrfTokenMiddleware::CSRF_SESSION_ATTRIBUTE),
            $f->text('ticket', 8192),
            $body['answers'],
            $f->search('website_url', 200),
        ];
        $this->commands->execute(new SubmitWebsiteFormCommand(...$values));
        return new JsonResponse($this->queries->execute(new SubmittedWebsiteFormQuery(...$values)));
    }

    public function preview(ServerRequest $request): ResponseInterface
    {
        $expected = $this->queries->execute(new WebsiteFormManagerQuery());
        $body = $request->getParsedBody();
        if (!is_array($body) || !is_array($body['definition'] ?? null)) {
            throw new \InvalidArgumentException();
        }
        $definition = $this->queries->execute(new WebsiteFormPreviewDefinitionQuery($body['definition']));
        $html = (string) \Codefy\Framework\Helpers\view('framework::frontend/website/form', [
            'definition' => $definition, 'instance' => \Application\View\WebsiteFormControls::id('preview'),
            'endpoint' => '', 'locale' => 'en', 'preview' => true,
        ])->getBody();
        if ($this->queries->execute(new WebsiteFormManagerQuery()) !== $expected) {
            throw new AccessDeniedException();
        }
        return new JsonResponse(['html' => $html]);
    }

    public function listing(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return new JsonResponse($this->queries->execute(new WebsiteFormInboxQuery(
            $f->optionalId('after'),
            $f->search('state', 8) ?: 'all',
            $f->search('scope', 12) ?: 'all'
        )));
    }

    public function screen(): ResponseInterface
    {
        $screen = $this->queries->execute(new WebsiteFormInboxScreenQuery());
        return \Codefy\Framework\Helpers\view('framework::backend/manager/site', [
            'mode' => 'form-inbox', 'replyOnly' => true, 'canAdminister' => $screen['can_administer'],
            'canManageNewsletters' => $screen['can_manage_newsletters'],
        ]);
    }

    public function show(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new WebsiteInquiryQuery(new EntityId($id))));
    }

    public function assignees(ServerRequest $request, string $id): ResponseInterface
    {
        $form = new FormInput($request->getQueryParams());
        return new JsonResponse($this->queries->execute(new WebsiteInquiryAssigneesQuery(
            new EntityId($id),
            $form->search('search', 80),
            $form->optionalId('after')
        )));
    }

    public function assign(ServerRequest $request, string $id): ResponseInterface
    {
        $body = $request->getParsedBody();
        if (
            !is_array($body) || !array_key_exists('assignee_id', $body)
            || !array_key_exists('assignee_person_id', $body)
        ) {
            throw new \Domain\Shared\Exception\ValidationException([['field' => 'assignee_id',
                'message' => trans('Choose an eligible colleague or explicitly clear the assignment.')]]);
        }
        $form = FormInput::from($request);
        $values = [
            new EntityId($id),
            $form->integer('version', 0, 2147483646),
            $form->integer('inquiry_version', 0, 2147483647),
            $form->optionalId('assignee_id'),
            $form->optionalId('assignee_person_id'),
        ];
        $this->commands->execute(new AssignWebsiteInquiryCommand(...$values));
        return new JsonResponse($this->queries->execute(new AssignedWebsiteInquiryQuery(...$values)));
    }

    public function retryNewsletter(ServerRequest $request, string $id): ResponseInterface
    {
        $this->commands->execute(new RetryWebsiteInquiryNewsletterCommand(
            new EntityId($id),
            FormInput::from($request)->integer('version', 0, PHP_INT_MAX)
        ));
        return new JsonResponse(['queued' => true]);
    }

    public function change(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $inquiry = new EntityId($id);
        $version = $f->integer('version', 0, PHP_INT_MAX);
        $action = $f->text('action', 8);
        $this->commands->execute(new ChangeWebsiteInquiryCommand($inquiry, $version, $action));
        return new JsonResponse(['id' => $inquiry->value, 'deleted' => $action === 'delete']);
    }
}
