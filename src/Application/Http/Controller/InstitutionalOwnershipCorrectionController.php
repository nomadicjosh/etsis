<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Service\InstitutionalOwnershipCorrectionService;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class InstitutionalOwnershipCorrectionController
{
    public function __construct(private InstitutionalOwnershipCorrectionService $corrections)
    {
    }

    public function context(string $id): ResponseInterface
    {
        return new JsonResponse($this->corrections->context(new EntityId($id)));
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
        return new JsonResponse($this->corrections->review(
            new EntityId($id),
            $this->input($request),
            $form->text('reason', 500)
        ));
    }

    public function confirm(ServerRequest $request, string $id): ResponseInterface
    {
        $form = FormInput::from($request);
        return new JsonResponse($this->corrections->confirm(
            new EntityId($id),
            $this->input($request),
            $form->text('reason', 500),
            $form->id('operation_id'),
            $form->text('review_token', 8192)
        ));
    }
}
