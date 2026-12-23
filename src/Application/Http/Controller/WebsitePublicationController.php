<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Portal\Command\ConfirmWebsitePageCommand;
use Domain\Portal\Command\PublishWebsiteMenuCommand;
use Domain\Portal\Command\SaveWebsiteMenuCommand;
use Domain\Portal\Query\ConfirmedWebsitePageQuery;
use Domain\Portal\Query\PublishedWebsiteMenuQuery;
use Domain\Portal\Query\ReviewWebsiteMenuQuery;
use Domain\Portal\Query\ReviewWebsitePageQuery;
use Domain\Portal\Query\WebsiteMenuQuery;
use Domain\Portal\Query\WebsitePageQuery;
use Domain\Portal\Query\WebsitePagesQuery;
use Domain\Portal\ValueObject\NavigationTree;
use Domain\Portal\ValueObject\PublicationWindow;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class WebsitePublicationController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function pages(ServerRequest $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        return new JsonResponse($this->queries->execute(
            new WebsitePagesQuery(is_string($query['after'] ?? null) ? $query['after'] : null)
        ));
    }

    public function page(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new WebsitePageQuery($id)));
    }

    public function reviewPage(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new ReviewWebsitePageQuery(
            $id,
            $f->text('action', 12),
            $f->text('revision', 64),
            $this->window($request),
            $this->note($request)
        )));
    }

    public function confirmPage(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $values = [
            $id,
            $f->id('operation_id'),
            $f->text('action', 12),
            $f->text('revision', 64),
            $this->window($request),
            $this->note($request),
            $f->text('review_token', 8192),
        ];
        $this->commands->execute(new ConfirmWebsitePageCommand(...$values));
        return new JsonResponse($this->queries->execute(new ConfirmedWebsitePageQuery(...$values)));
    }

    private function window(ServerRequest $request): PublicationWindow
    {
        $data = $this->structured($request, 'window');
        if (
            count($data) !== 2 || array_diff(array_keys($data), ['visible_from', 'visible_until']) !== []
            || !(is_string($data['visible_from']) || $data['visible_from'] === null)
            || !(is_string($data['visible_until']) || $data['visible_until'] === null)
        ) {
            throw new \InvalidArgumentException('Use an explicit publication window.');
        }
        return new PublicationWindow($data['visible_from'], $data['visible_until']);
    }

    public function menu(string $slot): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new WebsiteMenuQuery($slot)));
    }

    public function saveMenu(ServerRequest $request, string $slot): ResponseInterface
    {
        $f = FormInput::from($request);
        $this->commands->execute(new SaveWebsiteMenuCommand(
            $slot,
            new NavigationTree($this->structured($request, 'items')),
            $f->text('revision', 64)
        ));
        return new JsonResponse($this->queries->execute(new WebsiteMenuQuery($slot)));
    }

    public function reviewMenu(ServerRequest $request, string $slot): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new ReviewWebsiteMenuQuery($slot, $f->text('revision', 64))));
    }

    public function publishMenu(ServerRequest $request, string $slot): ResponseInterface
    {
        $f = FormInput::from($request);
        $values = [$slot, $f->id('operation_id'), $f->text('revision', 64), $f->text('review_token', 8192)];
        $this->commands->execute(new PublishWebsiteMenuCommand(...$values));
        return new JsonResponse($this->queries->execute(new PublishedWebsiteMenuQuery(...$values)));
    }
    private function structured(ServerRequest $request, string $key): array
    {
        $body = $request->getParsedBody();
        if (
            !is_array($body) || !is_array($body[$key] ?? null)
            || strlen(json_encode($body[$key], JSON_THROW_ON_ERROR)) > 1048576
        ) {
            throw new \InvalidArgumentException('Use a bounded explicit structured value.');
        }
        return $body[$key];
    }

    private function note(ServerRequest $request): ?string
    {
        $body = $request->getParsedBody();
        $note = is_array($body) ? ($body['note'] ?? null) : null;
        if ($note !== null && !is_string($note)) {
            throw new \InvalidArgumentException('Use a text review note.');
        }
        return $note;
    }
}
