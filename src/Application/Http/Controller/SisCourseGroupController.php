<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\DegreeAudit\Command\CreateCourseGroupCommand;
use Domain\DegreeAudit\Command\PublishCourseGroupCommand;
use Domain\DegreeAudit\Command\SaveCourseGroupCommand;
use Domain\DegreeAudit\Query\CourseGroupInstitutionsQuery;
use Domain\DegreeAudit\Query\CourseGroupPublicationQuery;
use Domain\DegreeAudit\Query\CourseGroupPublicationReviewQuery;
use Domain\DegreeAudit\Query\CourseGroupQuery;
use Domain\DegreeAudit\Query\CourseGroupsQuery;
use Domain\DegreeAudit\Query\CourseGroupVersionQuery;
use Domain\DegreeAudit\Query\CourseGroupVersionsQuery;
use Domain\DegreeAudit\ValueObject\CourseGroupDefinition;
use Domain\DegreeAudit\ValueObject\CourseGroupDefinitionV2;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class SisCourseGroupController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }
    public function page(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(new CourseGroupsQuery(
                $f->search("search", 80),
                $f->optionalId("after"),
                $f->requiredBoolean("published_only"),
            )),
        );
    }
    public function institutions(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new CourseGroupInstitutionsQuery(
            $f->search('search', 80),
            $f->optionalId('after'),
        )));
    }
    public function create(ServerRequest $request): ResponseInterface
    {
        $id = FormInput::from($request)->id("id");
        $this->commands->execute(new CreateCourseGroupCommand($id, $this->definition($request)));
        return new JsonResponse($this->queries->execute(new CourseGroupQuery($id)), 201);
    }
    public function view(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new CourseGroupQuery(new EntityId($id))));
    }
    public function save(ServerRequest $request, string $id): ResponseInterface
    {
        $group = new EntityId($id);
        $this->commands->execute(new SaveCourseGroupCommand(
            $group,
            FormInput::from($request)->integer("revision", 0),
            $this->definition($request),
        ));
        return new JsonResponse($this->queries->execute(new CourseGroupQuery($group)));
    }
    public function review(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new CourseGroupPublicationReviewQuery(
                new EntityId($id),
                FormInput::from($request)->bodyText("reason"),
            )),
        );
    }
    public function publish(ServerRequest $request, string $id): ResponseInterface
    {
        $group = new EntityId($id);
        $token = FormInput::from($request)->text("review_token", 131072);
        $this->commands->execute(new PublishCourseGroupCommand($group, $token));
        return new JsonResponse($this->queries->execute(new CourseGroupPublicationQuery($group, $token)));
    }
    public function versions(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new CourseGroupVersionsQuery(
                new EntityId($id),
                FormInput::from($request)->optionalText("cursor", 16384),
            )),
        );
    }
    public function version(string $id, string $version): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new CourseGroupVersionQuery(new EntityId($id), new EntityId($version))),
        );
    }
    private function definition(ServerRequest $request): CourseGroupDefinition|CourseGroupDefinitionV2
    {
        $body = $request->getParsedBody();
        $d = is_array($body) ? $body["definition"] ?? null : null;
        if (!is_array($d) || array_is_list($d)) {
            throw new \InvalidArgumentException(trans("Provide a course group definition."));
        }
        return CourseGroupDefinitionV2::draft($d);
    }
}
