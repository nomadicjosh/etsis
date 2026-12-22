<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Shared\ValueObject\EntityId;
use Domain\WebsiteForms\Command\SaveNewsletterConnectionCommand;
use Domain\WebsiteForms\Query\NewsletterConnectionQuery;
use Domain\WebsiteForms\Query\NewsletterConnectionsQuery;
use Domain\WebsiteForms\Query\SavedNewsletterConnectionQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class NewsletterController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function screen(): ResponseInterface
    {
        $this->queries->execute(new NewsletterConnectionsQuery());
        return \Codefy\Framework\Helpers\view('framework::backend/manager/site', [
            'mode' => 'newsletters', 'replyOnly' => true, 'canAdminister' => false,
        ]);
    }

    public function listing(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return new JsonResponse($this->queries->execute(
            new NewsletterConnectionsQuery($f->optionalId('after'), $f->boolean('choices')),
        ));
    }

    public function show(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new NewsletterConnectionQuery(new EntityId($id))));
    }

    public function save(ServerRequest $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        if (!is_array($body) || !array_key_exists('version', $body) || !array_key_exists('enabled', $body)) {
            throw new \InvalidArgumentException();
        }
        $f = FormInput::from($request);
        $settings = [];
        foreach (['provider' => 12, 'url' => 2048, 'list' => 120] as $key => $maximum) {
            if (isset($body[$key])) {
                $settings[$key] = $f->text($key, $maximum);
            }
        }
        $settings['secret'] = ($body['secret'] ?? '') === '' ? '' : $f->password('secret');
        $settings['username'] = $f->search('username', 191);
        $settings['idempotent_receiver'] = $f->boolean('idempotent_receiver');
        $id = $f->requiredNullableId('id');
        $name = $f->text('name', 120);
        $enabled = $f->boolean('enabled');
        $version = $f->optionalInteger('version');
        $newId = $id === null ? EntityId::generate() : null;
        $this->commands->execute(new SaveNewsletterConnectionCommand(
            $id,
            $name,
            $enabled,
            $settings,
            $version,
            $newId,
        ));
        return new JsonResponse($this->queries->execute(new SavedNewsletterConnectionQuery(
            $id ?? $newId,
            $name,
            $enabled,
            ($version ?? -1) + 1,
        )));
    }
}
