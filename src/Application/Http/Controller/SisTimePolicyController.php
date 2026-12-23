<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\HumanResources\Command\PublishTimePolicyCommand;
use Domain\HumanResources\Query\ReviewTimePolicyQuery;
use Domain\HumanResources\Query\TimePolicyPublicationQuery;
use Domain\HumanResources\Query\TimePolicyQuery;
use Domain\Shared\Exception\ValidationException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisTimePolicyController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }
    public function view(): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new TimePolicyQuery()));
    }
    public function review(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new ReviewTimePolicyQuery(
            $this->rules($request),
            $f->integer("version"),
            $f->bodyText("reason"),
        )));
    }
    public function publish(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $arguments = [
            $f->id("publication_id"),
            $this->rules($request),
            $f->integer("version"),
            $f->bodyText("reason"),
            $f->text("review_token", 8192),
        ];
        $this->commands->execute(new PublishTimePolicyCommand(...$arguments));
        return new JsonResponse($this->queries->execute(new TimePolicyPublicationQuery(...$arguments)));
    }
    private function rules(ServerRequest $request): array
    {
        $data = $request->getParsedBody();
        $rules = is_array($data) ? $data["rules"] ?? null : null;
        if (!is_array($rules)) {
            throw new ValidationException([
                ["field" => "rules", "message" => "Provide institutional time-review rules."],
            ]);
        }
        return $rules;
    }
}
