<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Rules\Command\CreateRuleSetCommand;
use Domain\Rules\Query\RuleSetPreviewQuery;
use Domain\Rules\Query\RuleSetQuery;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class SisRulesController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function save(ServerRequest $request): ResponseInterface
    {
        $id = EntityId::generate();
        $this->commands->execute(
            new CreateRuleSetCommand($id, FormInput::from($request)->text('name'), $this->rules($request)),
        );
        return new JsonResponse(['id' => $id->value], 201);
    }

    public function get(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new RuleSetQuery(new EntityId($id))));
    }

    public function preview(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse([
            'items' => $this->queries->execute(new RuleSetPreviewQuery($this->rules($request))),
            'limit' => 500,
        ]);
    }

    /** @return array<string, mixed> */
    private function rules(ServerRequest $request): array
    {
        $data = $request->getParsedBody();
        if (!is_array($data) || !is_array($data['rules'] ?? null)) {
            throw new InvalidArgumentException(trans('A rule group is required.'));
        }
        return $data['rules'];
    }
}
