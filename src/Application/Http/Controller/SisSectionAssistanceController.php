<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\QueryBus\QueryBus;
use Domain\Assistance\Exception\AssistanceUnavailableException;
use Domain\Registration\Query\SectionAssistancePreviewQuery;
use Domain\Registration\Query\SectionAssistanceSuggestionQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisSectionAssistanceController
{
    public function __construct(private QueryBus $queries)
    {
    }
    public function preview(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new SectionAssistancePreviewQuery(new EntityId($id))));
    }
    public function suggest(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        try {
            return new JsonResponse(
                $this->queries->execute(
                    new SectionAssistanceSuggestionQuery(
                        new EntityId($id),
                        $f->boolean("consent"),
                        $f->text("revision", 64),
                    ),
                ),
            );
        } catch (AssistanceUnavailableException $exception) {
            return new JsonResponse(["error" => $exception->getMessage()], 503);
        }
    }
}
