<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Command\CorrectInstitutionalOwnershipCommand;
use Domain\User\Query\CorrectedInstitutionalOwnershipQuery;
use Domain\User\Query\InstitutionalOwnershipCorrectionContextQuery;
use Domain\User\Query\ReviewInstitutionalOwnershipCorrectionQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class InstitutionalOwnershipCorrectionController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function context(string $id): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new InstitutionalOwnershipCorrectionContextQuery(new EntityId($id))),
        );
    }

    private function input(ServerRequest $request): array
    {
        $body = $request->getParsedBody();
        if (!is_array($body) || !is_array($body['identity'] ?? null)) {
            throw new \InvalidArgumentException('Invalid identity correction form.');
        }
        return $body['identity'];
    }

    public function review(ServerRequest $request, string $id): ResponseInterface
    {
        $form = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new ReviewInstitutionalOwnershipCorrectionQuery(
            new EntityId($id),
            $this->input($request),
            $form->text('reason', 500)
        )));
    }

    public function confirm(ServerRequest $request, string $id): ResponseInterface
    {
        $form = FormInput::from($request);
        $values = [
            new EntityId($id),
            $this->input($request),
            $form->text('reason', 500),
            $form->id('operation_id'),
            $form->text('review_token', 8192),
        ];
        $this->commands->execute(new CorrectInstitutionalOwnershipCommand(...$values));
        return new JsonResponse($this->queries->execute(new CorrectedInstitutionalOwnershipQuery(...$values)));
    }
}
