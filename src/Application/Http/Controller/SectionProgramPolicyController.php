<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Registration\Command\SaveSectionProgramPolicyCommand;
use Domain\Registration\Query\SectionProgramChoicesQuery;
use Domain\Registration\Query\SectionProgramPolicyQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SectionProgramPolicyController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function current(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new SectionProgramPolicyQuery(new EntityId($id))));
    }

    public function choices(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(new SectionProgramChoicesQuery(
                new EntityId($id),
                $f->optionalText("search", 80) ?? "",
                $f->optionalId("after"),
            )),
        );
    }

    public function save(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $this->commands->execute(new SaveSectionProgramPolicyCommand(
            new EntityId($id),
            $f->requiredValues("program_ids", 20),
            $f->text("revision", 64),
            $f->boolean('require_program_campus'),
        ));
        // The save response keeps its original fields; the saved policy is read back.
        return new JsonResponse(array_intersect_key(
            $this->queries->execute(new SectionProgramPolicyQuery(new EntityId($id))),
            array_flip(['section_id', 'program_ids', 'require_program_campus', 'revision']),
        ));
    }
}
