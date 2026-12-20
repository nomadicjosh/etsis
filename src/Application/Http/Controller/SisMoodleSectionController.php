<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Lms\Command\LinkMoodleSectionCommand;
use Domain\Lms\Exception\MoodleConnectionUnavailableException;
use Domain\Lms\Query\MoodleSectionDirectoryQuery;
use Domain\Lms\ValueObject\MoodleExternalId;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisMoodleSectionController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function directory(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(
                new MoodleSectionDirectoryQuery(new FormInput($request->getQueryParams())->search()),
            ),
        );
    }

    public function link(ServerRequest $request, string $section): ResponseInterface
    {
        $input = FormInput::from($request);
        try {
            // The link either succeeds or throws; its result never varies.
            $this->commands->execute(
                new LinkMoodleSectionCommand(
                    new EntityId($section),
                    new MoodleExternalId($input->text("course", 20)),
                    $input->text("reason", 500),
                    $input->requiredBoolean("acknowledged"),
                ),
            );
            return new JsonResponse(["linked" => true]);
        } catch (MoodleConnectionUnavailableException $error) {
            return new JsonResponse(["error" => $error->getMessage()], 503);
        }
    }
}
