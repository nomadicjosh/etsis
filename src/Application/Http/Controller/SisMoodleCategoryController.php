<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Lms\Command\ConfigureMoodleCategoriesCommand;
use Domain\Lms\Command\LinkMoodleCategoryCommand;
use Domain\Lms\Exception\MoodleConnectionUnavailableException;
use Domain\Lms\Query\MoodleCategoriesQuery;
use Domain\Lms\Query\MoodleCategorySettingsQuery;
use Domain\Lms\ValueObject\MoodleExternalId;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisMoodleCategoryController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function settings(): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new MoodleCategorySettingsQuery()));
    }

    public function configure(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $this->commands->execute(
            new ConfigureMoodleCategoriesCommand($f->text("source", 12), $f->integer("version", 0, 2147483646)),
        );
        return new JsonResponse($this->queries->execute(new MoodleCategorySettingsQuery()));
    }

    public function page(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new MoodleCategoriesQuery(new FormInput($request->getQueryParams())->search())),
        );
    }

    public function link(ServerRequest $request, string $reference): ResponseInterface
    {
        $f = FormInput::from($request);
        try {
            // The link either succeeds or throws; its result never varies.
            $this->commands->execute(
                new LinkMoodleCategoryCommand(
                    new EntityId($reference),
                    new MoodleExternalId($f->text("category", 20)),
                    $f->requiredBoolean("acknowledged"),
                    $f->text("reason", 500),
                ),
            );
            return new JsonResponse(["linked" => true]);
        } catch (MoodleConnectionUnavailableException $e) {
            return new JsonResponse(["error" => $e->getMessage()], 503);
        }
    }
}
