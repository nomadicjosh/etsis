<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Catalog\Command\AddSectionInstructorCommand;
use Domain\Catalog\Command\MakeSectionInstructorPrimaryCommand;
use Domain\Catalog\Command\RemoveSectionInstructorCommand;
use Domain\Catalog\Query\SectionInstructorsQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

/** Team teaching: staff with catalog duty list, add, remove and swap a section's instructors. */
final readonly class SectionInstructorsController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function current(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new SectionInstructorsQuery(new EntityId($id))));
    }

    public function add(ServerRequest $request, string $id): ResponseInterface
    {
        $form = FormInput::from($request);
        $this->commands->execute(new AddSectionInstructorCommand(
            new EntityId($id),
            $form->id('user_id'),
            $form->text('revision', 64),
        ));
        return $this->current($id);
    }

    public function remove(ServerRequest $request, string $id): ResponseInterface
    {
        $form = FormInput::from($request);
        $this->commands->execute(new RemoveSectionInstructorCommand(
            new EntityId($id),
            $form->id('user_id'),
            $form->text('revision', 64),
        ));
        return $this->current($id);
    }

    public function primary(ServerRequest $request, string $id): ResponseInterface
    {
        $form = FormInput::from($request);
        $this->commands->execute(new MakeSectionInstructorPrimaryCommand(
            new EntityId($id),
            $form->id('user_id'),
            $form->text('revision', 64),
        ));
        return $this->current($id);
    }
}
